'use strict';
// ============================================================
//  routes/fournisseurs.js – CRUD Fournisseurs + stats commandes
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');
const { logFromReq } = require('../services/auditService');

router.use(requireAuth);

// ── GET /api/fournisseurs ────────────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const search = (req.query.search || '').trim();
    let sql = `
      SELECT f.*,
             COUNT(a.id) AS nb_commandes,
             COALESCE(SUM(a.total), 0) AS ca_total
      FROM fournisseurs f
      LEFT JOIN approvisionnements a ON a.fournisseur_id = f.id AND a.statut != 'annule'
      WHERE f.magasin_id = ? AND f.actif = 1
    `;
    const params = [mid];

    if (search) {
      sql += ' AND (f.nom LIKE ? OR COALESCE(f.contact, \'\') LIKE ? OR COALESCE(f.ville, \'\') LIKE ?)';
      params.push(`%${search}%`, `%${search}%`, `%${search}%`);
    }

    sql += ' GROUP BY f.id ORDER BY f.nom ASC';
    const fournisseurs = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { fournisseurs } });
  } catch (err) {
    console.error('[fournisseurs/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/fournisseurs ───────────────────────────────────
router.post('/', requireMinRole('gerant'), [
  body('nom').trim().notEmpty().withMessage('Le nom du fournisseur est requis'),
  body('email').optional({ checkFalsy: true }).isEmail().withMessage('Email invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const { nom, contact, telephone, email, ville, adresse, notes } = req.body;

  try {
    const ins = db.prepare(`
      INSERT INTO fournisseurs (magasin_id, nom, contact, telephone, email, ville, adresse, notes)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(
      mid,
      String(nom).trim(),
      contact ? String(contact).trim() : null,
      telephone ? String(telephone).trim() : null,
      email ? String(email).trim() : null,
      ville ? String(ville).trim() : null,
      adresse ? String(adresse).trim() : null,
      notes ? String(notes).trim() : null
    );

    logFromReq(req, 'CREATION', 'fournisseur', ins.lastInsertRowid, nom);
    return res.status(201).json({
      success: true,
      message: 'Fournisseur ajouté avec succès',
      data: { id: ins.lastInsertRowid },
    });
  } catch (err) {
    console.error('[fournisseurs/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/fournisseurs/:id ────────────────────────────────
router.put('/:id', requireMinRole('gerant'), [
  body('nom').optional().trim().notEmpty(),
  body('email').optional({ checkFalsy: true }).isEmail().withMessage('Email invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const existing = db.prepare('SELECT * FROM fournisseurs WHERE id = ? AND magasin_id = ?').get(id, mid);
    if (!existing) return res.status(404).json({ success: false, message: 'Fournisseur introuvable' });

    const fields  = ['nom', 'contact', 'telephone', 'email', 'ville', 'adresse', 'notes'];
    const updates = [];
    const params  = [];

    for (const f of fields) {
      if (req.body[f] !== undefined) {
        updates.push(`${f} = ?`);
        params.push(req.body[f] ? String(req.body[f]).trim() : null);
      }
    }

    if (updates.length === 0) {
      return res.status(400).json({ success: false, message: 'Aucune modification fournie' });
    }

    params.push(id, mid);
    db.prepare(`UPDATE fournisseurs SET ${updates.join(', ')} WHERE id = ? AND magasin_id = ?`).run(...params);
    logFromReq(req, 'MODIFICATION', 'fournisseur', id, req.body.nom || existing.nom);

    return res.json({ success: true, message: 'Fournisseur mis à jour' });
  } catch (err) {
    console.error('[fournisseurs/PUT]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── DELETE /api/fournisseurs/:id ─────────────────────────────
router.delete('/:id', requireMinRole('admin'), (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const existing = db.prepare('SELECT * FROM fournisseurs WHERE id = ? AND magasin_id = ?').get(id, mid);
    if (!existing) return res.status(404).json({ success: false, message: 'Fournisseur introuvable' });

    const nbAppros = db.prepare('SELECT COUNT(*) AS nb FROM approvisionnements WHERE fournisseur_id = ?').get(id).nb;
    if (nbAppros > 0) {
      db.prepare('UPDATE fournisseurs SET actif = 0 WHERE id = ? AND magasin_id = ?').run(id, mid);
      logFromReq(req, 'DESACTIVATION', 'fournisseur', id, existing.nom, { nb_appros: nbAppros });
      return res.json({ success: true, message: 'Fournisseur archivé (historique conservé)' });
    }

    db.prepare('DELETE FROM fournisseurs WHERE id = ? AND magasin_id = ?').run(id, mid);
    logFromReq(req, 'SUPPRESSION', 'fournisseur', id, existing.nom);
    return res.json({ success: true, message: 'Fournisseur supprimé' });
  } catch (err) {
    console.error('[fournisseurs/DELETE]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
