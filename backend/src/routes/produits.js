'use strict';
// ============================================================
//  routes/produits.js – CRUD Produits
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');

router.use(requireAuth);

// ── GET /api/produits ────────────────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const { categorie_id, search, avec_inactifs } = req.query;
    let sql = `
      SELECT p.*, c.nom AS categorie_nom, c.couleur AS categorie_couleur
      FROM produits p
      LEFT JOIN categories_produits c ON c.id = p.categorie_id
      WHERE p.magasin_id = ?
    `;
    const params = [mid];

    if (!avec_inactifs) { sql += ' AND p.actif = 1'; }
    if (categorie_id)   { sql += ' AND p.categorie_id = ?'; params.push(categorie_id); }
    if (search)         { sql += ' AND p.nom LIKE ?'; params.push(`%${search}%`); }
    sql += ' ORDER BY p.nom ASC';

    const produits = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { produits } });
  } catch (err) {
    console.error('[produits/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/produits ───────────────────────────────────────
router.post('/', requireMinRole('gerant'), [
  body('nom').notEmpty().withMessage('Le nom est requis'),
  body('prix_vente').isFloat({ min: 0 }).withMessage('Prix de vente invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const {
    categorie_id, code_produit, nom, description,
    prix_achat = 0, prix_vente, stock_actuel = 0, stock_minimum = 0, unite = 'kg',
  } = req.body;

  try {
    const result = db.prepare(`
      INSERT INTO produits
        (magasin_id, categorie_id, code_produit, nom, description,
         prix_achat, prix_vente, stock_actuel, stock_minimum, unite)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    `).run(mid, categorie_id || null, code_produit || null, nom, description || null,
           prix_achat, prix_vente, stock_actuel, stock_minimum, unite);

    return res.status(201).json({
      success: true,
      message: 'Produit créé',
      data: { id: result.lastInsertRowid },
    });
  } catch (err) {
    console.error('[produits/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/produits/:id ────────────────────────────────────
router.put('/:id', requireMinRole('gerant'), [
  body('nom').optional().notEmpty(),
  body('prix_vente').optional().isFloat({ min: 0 }),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const existing = db.prepare('SELECT * FROM produits WHERE id = ? AND magasin_id = ?').get(id, mid);
    if (!existing) return res.status(404).json({ success: false, message: 'Produit introuvable' });

    const fields = [
      'categorie_id', 'code_produit', 'nom', 'description',
      'prix_achat', 'prix_vente', 'stock_actuel', 'stock_minimum', 'unite', 'actif',
    ];
    const updates = [];
    const params  = [];

    for (const f of fields) {
      if (req.body[f] !== undefined) {
        updates.push(`${f} = ?`);
        params.push(req.body[f]);
      }
    }

    if (updates.length === 0) {
      return res.status(400).json({ success: false, message: 'Aucun champ à mettre à jour' });
    }

    updates.push("updated_at = datetime('now')");
    params.push(id, mid);

    db.prepare(`UPDATE produits SET ${updates.join(', ')} WHERE id = ? AND magasin_id = ?`)
      .run(...params);

    return res.json({ success: true, message: 'Produit mis à jour' });
  } catch (err) {
    console.error('[produits/PUT]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── DELETE /api/produits/:id ─────────────────────────────────
router.delete('/:id', requireMinRole('gerant'), (req, res) => {
  const db   = getDB();
  const mid  = req.user.magasin_id;
  const id   = parseInt(req.params.id, 10);
  const role = req.user.role;

  try {
    const produit = db.prepare('SELECT * FROM produits WHERE id = ? AND magasin_id = ?').get(id, mid);
    if (!produit) return res.status(404).json({ success: false, message: 'Produit introuvable' });

    // Vérifier dépendances (ventes liées)
    const nbVentes = db.prepare(`
      SELECT COUNT(*) AS nb FROM vente_details WHERE produit_id = ?
    `).get(id).nb;

    const hasDeps = nbVentes > 0;

    if (role === 'super_admin' && req.body.suppression_definitive && !hasDeps) {
      db.prepare('DELETE FROM produits WHERE id = ? AND magasin_id = ?').run(id, mid);
      return res.json({ success: true, message: 'Produit supprimé définitivement' });
    }

    if (role === 'gerant' && hasDeps) {
      return res.status(403).json({
        success: false,
        message: 'Impossible de désactiver ce produit : ventes existantes',
      });
    }

    // Désactivation (soft delete)
    db.prepare(`UPDATE produits SET actif = 0, updated_at = datetime('now') WHERE id = ? AND magasin_id = ?`)
      .run(id, mid);

    return res.json({
      success: true,
      message: 'Produit désactivé',
      data: { dependances: hasDeps ? ['ventes liées'] : [] },
    });
  } catch (err) {
    console.error('[produits/DELETE]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── GET /api/produits/categories ─────────────────────────────
router.get('/categories', (req, res) => {
  try {
    const categories = getDB().prepare('SELECT * FROM categories_produits ORDER BY nom').all();
    return res.json({ success: true, data: { categories } });
  } catch (err) {
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
