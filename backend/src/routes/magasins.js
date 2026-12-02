'use strict';
// ============================================================
//  routes/magasins.js – Gestion des magasins
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole, requireRole } = require('../middleware/roleCheck');
const { logFromReq } = require('../services/auditService');

router.use(requireAuth, requireMinRole('admin'));

// ── GET /api/magasins ────────────────────────────────────────
router.get('/', (req, res) => {
  const db = getDB();
  try {
    let sql = `
      SELECT m.*,
             (SELECT COUNT(*) FROM utilisateurs u WHERE u.magasin_id = m.id AND u.actif = 1) AS nb_utilisateurs,
             (SELECT COUNT(*) FROM produits p WHERE p.magasin_id = m.id AND p.actif = 1) AS nb_produits,
             (SELECT COALESCE(SUM(v.total_ttc), 0) FROM ventes v WHERE v.magasin_id = m.id AND v.statut = 'valide') AS ca_total
      FROM magasins m
    `;
    const params = [];
    if (req.user.role !== 'super_admin') {
      sql += ' WHERE m.id = ?';
      params.push(req.user.magasin_id);
    }
    sql += ' ORDER BY m.id ASC';

    const magasins = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { magasins } });
  } catch (err) {
    console.error('[magasins/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/magasins (super_admin uniquement) ──────────────
router.post('/', requireRole(['super_admin']), [
  body('code_magasin').trim().notEmpty().withMessage('Code magasin requis'),
  body('nom').trim().notEmpty().withMessage('Nom requis'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db = getDB();
  const code = String(req.body.code_magasin).trim().toUpperCase();
  try {
    const exists = db.prepare('SELECT id FROM magasins WHERE UPPER(code_magasin) = ?').get(code);
    if (exists) {
      return res.status(422).json({ success: false, message: 'Ce code magasin existe déjà' });
    }

    const ins = db.prepare(`
      INSERT INTO magasins (code_magasin, nom, adresse, ville, telephone, email)
      VALUES (?, ?, ?, ?, ?, ?)
    `).run(
      code,
      String(req.body.nom).trim(),
      req.body.adresse || null,
      req.body.ville || null,
      req.body.telephone || null,
      req.body.email || null
    );

    logFromReq(req, 'CREATION', 'magasin', ins.lastInsertRowid, req.body.nom);
    return res.status(201).json({ success: true, message: 'Magasin créé', data: { id: ins.lastInsertRowid } });
  } catch (err) {
    console.error('[magasins/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/magasins/:id ────────────────────────────────────
router.put('/:id', [
  body('nom').optional().trim().notEmpty(),
], (req, res) => {
  const db = getDB();
  const id = parseInt(req.params.id, 10);

  if (req.user.role !== 'super_admin' && id !== req.user.magasin_id) {
    return res.status(403).json({ success: false, message: 'Accès refusé' });
  }

  try {
    const existing = db.prepare('SELECT * FROM magasins WHERE id = ?').get(id);
    if (!existing) return res.status(404).json({ success: false, message: 'Magasin introuvable' });

    const updates = [];
    const params  = [];
    for (const f of ['nom', 'adresse', 'ville', 'telephone', 'email', 'actif']) {
      if (req.body[f] !== undefined) {
        if (f === 'actif' && req.user.role !== 'super_admin') continue;
        updates.push(`${f} = ?`);
        params.push(f === 'actif' ? (req.body[f] ? 1 : 0) : (req.body[f] || null));
      }
    }

    if (updates.length === 0) return res.status(400).json({ success: false, message: 'Aucune donnée' });
    params.push(id);
    db.prepare(`UPDATE magasins SET ${updates.join(', ')} WHERE id = ?`).run(...params);
    logFromReq(req, 'MODIFICATION', 'magasin', id, req.body.nom || existing.nom);
    return res.json({ success: true, message: 'Magasin mis à jour' });
  } catch (err) {
    console.error('[magasins/PUT]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
