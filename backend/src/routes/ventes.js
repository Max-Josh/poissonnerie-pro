'use strict';
// ============================================================
//  routes/ventes.js – CRUD Ventes + mouvements stock
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB }  = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');

router.use(requireAuth);

/** Génère un numéro de facture unique: FAC-{MAG_CODE}-{YYYYMMDD}-{RAND4} */
function genererNumeroFacture(codemagasin) {
  const date  = new Date().toISOString().slice(0, 10).replace(/-/g, '');
  const rand  = Math.random().toString(36).substring(2, 6).toUpperCase();
  return `FAC-${codemagasin}-${date}-${rand}`;
}

// ── GET /api/ventes ──────────────────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const debut = req.query.debut || new Date().toISOString().slice(0, 7) + '-01';
    const fin   = req.query.fin   || new Date().toISOString().slice(0, 10);
    const limit = Math.min(parseInt(req.query.limit || '500', 10), 1000);

    const ventes = db.prepare(`
      SELECT v.*,
             (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
             COUNT(vd.id) AS nb_articles
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      LEFT JOIN vente_details vd ON vd.vente_id = v.id
      WHERE v.magasin_id = ?
        AND date(v.date_vente) BETWEEN ? AND ?
        AND v.statut = 'valide'
      GROUP BY v.id
      ORDER BY v.date_vente DESC
      LIMIT ?
    `).all(mid, debut, fin, limit);

    return res.json({ success: true, data: { ventes } });
  } catch (err) {
    console.error('[ventes/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── GET /api/ventes/:id ──────────────────────────────────────
router.get('/:id', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const vente = db.prepare(`
      SELECT v.*, (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
             m.nom AS magasin_nom, m.code_magasin, m.adresse, m.telephone AS magasin_tel
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      JOIN magasins m ON m.id = v.magasin_id
      WHERE v.id = ? AND v.magasin_id = ?
    `).get(id, mid);

    if (!vente) return res.status(404).json({ success: false, message: 'Vente introuvable' });

    const details = db.prepare(`
      SELECT vd.*, p.nom AS produit_nom, p.unite, p.code_produit
      FROM vente_details vd
      JOIN produits p ON p.id = vd.produit_id
      WHERE vd.vente_id = ?
    `).all(id);

    return res.json({ success: true, data: { vente: { ...vente, details } } });
  } catch (err) {
    console.error('[ventes/GET/:id]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/ventes ─────────────────────────────────────────
router.post('/', [
  body('articles').isArray({ min: 1 }).withMessage('Au moins un article requis'),
  body('articles.*.produit_id').isInt({ min: 1 }),
  body('articles.*.quantite').isFloat({ min: 0.001 }),
  body('articles.*.prix_unit').isFloat({ min: 0 }),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;

  try {
    const {
      articles, client_nom, client_telephone, mode_paiement = 'especes',
      remise = 0, notes, tva = 0,
    } = req.body;

    // Récupérer le code magasin pour le n° de facture
    const magasin = db.prepare('SELECT code_magasin FROM magasins WHERE id = ?').get(mid);
    if (!magasin) return res.status(404).json({ success: false, message: 'Magasin introuvable' });

    // Transaction atomique
    const doVente = db.transaction(() => {
      let totalHT = 0;
      const lignesVerifiees = [];

      // 1. Vérifier stock et calculer totaux
      for (const art of articles) {
        const produit = db.prepare(`
          SELECT * FROM produits WHERE id = ? AND magasin_id = ? AND actif = 1
        `).get(art.produit_id, mid);

        if (!produit) throw new Error(`Produit ${art.produit_id} introuvable ou inactif`);
        if (produit.stock_actuel < art.quantite) {
          throw new Error(`Stock insuffisant pour ${produit.nom} (${produit.stock_actuel} ${produit.unite} disponible)`);
        }

        const remisePct  = art.remise_pct || 0;
        const sousTotal  = art.quantite * art.prix_unit * (1 - remisePct / 100);
        totalHT += sousTotal;

        lignesVerifiees.push({ ...art, produit, remise_pct: remisePct, sous_total: sousTotal });
      }

      const remiseMontant = remise;
      const totalApresRemise = Math.max(0, totalHT - remiseMontant);
      const totalTTC = totalApresRemise * (1 + tva / 100);

      // 2. Générer numéro facture
      let numeroFacture;
      let attempts = 0;
      do {
        numeroFacture = genererNumeroFacture(magasin.code_magasin);
        attempts++;
        if (attempts > 10) throw new Error('Impossible de générer un numéro de facture unique');
      } while (db.prepare('SELECT id FROM ventes WHERE numero_facture = ?').get(numeroFacture));

      // 3. Insérer la vente
      const venteResult = db.prepare(`
        INSERT INTO ventes
          (magasin_id, utilisateur_id, numero_facture, client_nom, client_telephone,
           total_ht, tva, total_ttc, remise, mode_paiement, statut, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'valide', ?)
      `).run(mid, req.user.sub, numeroFacture,
             client_nom || null, client_telephone || null,
             totalHT, tva, totalTTC, remiseMontant, mode_paiement, notes || null);

      const venteId = venteResult.lastInsertRowid;

      // 4. Insérer les détails et déduire le stock
      for (const ligne of lignesVerifiees) {
        db.prepare(`
          INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unit, remise_pct, sous_total)
          VALUES (?, ?, ?, ?, ?, ?)
        `).run(venteId, ligne.produit_id, ligne.quantite, ligne.prix_unit, ligne.remise_pct, ligne.sous_total);

        const stockAvant = ligne.produit.stock_actuel;
        const stockApres = stockAvant - ligne.quantite;

        db.prepare(`UPDATE produits SET stock_actuel = ?, updated_at = datetime('now') WHERE id = ?`)
          .run(stockApres, ligne.produit_id);

        db.prepare(`
          INSERT INTO mouvements_stock
            (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
             reference_id, reference_type, utilisateur_id, notes)
          VALUES (?, ?, 'sortie', ?, ?, ?, ?, 'vente', ?, ?)
        `).run(ligne.produit_id, mid, ligne.quantite, stockAvant, stockApres,
               venteId, req.user.sub, `Vente ${numeroFacture}`);
      }

      return { venteId, numeroFacture, totalHT, totalTTC };
    });

    const result = doVente();

    return res.status(201).json({
      success: true,
      message: 'Vente enregistrée',
      data: result,
    });
  } catch (err) {
    console.error('[ventes/POST]', err);
    const isBusinessError = err.message.includes('Stock insuffisant') || err.message.includes('introuvable');
    return res.status(isBusinessError ? 422 : 500).json({
      success: false,
      message: err.message,
    });
  }
});

// ── DELETE /api/ventes/:id (annulation) ──────────────────────
router.delete('/:id', requireMinRole('gerant'), (req, res) => {
  const db   = getDB();
  const mid  = req.user.magasin_id;
  const id   = parseInt(req.params.id, 10);
  const role = req.user.role;

  try {
    const vente = db.prepare(`
      SELECT v.*, (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      WHERE v.id = ? AND v.magasin_id = ?
    `).get(id, mid);

    if (!vente) return res.status(404).json({ success: false, message: 'Vente introuvable' });
    if (vente.statut === 'annule') {
      return res.status(422).json({ success: false, message: 'Cette vente est déjà annulée' });
    }

    // Gérant : délai 24h
    if (role === 'gerant') {
      const dateVente = new Date(vente.date_vente);
      const heures    = (Date.now() - dateVente.getTime()) / 3600000;
      if (heures > 24) {
        return res.status(403).json({
          success: false,
          message: 'Annulation impossible : la vente date de plus de 24h. Contactez un administrateur.',
          data: { heures_ecoulees: Math.round(heures * 10) / 10 },
        });
      }
    }

    const doAnnulation = db.transaction(() => {
      const details = db.prepare('SELECT * FROM vente_details WHERE vente_id = ?').all(id);

      for (const ligne of details) {
        const produit    = db.prepare('SELECT stock_actuel FROM produits WHERE id = ?').get(ligne.produit_id);
        const stockAvant = produit.stock_actuel;
        const stockApres = stockAvant + ligne.quantite;

        db.prepare(`UPDATE produits SET stock_actuel = ?, updated_at = datetime('now') WHERE id = ?`)
          .run(stockApres, ligne.produit_id);

        db.prepare(`
          INSERT INTO mouvements_stock
            (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
             reference_id, reference_type, utilisateur_id, notes)
          VALUES (?, ?, 'retour', ?, ?, ?, ?, 'vente', ?, 'Annulation vente')
        `).run(ligne.produit_id, mid, ligne.quantite, stockAvant, stockApres,
               id, req.user.sub);
      }

      db.prepare(`
        UPDATE ventes SET statut = 'annule', updated_at = datetime('now') WHERE id = ? AND magasin_id = ?
      `).run(id, mid);
    });

    doAnnulation();

    return res.json({ success: true, message: 'Vente annulée – stock restauré' });
  } catch (err) {
    console.error('[ventes/DELETE]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── GET /api/ventes/:id/facture ──────────────────────────────
router.get('/:id/facture', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  const id  = parseInt(req.params.id, 10);

  try {
    const vente = db.prepare(`
      SELECT v.*, (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
             m.nom AS magasin_nom, m.adresse AS magasin_adresse,
             m.ville AS magasin_ville, m.telephone AS magasin_tel, m.email AS magasin_email
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      JOIN magasins m ON m.id = v.magasin_id
      WHERE v.id = ? AND v.magasin_id = ?
    `).get(id, mid);

    if (!vente) return res.status(404).json({ success: false, message: 'Vente introuvable' });

    const details = db.prepare(`
      SELECT vd.*, p.nom AS produit_nom, p.unite, p.code_produit
      FROM vente_details vd
      JOIN produits p ON p.id = vd.produit_id
      WHERE vd.vente_id = ?
    `).all(id);

    return res.json({ success: true, data: { facture: { ...vente, details } } });
  } catch (err) {
    console.error('[ventes/facture]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
