'use strict';
// ============================================================
//  routes/dashboard.js – KPIs, graphiques et alertes stock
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
    const today         = new Date().toISOString().slice(0, 10);
    const yesterday     = new Date(Date.now() - 86400000).toISOString().slice(0, 10);
    const monthStart    = today.slice(0, 7) + '-01';
    const thirtyDaysAgo = new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10);

    const caJour = db.prepare(`
      SELECT COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) = ? AND statut = 'valide'
    `).get(mid, today).ca;

    const caHier = db.prepare(`
      SELECT COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) = ? AND statut = 'valide'
    `).get(mid, yesterday).ca;

    const caMois = db.prepare(`
      SELECT COALESCE(SUM(total_ttc), 0) AS ca
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) BETWEEN ? AND ? AND statut = 'valide'
    `).get(mid, monthStart, today).ca;

    const nbVentesJour = db.prepare(`
      SELECT COUNT(*) AS nb
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) = ? AND statut = 'valide'
    `).get(mid, today).nb;

    const nbVentesMois = db.prepare(`
      SELECT COUNT(*) AS nb
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) BETWEEN ? AND ? AND statut = 'valide'
    `).get(mid, monthStart, today).nb;

    const nbProduits = db.prepare(`
      SELECT COUNT(*) AS nb FROM produits WHERE magasin_id = ? AND actif = 1
    `).get(mid).nb;

    const valeurStock = db.prepare(`
      SELECT COALESCE(SUM(stock_actuel * prix_achat), 0) AS val_achat,
             COALESCE(SUM(stock_actuel * prix_vente), 0) AS val_vente
      FROM produits
      WHERE magasin_id = ? AND actif = 1
    `).get(mid);

    const alertesStock = db.prepare(`
      SELECT id, code_produit, nom, stock_actuel, stock_minimum, unite
      FROM produits
      WHERE magasin_id = ? AND actif = 1 AND stock_actuel <= stock_minimum
      ORDER BY (stock_actuel - stock_minimum) ASC
      LIMIT 15
    `).all(mid);

    const top5Produits = db.prepare(`
      SELECT p.id, p.nom, p.unite, SUM(vd.quantite) AS qte_totale, SUM(vd.sous_total) AS ca_total
      FROM vente_details vd
      JOIN produits p ON p.id = vd.produit_id
      JOIN ventes v   ON v.id = vd.vente_id
      WHERE v.magasin_id = ? AND date(v.date_vente) BETWEEN ? AND ? AND v.statut = 'valide'
      GROUP BY p.id, p.nom, p.unite
      ORDER BY ca_total DESC
      LIMIT 5
    `).all(mid, monthStart, today);

    const ca30Jours = db.prepare(`
      SELECT date(date_vente) AS jour, COALESCE(SUM(total_ttc), 0) AS ca, COUNT(*) AS nb_ventes
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) >= ? AND statut = 'valide'
      GROUP BY date(date_vente)
      ORDER BY jour ASC
    `).all(mid, thirtyDaysAgo);

    const repartitionPaiements = db.prepare(`
      SELECT mode_paiement, COUNT(*) AS nb, COALESCE(SUM(total_ttc), 0) AS total
      FROM ventes
      WHERE magasin_id = ? AND date(date_vente) BETWEEN ? AND ? AND statut = 'valide'
      GROUP BY mode_paiement
      ORDER BY total DESC
    `).all(mid, monthStart, today);

    const dernieresVentes = db.prepare(`
      SELECT v.id, v.numero_facture, v.total_ttc, v.mode_paiement, v.date_vente,
             v.client_nom, (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      WHERE v.magasin_id = ? AND v.statut = 'valide'
      ORDER BY v.date_vente DESC, v.id DESC
      LIMIT 6
    `).all(mid);

    return res.json({
      success: true,
      message: 'OK',
      data: {
        ca_jour:               caJour,
        ca_hier:               caHier,
        ca_mois:               caMois,
        nb_ventes_jour:        nbVentesJour,
        nb_ventes_mois:        nbVentesMois,
        nb_produits:           nbProduits,
        valeur_stock_achat:    valeurStock.val_achat,
        valeur_stock_vente:    valeurStock.val_vente,
        alertes_stock:         alertesStock,
        top5_produits:         top5Produits,
        ca_30_jours:           ca30Jours,
        repartition_paiements: repartitionPaiements,
        dernieres_ventes:      dernieresVentes,
      },
    });
  } catch (err) {
    console.error('[dashboard/stats]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
