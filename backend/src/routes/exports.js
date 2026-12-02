'use strict';
// ============================================================
//  routes/exports.js – Export Excel (.xlsx) et CSV
// ============================================================
const router  = require('express').Router();
const ExcelJS = require('exceljs');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');

router.use(requireAuth);

// ── GET /api/exports/excel?type=complet|ventes|stock ─────────
router.get('/excel', async (req, res) => {
  const db   = getDB();
  const mid  = req.user.magasin_id;
  const type = req.query.type || 'complet';

  try {
    const wb = new ExcelJS.Workbook();
    wb.creator = 'Poissonnerie Pro';
    wb.created = new Date();

    const headerStyle = {
      font: { bold: true, color: { argb: 'FFFFFFFF' } },
      fill: { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF0C4A6E' } },
    };

    if (type === 'complet' || type === 'ventes') {
      const wsVentes = wb.addWorksheet('Ventes');
      wsVentes.columns = [
        { header: 'N° Facture', key: 'numero_facture', width: 24 },
        { header: 'Date', key: 'date_vente', width: 20 },
        { header: 'Client', key: 'client_nom', width: 22 },
        { header: 'Vendeur', key: 'vendeur_nom', width: 22 },
        { header: 'Mode paiement', key: 'mode_paiement', width: 16 },
        { header: 'Remise (FCFA)', key: 'remise', width: 14 },
        { header: 'Total TTC (FCFA)', key: 'total_ttc', width: 18 },
        { header: 'Statut', key: 'statut', width: 12 },
      ];
      wsVentes.getRow(1).eachCell((c) => Object.assign(c, headerStyle));

      const ventes = db.prepare(`
        SELECT v.numero_facture, v.date_vente, COALESCE(v.client_nom, 'Client comptoir') AS client_nom,
               (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
               v.mode_paiement, v.remise, v.total_ttc, v.statut
        FROM ventes v
        JOIN utilisateurs u ON u.id = v.utilisateur_id
        WHERE v.magasin_id = ?
        ORDER BY v.date_vente DESC
      `).all(mid);

      ventes.forEach((v) => wsVentes.addRow(v));
    }

    if (type === 'complet' || type === 'stock') {
      const wsStock = wb.addWorksheet('Stock Produits');
      wsStock.columns = [
        { header: 'Code', key: 'code_produit', width: 12 },
        { header: 'Produit', key: 'nom', width: 28 },
        { header: 'Catégorie', key: 'categorie_nom', width: 18 },
        { header: 'Prix achat', key: 'prix_achat', width: 14 },
        { header: 'Prix vente', key: 'prix_vente', width: 14 },
        { header: 'Stock actuel', key: 'stock_actuel', width: 14 },
        { header: 'Seuil alerte', key: 'stock_minimum', width: 14 },
        { header: 'Unité', key: 'unite', width: 10 },
      ];
      wsStock.getRow(1).eachCell((c) => Object.assign(c, headerStyle));

      const produits = db.prepare(`
        SELECT p.code_produit, p.nom, COALESCE(c.nom, '-') AS categorie_nom,
               p.prix_achat, p.prix_vente, p.stock_actuel, p.stock_minimum, p.unite
        FROM produits p
        LEFT JOIN categories_produits c ON c.id = p.categorie_id
        WHERE p.magasin_id = ? AND p.actif = 1
        ORDER BY p.nom ASC
      `).all(mid);

      produits.forEach((p) => wsStock.addRow(p));
    }

    const buffer = await wb.xlsx.writeBuffer();
    const filename = `poissonnerie-${type}-${new Date().toISOString().slice(0, 10)}.xlsx`;

    res.setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    res.setHeader('Content-Disposition', `attachment; filename="${filename}"`);
    return res.send(Buffer.from(buffer));
  } catch (err) {
    console.error('[exports/excel]', err);
    return res.status(500).json({ success: false, message: 'Erreur lors de la génération Excel' });
  }
});

module.exports = router;
