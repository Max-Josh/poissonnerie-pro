'use strict';
// ============================================================
//  routes/dashboard.js – KPIs tableau de bord
// ============================================================
const router = require('express').Router();
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');

router.use(requireAuth);

// ── GET /api/dashboard/stats ─────────────────────────────────
router.get('/stats', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;

  try {
    const today      = new Date().toISOString().slice(0, 10);
    const monthStart = today.slice(0, 7) + '-01';
    const thirtyDaysAgo = new Date(Date.now() - 30 * 24 * 60 * 60 * 1000).toISOString().slice(0, 10);

    // 1. CA aujourd'hui
    const caJour = db.prepare(`
      SELECT COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) = ? AND statut = 'valide'
    `).get(mid, today).ca;

    // 2. CA du mois
    const caMois = db.prepare(`
      SELECT COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) BETWEEN ? AND ? AND statut = 'valide'
    `).get(mid, monthStart, today).ca;

    // 3. Nombre de ventes aujourd'hui
    const nbVentesJour = db.prepare(`
      SELECT COUNT(*) AS nb
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) = ? AND statut = 'valide'
    `).get(mid, today).nb;

    // 4. Nombre de produits actifs
    const nbProduits = db.prepare(`
      SELECT COUNT(*) AS nb FROM produits WHERE magasin_id = ? AND actif = 1
    `).get(mid).nb;

    // 5. Alertes stock
    const alertesStock = db.prepare(`
      SELECT id, nom, stock_actuel, stock_minimum, unite
      FROM produits
      WHERE magasin_id = ? AND actif = 1 AND stock_actuel <= stock_minimum
      ORDER BY (stock_actuel - stock_minimum) ASC
      LIMIT 10
    `).all(mid);

    // 6. Top 5 produits ce mois
    const top5Produits = db.prepare(`
      SELECT p.nom, SUM(vd.quantite) AS qte_totale, SUM(vd.sous_total) AS ca_total
      FROM vente_details vd
      JOIN produits p ON p.id = vd.produit_id
      JOIN ventes v   ON v.id = vd.vente_id
      WHERE v.magasin_id = ? AND date(v.date_vente) BETWEEN ? AND ? AND v.statut = 'valide'
      GROUP BY p.id, p.nom
      ORDER BY qte_totale DESC
      LIMIT 5
    `).all(mid, monthStart, today);

    // 7. CA par jour (30 derniers jours)
    const ca30Jours = db.prepare(`
      SELECT date(date_vente) AS jour, COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) >= ? AND statut = 'valide'
      GROUP BY date(date_vente)
      ORDER BY jour ASC
    `).all(mid, thirtyDaysAgo);

    // 8. Dernières ventes
    const dernieresVentes = db.prepare(`
      SELECT v.numero_facture, v.total_ttc, v.mode_paiement, v.date_vente,
             v.client_nom, u.nom AS vendeur
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      WHERE v.magasin_id = ? AND v.statut = 'valide'
      ORDER BY v.date_vente DESC
      LIMIT 5
    `).all(mid);

    return res.json({
      success: true,
      message: 'OK',
      data: {
        ca_jour:          caJour,
        ca_mois:          caMois,
        nb_ventes_jour:   nbVentesJour,
        nb_produits:      nbProduits,
        alertes_stock:    alertesStock,
        top5_produits:    top5Produits,
        ca_30_jours:      ca30Jours,
        dernieres_ventes: dernieresVentes,
      },
    });
  } catch (err) {
    console.error('[dashboard/stats]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
