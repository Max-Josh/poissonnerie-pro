'use strict';
// ============================================================
//  routes/utilisateurs.js – CRUD Utilisateurs avec gardes RBAC stricts
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');
const authSvc = require('../services/authService');
const { logFromReq } = require('../services/auditService');

const VALID_ROLES = ['super_admin', 'admin', 'gerant', 'vendeur'];

router.use(requireAuth, requireMinRole('gerant'));

// ── GET /api/utilisateurs ────────────────────────────────────
router.get('/', (req, res) => {
  const db   = getDB();
  const role = req.user.role;
  const mid  = req.user.magasin_id;

  try {
    let sql = `
      SELECT u.id, u.magasin_id, u.nom, u.prenom, u.email, u.telephone, u.poste,
             u.role, u.actif, u.must_change_password, u.dernier_login, u.created_at,
             m.nom AS magasin_nom, m.code_magasin
      FROM utilisateurs u
      JOIN magasins m ON m.id = u.magasin_id
    `;
    const params = [];

    if (role !== 'super_admin') {
      sql += ' WHERE u.magasin_id = ?';
      params.push(mid);
    }

    sql += ' ORDER BY m.nom ASC, u.nom ASC';
    const utilisateurs = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { utilisateurs } });
  } catch (err) {
    console.error('[utilisateurs/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/utilisateurs ───────────────────────────────────
router.post('/', [
  body('nom').trim().notEmpty().withMessage('Le nom est obligatoire'),
  body('email').isEmail().normalizeEmail().withMessage('Email invalide'),
  body('mot_de_passe').isLength({ min: 6 }).withMessage('Mot de passe minimum 6 caractères'),
  body('role').optional().isIn(VALID_ROLES).withMessage('Rôle invalide'),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db       = getDB();
  const actor    = req.user;
  const targetRole = req.body.role || 'vendeur';
  const targetMagasinId = (actor.role === 'super_admin' && req.body.magasin_id)
    ? parseInt(req.body.magasin_id, 10)
    : actor.magasin_id;

  // Gardes contre l'escalade de privilèges
  if (actor.role === 'gerant' && targetRole !== 'vendeur') {
    logFromReq(req, 'CREATION', 'utilisateur', null, req.body.email, { role_tente: targetRole }, 'bloque');
    return res.status(403).json({ success: false, message: 'Un gérant ne peut créer que des vendeurs.' });
  }
  if (actor.role === 'admin' && targetRole === 'super_admin') {
    logFromReq(req, 'CREATION', 'utilisateur', null, req.body.email, { role_tente: targetRole }, 'bloque');
    return res.status(403).json({ success: false, message: 'Seul un super administrateur peut créer un super_admin.' });
  }

  try {
    const targetMag = db.prepare('SELECT id FROM magasins WHERE id = ? AND actif = 1').get(targetMagasinId);
    if (!targetMag) {
      return res.status(404).json({ success: false, message: 'Magasin cible introuvable ou inactif.' });
    }

    const existing = db.prepare('SELECT id FROM utilisateurs WHERE LOWER(email) = LOWER(?)').get(req.body.email);
    if (existing) {
      return res.status(422).json({ success: false, message: 'Cet email est déjà utilisé.' });
    }

    const hash = await authSvc.hashPassword(req.body.mot_de_passe);
    const ins = db.prepare(`
      INSERT INTO utilisateurs
        (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role, actif, must_change_password)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
    `).run(
      targetMagasinId,
      String(req.body.nom).trim(),
      req.body.prenom ? String(req.body.prenom).trim() : null,
      req.body.email,
      req.body.telephone ? String(req.body.telephone).trim() : null,
      req.body.poste ? String(req.body.poste).trim() : null,
      hash,
      targetRole,
      req.body.must_change_password ? 1 : 0
    );

    logFromReq(req, 'CREATION', 'utilisateur', ins.lastInsertRowid, req.body.email, { role: targetRole });
    return res.status(201).json({
      success: true,
      message: 'Utilisateur créé avec succès',
      data: { id: ins.lastInsertRowid },
    });
  } catch (err) {
    console.error('[utilisateurs/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/utilisateurs/:id ────────────────────────────────
router.put('/:id', [
  body('nom').optional().trim().notEmpty(),
  body('email').optional().isEmail().normalizeEmail(),
  body('role').optional().isIn(VALID_ROLES),
  body('mot_de_passe').optional({ checkFalsy: true }).isLength({ min: 6 }),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db    = getDB();
  const actor = req.user;
  const id    = parseInt(req.params.id, 10);

  try {
    const target = db.prepare('SELECT * FROM utilisateurs WHERE id = ?').get(id);
    if (!target) return res.status(404).json({ success: false, message: 'Utilisateur introuvable' });

    if (actor.role !== 'super_admin' && target.magasin_id !== actor.magasin_id) {
      return res.status(403).json({ success: false, message: 'Accès refusé pour un autre magasin' });
    }
    if (actor.role === 'gerant' && target.role !== 'vendeur') {
      return res.status(403).json({ success: false, message: 'Un gérant ne peut modifier que des vendeurs' });
    }
    if (actor.role !== 'super_admin' && req.body.role === 'super_admin') {
      return res.status(403).json({ success: false, message: 'Escalade de rôle interdite' });
    }
    if (id === actor.sub && req.body.actif !== undefined && Number(req.body.actif) === 0) {
      return res.status(422).json({ success: false, message: 'Vous ne pouvez pas vous désactiver vous-même' });
    }

    const updates = [];
    const params  = [];

    if (actor.role === 'super_admin' && req.body.magasin_id !== undefined) {
      const nextMagId = parseInt(req.body.magasin_id, 10);
      const targetMag = db.prepare('SELECT id FROM magasins WHERE id = ? AND actif = 1').get(nextMagId);
      if (!targetMag) return res.status(404).json({ success: false, message: 'Magasin cible introuvable ou inactif' });
      updates.push('magasin_id = ?');
      params.push(nextMagId);
    }

    for (const f of ['nom', 'prenom', 'email', 'telephone', 'poste', 'role', 'actif', 'must_change_password']) {
      if (req.body[f] !== undefined) {
        updates.push(`${f} = ?`);
        params.push((f === 'actif' || f === 'must_change_password')
          ? (Number(req.body[f]) ? 1 : 0)
          : (req.body[f] ? String(req.body[f]).trim() : null));
      }
    }

    if (req.body.mot_de_passe) {
      const hash = await authSvc.hashPassword(req.body.mot_de_passe);
      updates.push('mot_de_passe = ?');
      params.push(hash);
    }

    if (updates.length === 0) {
      return res.status(400).json({ success: false, message: 'Aucune modification fournie' });
    }

    params.push(id);
    db.prepare(`UPDATE utilisateurs SET ${updates.join(', ')} WHERE id = ?`).run(...params);
    logFromReq(req, 'MODIFICATION', 'utilisateur', id, req.body.email || target.email);

    return res.json({ success: true, message: 'Utilisateur mis à jour' });
  } catch (err) {
    console.error('[utilisateurs/PUT]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── DELETE /api/utilisateurs/:id (désactivation sécurisée) ───
router.delete('/:id', requireMinRole('admin'), (req, res) => {
  const db    = getDB();
  const actor = req.user;
  const id    = parseInt(req.params.id, 10);

  if (id === actor.sub) {
    return res.status(422).json({ success: false, message: 'Vous ne pouvez pas vous désactiver vous-même' });
  }

  try {
    const target = db.prepare('SELECT * FROM utilisateurs WHERE id = ?').get(id);
    if (!target) return res.status(404).json({ success: false, message: 'Utilisateur introuvable' });

    if (actor.role !== 'super_admin' && target.magasin_id !== actor.magasin_id) {
      return res.status(403).json({ success: false, message: 'Accès refusé' });
    }
    if (target.role === 'super_admin' && actor.role !== 'super_admin') {
      return res.status(403).json({ success: false, message: 'Impossible de désactiver un super_admin' });
    }

    db.prepare('UPDATE utilisateurs SET actif = 0 WHERE id = ?').run(id);
    authSvc.revokeRefreshTokens(id);
    logFromReq(req, 'DESACTIVATION', 'utilisateur', id, target.email);

    return res.json({ success: true, message: 'Utilisateur désactivé avec succès' });
  } catch (err) {
    console.error('[utilisateurs/DELETE]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
