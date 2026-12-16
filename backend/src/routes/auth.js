'use strict';
// ============================================================
//  routes/auth.js – Connexion SaaS unifiée par email + RBAC
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const env = require('../config/env');
const { getDB } = require('../config/database');
const authSvc   = require('../services/authService');
const { logAction, logFromReq } = require('../services/auditService');
const { requireAuth } = require('../middleware/auth');
const { requireRole } = require('../middleware/roleCheck');
const { authLimiter } = require('../middleware/rateLimiter');

// ── GET /api/auth/config (public — expose uniquement demo_mode) ──
router.get('/config', (req, res) => {
  return res.json({
    success: true,
    data: { demo_mode: env.DEMO_MODE },
  });
});

// ── GET /api/auth/magasins (protégé — aucune fuite publique des clients) ──
router.get('/magasins', requireAuth, (req, res) => {
  try {
    const db = getDB();
    let sql = 'SELECT id, code_magasin, nom, ville FROM magasins WHERE actif = 1';
    const params = [];
    if (req.user.role !== 'super_admin') {
      sql += ' AND id = ?';
      params.push(req.user.magasin_id);
    }
    sql += ' ORDER BY id ASC';
    const magasins = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { magasins } });
  } catch (err) {
    console.error('[auth/magasins]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── GET /api/auth/me ─────────────────────────────────────────
router.get('/me', requireAuth, (req, res) => {
  try {
    const db = getDB();
    const user = db.prepare(`
      SELECT u.id, u.magasin_id, u.nom, u.prenom, u.email, u.telephone, u.poste, u.role,
             u.must_change_password, u.dernier_login,
             m.nom AS magasin_nom, m.code_magasin, m.ville AS magasin_ville
      FROM utilisateurs u
      JOIN magasins m ON m.id = u.magasin_id
      WHERE u.id = ? AND u.actif = 1
    `).get(req.user.sub);

    if (!user) return res.status(404).json({ success: false, message: 'Utilisateur introuvable' });

    if (user.role === 'super_admin' && req.user.magasin_id && req.user.magasin_id !== user.magasin_id) {
      const activeMag = db.prepare('SELECT id, nom, code_magasin, ville FROM magasins WHERE id = ? AND actif = 1')
        .get(req.user.magasin_id);
      if (activeMag) {
        user.magasin_id    = activeMag.id;
        user.magasin_nom   = activeMag.nom;
        user.code_magasin  = activeMag.code_magasin;
        user.magasin_ville = activeMag.ville;
      }
    }

    return res.json({ success: true, data: { user } });
  } catch (err) {
    console.error('[auth/me]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/auth/login (connexion unifiée par email + mot de passe) ──
router.post('/login', authLimiter, [
  body('email').isEmail().normalizeEmail().withMessage('Email invalide'),
  body('mot_de_passe').notEmpty().withMessage('Mot de passe requis'),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données invalides', errors: errors.array() });
  }

  const { magasin_id, code_magasin, email, mot_de_passe } = req.body;
  const db = getDB();

  try {
    // Résoudre l'utilisateur par email unique
    const user = db.prepare(`
      SELECT u.*, m.nom AS magasin_nom, m.code_magasin, m.actif AS magasin_actif
      FROM utilisateurs u
      JOIN magasins m ON m.id = u.magasin_id
      WHERE LOWER(u.email) = LOWER(?) AND u.actif = 1
    `).get(email);

    // Vérifier le mot de passe avant toute vérification métier (anti-énumération d'emails)
    if (!user || !(await authSvc.verifyPassword(mot_de_passe, user.mot_de_passe))) {
      logAction({
        magasin_id: user?.magasin_id || 0,
        utilisateur_nom: email,
        action: 'CONNEXION',
        entite: 'session',
        ip_address: req.ip,
        statut: 'echec',
      });
      return res.status(401).json({ success: false, message: 'Email ou mot de passe incorrect' });
    }

    // Déterminer le magasin actif de la session
    let targetMagasin = {
      id:           user.magasin_id,
      nom:          user.magasin_nom,
      code_magasin: user.code_magasin,
      actif:        user.magasin_actif,
    };

    if (user.role === 'super_admin' && (magasin_id || code_magasin)) {
      const requested = magasin_id
        ? db.prepare('SELECT id, nom, code_magasin, actif FROM magasins WHERE id = ? AND actif = 1').get(parseInt(magasin_id, 10))
        : db.prepare('SELECT id, nom, code_magasin, actif FROM magasins WHERE UPPER(code_magasin) = UPPER(?) AND actif = 1').get(String(code_magasin).trim());
      if (!requested) {
        return res.status(404).json({ success: false, message: 'Magasin introuvable ou inactif' });
      }
      targetMagasin = requested;
    } else if (user.role !== 'super_admin') {
      // Vérifier si un code/id explicite a été fourni et correspond bien au magasin de l'utilisateur
      if ((magasin_id && parseInt(magasin_id, 10) !== user.magasin_id) ||
          (code_magasin && String(code_magasin).trim().toUpperCase() !== user.code_magasin.toUpperCase())) {
        return res.status(401).json({ success: false, message: 'Email ou mot de passe incorrect' });
      }
      if (!targetMagasin.actif) {
        logAction({
          magasin_id: user.magasin_id,
          utilisateur_id: user.id,
          utilisateur_nom: [user.nom, user.prenom].filter(Boolean).join(' '),
          role: user.role,
          action: 'CONNEXION',
          entite: 'session',
          entite_nom: targetMagasin.code_magasin,
          ip_address: req.ip,
          statut: 'bloque',
        });
        return res.status(403).json({
          success: false,
          message: 'Ce magasin est actuellement suspendu. Contactez votre administrateur.',
        });
      }
    }

    const sessionUser = {
      ...user,
      magasin_id:   targetMagasin.id,
      magasin_nom:  targetMagasin.nom,
      code_magasin: targetMagasin.code_magasin,
    };

    db.prepare("UPDATE utilisateurs SET dernier_login = datetime('now') WHERE id = ?").run(user.id);

    try {
      db.prepare(`
        INSERT INTO connexions (utilisateur_id, magasin_id, ip_address, user_agent, statut)
        VALUES (?, ?, ?, ?, 'succes')
      `).run(user.id, sessionUser.magasin_id, req.ip || null, req.get('user-agent') || null);
    } catch (_) { /* non bloquant */ }

    logAction({
      magasin_id: sessionUser.magasin_id,
      utilisateur_id: user.id,
      utilisateur_nom: [user.nom, user.prenom].filter(Boolean).join(' '),
      role: user.role,
      action: 'CONNEXION',
      entite: 'session',
      entite_nom: sessionUser.magasin_nom,
      ip_address: req.ip,
      statut: 'succes',
    });

    const accessToken  = authSvc.generateAccessToken(sessionUser);
    const refreshToken = await authSvc.generateRefreshToken(user.id);

    return res.json({
      success: true,
      message: `Connexion réussie – ${sessionUser.magasin_nom}`,
      data: {
        access_token:         accessToken,
        refresh_token:        refreshToken,
        must_change_password: !!user.must_change_password,
        user: {
          id:           sessionUser.id,
          nom:          sessionUser.nom,
          prenom:       sessionUser.prenom,
          email:        sessionUser.email,
          telephone:    sessionUser.telephone,
          poste:        sessionUser.poste,
          role:         sessionUser.role,
          magasin_id:   sessionUser.magasin_id,
          magasin_nom:  sessionUser.magasin_nom,
          code_magasin: sessionUser.code_magasin,
        },
      },
    });
  } catch (err) {
    console.error('[auth/login]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/auth/switch-magasin (super_admin uniquement) ────
router.post('/switch-magasin', requireAuth, requireRole(['super_admin']), [
  body('magasin_id').isInt({ min: 1 }).withMessage('magasin_id invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Magasin invalide', errors: errors.array() });
  }

  const db  = getDB();
  const mid = parseInt(req.body.magasin_id, 10);

  try {
    const magasin = db.prepare('SELECT * FROM magasins WHERE id = ? AND actif = 1').get(mid);
    if (!magasin) return res.status(404).json({ success: false, message: 'Magasin introuvable ou inactif' });

    const user = db.prepare('SELECT * FROM utilisateurs WHERE id = ? AND actif = 1').get(req.user.sub);
    if (!user) return res.status(404).json({ success: false, message: 'Utilisateur introuvable' });

    const scopedUser = {
      ...user,
      magasin_id:   magasin.id,
      magasin_nom:  magasin.nom,
      code_magasin: magasin.code_magasin,
    };

    const accessToken = authSvc.generateAccessToken(scopedUser);
    logFromReq(req, 'CHANGEMENT_MAGASIN', 'magasin', magasin.id, magasin.nom, { code: magasin.code_magasin });

    return res.json({
      success: true,
      message: `Espace basculé sur ${magasin.nom} (${magasin.code_magasin})`,
      data: {
        access_token: accessToken,
        user: {
          id:           scopedUser.id,
          nom:          scopedUser.nom,
          prenom:       scopedUser.prenom,
          email:        scopedUser.email,
          telephone:    scopedUser.telephone,
          poste:        scopedUser.poste,
          role:         scopedUser.role,
          magasin_id:   scopedUser.magasin_id,
          magasin_nom:  scopedUser.magasin_nom,
          code_magasin: scopedUser.code_magasin,
        },
      },
    });
  } catch (err) {
    console.error('[auth/switch-magasin]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/auth/logout ────────────────────────────────────
router.post('/logout', requireAuth, (req, res) => {
  authSvc.revokeRefreshTokens(req.user.sub);
  logFromReq(req, 'DECONNEXION', 'session', req.user.sub, req.user.email);
  return res.json({ success: true, message: 'Déconnexion réussie' });
});

// ── POST /api/auth/refresh ───────────────────────────────────
router.post('/refresh', async (req, res) => {
  const { refresh_token } = req.body;
  if (!refresh_token) {
    return res.status(400).json({ success: false, message: 'refresh_token requis' });
  }

  const user = authSvc.validateRefreshToken(refresh_token);
  if (!user) {
    return res.status(401).json({ success: false, message: 'Refresh token invalide ou expiré' });
  }

  try {
    const accessToken = authSvc.generateAccessToken(user);
    const newRefresh  = await authSvc.generateRefreshToken(user.id);
    return res.json({
      success: true,
      data: { access_token: accessToken, refresh_token: newRefresh },
    });
  } catch (err) {
    console.error('[auth/refresh]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/auth/change-password ───────────────────────────
router.post('/change-password', requireAuth, [
  body('ancien_mot_de_passe').notEmpty().withMessage('Ancien mot de passe requis'),
  body('nouveau_mot_de_passe')
    .isLength({ min: 8 }).withMessage('Le nouveau mot de passe doit comporter au moins 8 caractères'),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données invalides', errors: errors.array() });
  }

  const { ancien_mot_de_passe, nouveau_mot_de_passe } = req.body;
  if (ancien_mot_de_passe === nouveau_mot_de_passe) {
    return res.status(422).json({ success: false, message: 'Le nouveau mot de passe doit être différent de l\'ancien' });
  }

  const db = getDB();
  try {
    const user = db.prepare('SELECT * FROM utilisateurs WHERE id = ?').get(req.user.sub);
    if (!user) return res.status(404).json({ success: false, message: 'Utilisateur introuvable' });

    const ok = await authSvc.verifyPassword(ancien_mot_de_passe, user.mot_de_passe);
    if (!ok) {
      return res.status(401).json({ success: false, message: 'Ancien mot de passe incorrect' });
    }

    const hash = await authSvc.hashPassword(nouveau_mot_de_passe);
    db.prepare(`
      UPDATE utilisateurs SET mot_de_passe = ?, must_change_password = 0 WHERE id = ?
    `).run(hash, user.id);

    authSvc.revokeRefreshTokens(user.id);
    logFromReq(req, 'MODIFICATION', 'mot_de_passe', user.id, user.email);

    return res.json({ success: true, message: 'Mot de passe modifié avec succès' });
  } catch (err) {
    console.error('[auth/change-password]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
