'use strict';
// ============================================================
//  routes/stock.js – Mouvements + Corrections
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');

router.use(requireAuth);

// ── GET /api/stock/mouvements ────────────────────────────────
router.get('/mouvements', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const limit     = Math.min(parseInt(req.query.limit || '200', 10), 1000);
    const produitId = req.query.produit_id ? parseInt(req.query.produit_id, 10) : null;
    const type      = req.query.type_mouvement || null;
    const debut     = req.query.debut || null;
    const fin       = req.query.fin   || null;

    let sql = `
      SELECT ms.*,
             p.nom AS produit_nom, p.unite,
             (u.nom || ' ' || COALESCE(u.prenom, '')) AS agent_nom
      FROM mouvements_stock ms
      JOIN produits p ON p.id = ms.produit_id
      LEFT JOIN utilisateurs u ON u.id = ms.utilisateur_id
      WHERE ms.magasin_id = ?
    `;
    const params = [mid];

    if (produitId) { sql += ' AND ms.produit_id = ?'; params.push(produitId); }
    if (type)      { sql += ' AND ms.type_mouvement = ?'; params.push(type); }
    if (debut)     { sql += ' AND date(ms.date_mouvement) >= ?'; params.push(debut); }
    if (fin)       { sql += ' AND date(ms.date_mouvement) <= ?'; params.push(fin); }

    sql += ' ORDER BY ms.date_mouvement DESC LIMIT ?';
    params.push(limit);

    const mouvements = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { mouvements } });
  } catch (err) {
    console.error('[stock/mouvements]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/stock/correction ───────────────────────────────
router.post('/correction', requireMinRole('gerant'), [
  body('produit_id').isInt({ min: 1 }),
  body('nouvelle_quantite').isFloat({ min: 0 }),
  body('motif').optional().isString(),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const { produit_id, nouvelle_quantite, motif = 'Correction manuelle' } = req.body;

  try {
    const doCorrection = db.transaction(() => {
      const produit = db.prepare(`
        SELECT stock_actuel, nom FROM produits WHERE id = ? AND magasin_id = ? AND actif = 1
      `).get(produit_id, mid);

      if (!produit) throw new Error('Produit introuvable');

      const stockAvant = produit.stock_actuel;
      const stockApres = nouvelle_quantite;
      const diff       = Math.abs(stockApres - stockAvant);

      db.prepare(`UPDATE produits SET stock_actuel = ?, updated_at = datetime('now') WHERE id = ? AND magasin_id = ?`)
        .run(stockApres, produit_id, mid);

      db.prepare(`
        INSERT INTO mouvements_stock
          (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
           utilisateur_id, notes)
        VALUES (?, ?, 'correction', ?, ?, ?, ?, ?)
      `).run(produit_id, mid, diff, stockAvant, stockApres, req.user.sub,
             motif || `Correction manuelle : ${stockAvant} → ${stockApres}`);

      return { produit_id, produit_nom: produit.nom, stock_avant: stockAvant, stock_apres: stockApres };
    });

    const result = doCorrection();
    return res.json({ success: true, message: `Stock corrigé : ${result.stock_avant} → ${result.stock_apres}`, data: result });
  } catch (err) {
    console.error('[stock/correction]', err);
    return res.status(err.message === 'Produit introuvable' ? 404 : 500).json({
      success: false, message: err.message,
    });
  }
});

module.exports = router;
