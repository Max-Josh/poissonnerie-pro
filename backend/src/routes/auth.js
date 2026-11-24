'use strict';
// ============================================================
//  routes/auth.js – Login / Logout / Refresh / Change-password
// ============================================================
const router  = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB }  = require('../config/database');
const authSvc    = require('../services/authService');
const { requireAuth } = require('../middleware/auth');
const { authLimiter } = require('../middleware/rateLimiter');

// ── POST /api/auth/login ─────────────────────────────────────
router.post('/login', authLimiter, [
  body('magasin_id').isInt({ min: 1 }).withMessage('magasin_id invalide'),
  body('email').isEmail().withMessage('Email invalide'),
  body('mot_de_passe').notEmpty().withMessage('Mot de passe requis'),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données invalides', errors: errors.array() });
  }

  const { magasin_id, email, mot_de_passe } = req.body;
  const db = getDB();

  try {
    // 1. Vérifier le magasin
    const magasin = db.prepare('SELECT * FROM magasins WHERE id = ? AND actif = 1').get(magasin_id);
    if (!magasin) {
      return res.status(404).json({ success: false, message: 'Magasin introuvable ou inactif' });
    }

    // 2. Vérifier l'utilisateur
    const user = db.prepare(`
      SELECT u.*, m.nom AS magasin_nom, m.code_magasin
      FROM utilisateurs u
      JOIN magasins m ON m.id = u.magasin_id
      WHERE u.email = ? AND u.magasin_id = ? AND u.actif = 1
    `).get(email, magasin_id);

    if (!user) {
      return res.status(401).json({ success: false, message: 'Email ou mot de passe incorrect' });
    }

    // 3. Vérifier le mot de passe
    const passwordOk = await authSvc.verifyPassword(mot_de_passe, user.mot_de_passe);
    if (!passwordOk) {
      return res.status(401).json({ success: false, message: 'Email ou mot de passe incorrect' });
    }

    // 4. Mettre à jour dernier_login
    db.prepare("UPDATE utilisateurs SET dernier_login = datetime('now') WHERE id = ?").run(user.id);

    // 5. Générer les tokens
    const accessToken  = authSvc.generateAccessToken(user);
    const refreshToken = await authSvc.generateRefreshToken(user.id);

    return res.json({
      success: true,
      message: `Connexion réussie – ${magasin.nom}`,
      data: {
        access_token:          accessToken,
        refresh_token:         refreshToken,
        must_change_password:  !!user.must_change_password,
        user: {
          id:           user.id,
          nom:          user.nom,
          prenom:       user.prenom,
          email:        user.email,
          role:         user.role,
          magasin_id:   user.magasin_id,
          magasin_nom:  user.magasin_nom,
          code_magasin: user.code_magasin,
        },
      },
    });
  } catch (err) {
    console.error('[auth/login]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/auth/logout ────────────────────────────────────
router.post('/logout', requireAuth, (req, res) => {
  authSvc.revokeRefreshTokens(req.user.sub);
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
    const accessToken  = authSvc.generateAccessToken(user);
    const newRefresh   = await authSvc.generateRefreshToken(user.id);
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

    return res.json({ success: true, message: 'Mot de passe modifié avec succès' });
  } catch (err) {
    console.error('[auth/change-password]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
