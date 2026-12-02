'use strict';
// ============================================================
//  routes/produits.js – CRUD Produits + Catégories
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');
const { logFromReq } = require('../services/auditService');

const VALID_UNITS = ['kg', 'g', 'piece', 'lot', 'litre'];

router.use(requireAuth);

// ── GET /api/produits/categories ─────────────────────────────
router.get('/categories', (req, res) => {
  try {
    const categories = getDB().prepare('SELECT * FROM categories_produits ORDER BY nom').all();
    return res.json({ success: true, data: { categories } });
  } catch (err) {
    console.error('[produits/categories]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── GET /api/produits ────────────────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const { categorie_id, search, avec_inactifs, code } = req.query;
    let sql = `
      SELECT p.*, c.nom AS categorie_nom, c.couleur AS categorie_couleur
      FROM produits p
      LEFT JOIN categories_produits c ON c.id = p.categorie_id
      WHERE p.magasin_id = ?
    `;
    const params = [mid];

    if (!avec_inactifs) { sql += ' AND p.actif = 1'; }
    if (categorie_id)   { sql += ' AND p.categorie_id = ?'; params.push(parseInt(categorie_id, 10)); }
    if (code)           { sql += ' AND UPPER(p.code_produit) = UPPER(?)'; params.push(String(code).trim()); }
    if (search) {
      sql += ' AND (p.nom LIKE ? OR p.code_produit LIKE ?)';
      params.push(`%${search}%`, `%${search}%`);
    }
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
  body('nom').trim().notEmpty().withMessage('Le nom est requis'),
  body('prix_vente').isFloat({ min: 0 }).withMessage('Prix de vente invalide'),
  body('prix_achat').optional().isFloat({ min: 0 }).withMessage('Prix d\'achat invalide'),
  body('stock_actuel').optional().isFloat({ min: 0 }).withMessage('Stock initial invalide'),
  body('stock_minimum').optional().isFloat({ min: 0 }).withMessage('Stock minimum invalide'),
  body('unite').optional().isIn(VALID_UNITS).withMessage('Unité invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const {
    categorie_id, code_produit, nom, description,
    prix_achat = 0, prix_vente, stock_actuel = 0, stock_minimum = 0, unite = 'kg',
  } = req.body;

  try {
    const result = db.transaction(() => {
      const ins = db.prepare(`
        INSERT INTO produits
          (magasin_id, categorie_id, code_produit, nom, description,
           prix_achat, prix_vente, stock_actuel, stock_minimum, unite)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      `).run(
        mid,
        categorie_id ? parseInt(categorie_id, 10) : null,
        code_produit ? String(code_produit).trim() : null,
        String(nom).trim(),
        description ? String(description).trim() : null,
        parseFloat(prix_achat) || 0,
        parseFloat(prix_vente),
        parseFloat(stock_actuel) || 0,
        parseFloat(stock_minimum) || 0,
        unite
      );

      if (parseFloat(stock_actuel) > 0) {
        db.prepare(`
          INSERT INTO mouvements_stock
            (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
             utilisateur_id, notes)
          VALUES (?, ?, 'entree', ?, 0, ?, ?, 'Stock initial à la création')
        `).run(ins.lastInsertRowid, mid, parseFloat(stock_actuel), parseFloat(stock_actuel), req.user.sub);
      }

      return ins.lastInsertRowid;
    })();

    logFromReq(req, 'CREATION', 'produit', result, nom, { prix_vente, unite });
    return res.status(201).json({
      success: true,
      message: 'Produit créé avec succès',
      data: { id: result },
    });
  } catch (err) {
    console.error('[produits/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/produits/:id ────────────────────────────────────
// Note : stock_actuel doit passer par /api/stock/correction pour préserver la traçabilité
router.put('/:id', requireMinRole('gerant'), [
  body('nom').optional().trim().notEmpty(),
  body('prix_vente').optional().isFloat({ min: 0 }),
  body('prix_achat').optional().isFloat({ min: 0 }),
  body('stock_minimum').optional().isFloat({ min: 0 }),
  body('unite').optional().isIn(VALID_UNITS),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données invalides', errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const existing = db.prepare('SELECT * FROM produits WHERE id = ? AND magasin_id = ?').get(id, mid);
    if (!existing) return res.status(404).json({ success: false, message: 'Produit introuvable' });

    const fields = [
      'categorie_id', 'code_produit', 'nom', 'description',
      'prix_achat', 'prix_vente', 'stock_minimum', 'unite', 'actif',
    ];
    const updates = [];
    const params  = [];

    for (const f of fields) {
      if (req.body[f] !== undefined) {
        updates.push(`${f} = ?`);
        params.push(req.body[f] === '' && (f === 'categorie_id' || f === 'code_produit') ? null : req.body[f]);
      }
    }

    if (updates.length === 0) {
      return res.status(400).json({ success: false, message: 'Aucun champ à mettre à jour' });
    }

    updates.push("updated_at = datetime('now')");
    params.push(id, mid);

    db.prepare(`UPDATE produits SET ${updates.join(', ')} WHERE id = ? AND magasin_id = ?`).run(...params);
    logFromReq(req, 'MODIFICATION', 'produit', id, req.body.nom || existing.nom);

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

    const nbVentes = db.prepare('SELECT COUNT(*) AS nb FROM vente_details WHERE produit_id = ?').get(id).nb;
    const hasDeps  = nbVentes > 0;

    if (role === 'super_admin' && req.body && req.body.suppression_definitive && !hasDeps) {
      db.prepare('DELETE FROM produits WHERE id = ? AND magasin_id = ?').run(id, mid);
      logFromReq(req, 'SUPPRESSION', 'produit', id, produit.nom);
      return res.json({ success: true, message: 'Produit supprimé définitivement' });
    }

    if (role === 'gerant' && hasDeps) {
      return res.status(403).json({
        success: false,
        message: 'Impossible de désactiver ce produit : ventes existantes',
      });
    }

    db.prepare(`UPDATE produits SET actif = 0, updated_at = datetime('now') WHERE id = ? AND magasin_id = ?`)
      .run(id, mid);
    logFromReq(req, 'DESACTIVATION', 'produit', id, produit.nom);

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

module.exports = router;
