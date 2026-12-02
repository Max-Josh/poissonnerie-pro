'use strict';
// ============================================================
//  routes/rapports.js – Rapports mensuels détaillés
// ============================================================
const router = require('express').Router();
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');

router.use(requireAuth);

// ── GET /api/rapports/mensuel?mois=YYYY-MM ───────────────────
router.get('/mensuel', (req, res) => {
  const db   = getDB();
  const mid  = req.user.magasin_id;
  const mois = /^\d{4}-\d{2}$/.test(req.query.mois || '')
    ? req.query.mois
    : new Date().toISOString().slice(0, 7);

  try {
    const resume = db.prepare(`
      SELECT COUNT(*) AS nb_ventes,
             COALESCE(SUM(total_ttc), 0) AS ca_total,
             COALESCE(AVG(total_ttc), 0) AS panier_moyen,
             COALESCE(SUM(remise), 0) AS total_remises
      FROM ventes
      WHERE magasin_id = ? AND strftime('%Y-%m', date_vente) = ? AND statut = 'valide'
    `).get(mid, mois);

    const margeRow = db.prepare(`
      SELECT COALESCE(SUM(vd.sous_total - (vd.quantite * p.prix_achat)), 0) AS marge_estimee,
             COALESCE(SUM(vd.quantite * p.prix_achat), 0) AS cout_achat
      FROM vente_details vd
      JOIN ventes v ON v.id = vd.vente_id
      JOIN produits p ON p.id = vd.produit_id
      WHERE v.magasin_id = ? AND strftime('%Y-%m', v.date_vente) = ? AND v.statut = 'valide'
    `).get(mid, mois);

    const appros = db.prepare(`
      SELECT COUNT(*) AS nb_appros, COALESCE(SUM(total), 0) AS total_achats
      FROM approvisionnements
      WHERE magasin_id = ? AND strftime('%Y-%m', date_appro) = ? AND statut != 'annule'
    `).get(mid, mois);

    const topProduits = db.prepare(`
      SELECT p.nom, p.unite,
             SUM(vd.quantite) AS qte_vendue,
             SUM(vd.sous_total) AS ca_produit,
             SUM(vd.sous_total - (vd.quantite * p.prix_achat)) AS marge_produit
      FROM vente_details vd
      JOIN ventes v ON v.id = vd.vente_id
      JOIN produits p ON p.id = vd.produit_id
      WHERE v.magasin_id = ? AND strftime('%Y-%m', v.date_vente) = ? AND v.statut = 'valide'
      GROUP BY p.id, p.nom, p.unite
      ORDER BY ca_produit DESC
      LIMIT 10
    `).all(mid, mois);

    const parVendeur = db.prepare(`
      SELECT (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
             u.role,
             COUNT(v.id) AS nb_ventes,
             COALESCE(SUM(v.total_ttc), 0) AS ca_total
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      WHERE v.magasin_id = ? AND strftime('%Y-%m', v.date_vente) = ? AND v.statut = 'valide'
      GROUP BY u.id
      ORDER BY ca_total DESC
    `).all(mid, mois);

    const parPaiement = db.prepare(`
      SELECT mode_paiement,
             COUNT(*) AS nb_ventes,
             COALESCE(SUM(total_ttc), 0) AS total
      FROM ventes
      WHERE magasin_id = ? AND strftime('%Y-%m', date_vente) = ? AND statut = 'valide'
      GROUP BY mode_paiement
      ORDER BY total DESC
    `).all(mid, mois);

    const parJour = db.prepare(`
      SELECT date(date_vente) AS jour,
             COUNT(*) AS nb_ventes,
             COALESCE(SUM(total_ttc), 0) AS ca_jour
      FROM ventes
      WHERE magasin_id = ? AND strftime('%Y-%m', date_vente) = ? AND statut = 'valide'
      GROUP BY date(date_vente)
      ORDER BY jour ASC
    `).all(mid, mois);

    return res.json({
      success: true,
      data: {
        mois,
        resume: { ...resume, ...margeRow, ...appros },
        top_produits: topProduits,
        par_vendeur:  parVendeur,
        par_paiement: parPaiement,
        par_jour:     parJour,
      },
    });
  } catch (err) {
    console.error('[rapports/mensuel]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
