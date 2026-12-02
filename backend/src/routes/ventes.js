'use strict';
// ============================================================
//  routes/ventes.js – POS / Ventes sécurisées + factures + annulation
// ============================================================
const crypto = require('crypto');
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');
const { logFromReq } = require('../services/auditService');

const VALID_PAYMENTS = ['especes', 'carte', 'mobile_money', 'virement', 'credit'];

router.use(requireAuth);

function genererNumeroFacture(codeMagasin) {
  const date = new Date().toISOString().slice(0, 10).replace(/-/g, '');
  const rand = crypto.randomBytes(2).toString('hex').toUpperCase();
  return `FAC-${codeMagasin}-${date}-${rand}`;
}

function parseSqliteUtc(str) {
  if (!str) return new Date(0);
  if (str.includes('T') && str.endsWith('Z')) return new Date(str);
  return new Date(str.replace(' ', 'T') + 'Z');
}

// ── GET /api/ventes ──────────────────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    const debut  = req.query.debut  || new Date().toISOString().slice(0, 7) + '-01';
    const fin    = req.query.fin    || new Date().toISOString().slice(0, 10);
    const statut = req.query.statut || 'tous';
    const search = (req.query.search || '').trim();
    const limit  = Math.min(Math.max(parseInt(req.query.limit || '500', 10) || 500, 1), 1000);

    let sql = `
      SELECT v.*,
             (u.nom || ' ' || COALESCE(u.prenom, '')) AS vendeur_nom,
             COUNT(vd.id) AS nb_articles
      FROM ventes v
      JOIN utilisateurs u ON u.id = v.utilisateur_id
      LEFT JOIN vente_details vd ON vd.vente_id = v.id
      WHERE v.magasin_id = ?
        AND date(v.date_vente) BETWEEN ? AND ?
    `;
    const params = [mid, debut, fin];

    if (statut && statut !== 'tous') {
      sql += ' AND v.statut = ?';
      params.push(statut);
    }
    if (search) {
      sql += ' AND (v.numero_facture LIKE ? OR COALESCE(v.client_nom, \'\') LIKE ?)';
      params.push(`%${search}%`, `%${search}%`);
    }

    sql += ' GROUP BY v.id ORDER BY v.date_vente DESC, v.id DESC LIMIT ?';
    params.push(limit);

    const ventes = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { ventes } });
  } catch (err) {
    console.error('[ventes/GET]', err);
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
             m.nom AS magasin_nom, m.code_magasin, m.adresse AS magasin_adresse,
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
  body('articles.*.remise_pct').optional().isFloat({ min: 0, max: 100 }),
  body('remise').optional().isFloat({ min: 0 }),
  body('tva').optional().isFloat({ min: 0, max: 50 }),
  body('mode_paiement').optional().isIn(VALID_PAYMENTS),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données de vente invalides', errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const canOverridePrice = ['gerant', 'admin', 'super_admin'].includes(req.user.role);

  try {
    const {
      articles, client_nom, client_telephone, mode_paiement = 'especes',
      remise = 0, notes, tva = 0,
    } = req.body;

    const magasin = db.prepare('SELECT code_magasin FROM magasins WHERE id = ?').get(mid);
    if (!magasin) return res.status(404).json({ success: false, message: 'Magasin introuvable' });

    const doVente = db.transaction(() => {
      let totalHT = 0;
      const lignesVerifiees = [];

      // Agréger les quantités par produit si le même produit apparaît plusieurs fois
      const reqQtyByProd = new Map();
      for (const art of articles) {
        const pid = parseInt(art.produit_id, 10);
        reqQtyByProd.set(pid, (reqQtyByProd.get(pid) || 0) + parseFloat(art.quantite));
      }

      for (const art of articles) {
        const pid     = parseInt(art.produit_id, 10);
        const qte     = parseFloat(art.quantite);
        const produit = db.prepare(`
          SELECT * FROM produits WHERE id = ? AND magasin_id = ? AND actif = 1
        `).get(pid, mid);

        if (!produit) throw new Error(`Produit ${pid} introuvable ou inactif`);
        if (produit.stock_actuel < reqQtyByProd.get(pid)) {
          throw new Error(`Stock insuffisant pour ${produit.nom} (${produit.stock_actuel} ${produit.unite} disponible)`);
        }

        // Sécurité prix : prix catalogue imposé pour les vendeurs
        const prixUnit = (canOverridePrice && art.prix_unit !== undefined && parseFloat(art.prix_unit) >= 0)
          ? parseFloat(art.prix_unit)
          : produit.prix_vente;

        const remisePct = Math.min(Math.max(parseFloat(art.remise_pct || 0), 0), 100);
        const sousTotal = Math.round(qte * prixUnit * (1 - remisePct / 100) * 100) / 100;
        totalHT += sousTotal;

        lignesVerifiees.push({ produit_id: pid, quantite: qte, prix_unit: prixUnit, produit, remise_pct: remisePct, sous_total: sousTotal });
      }

      const remiseMontant = Math.min(Math.max(parseFloat(remise || 0), 0), totalHT);
      const tvaPct        = Math.min(Math.max(parseFloat(tva || 0), 0), 50);
      const totalApresRemise = Math.max(0, totalHT - remiseMontant);
      const totalTTC         = Math.round(totalApresRemise * (1 + tvaPct / 100) * 100) / 100;

      let numeroFacture;
      let attempts = 0;
      do {
        numeroFacture = genererNumeroFacture(magasin.code_magasin);
        attempts++;
        if (attempts > 15) throw new Error('Impossible de générer un numéro de facture unique');
      } while (db.prepare('SELECT id FROM ventes WHERE numero_facture = ?').get(numeroFacture));

      const venteResult = db.prepare(`
        INSERT INTO ventes
          (magasin_id, utilisateur_id, numero_facture, client_nom, client_telephone,
           total_ht, tva, total_ttc, remise, mode_paiement, statut, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'valide', ?)
      `).run(
        mid, req.user.sub, numeroFacture,
        client_nom ? String(client_nom).trim() : null,
        client_telephone ? String(client_telephone).trim() : null,
        totalHT, tvaPct, totalTTC, remiseMontant, mode_paiement, notes ? String(notes).trim() : null
      );

      const venteId = venteResult.lastInsertRowid;

      for (const ligne of lignesVerifiees) {
        const freshProd  = db.prepare('SELECT stock_actuel FROM produits WHERE id = ?').get(ligne.produit_id);
        const stockAvant = freshProd.stock_actuel;
        const stockApres = Math.round((stockAvant - ligne.quantite) * 1000) / 1000;

        db.prepare(`
          INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unit, remise_pct, sous_total)
          VALUES (?, ?, ?, ?, ?, ?)
        `).run(venteId, ligne.produit_id, ligne.quantite, ligne.prix_unit, ligne.remise_pct, ligne.sous_total);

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
    logFromReq(req, 'CREATION', 'vente', result.venteId, result.numeroFacture, { total_ttc: result.totalTTC });

    return res.status(201).json({
      success: true,
      message: `Vente ${result.numeroFacture} enregistrée`,
      data: result,
    });
  } catch (err) {
    console.error('[ventes/POST]', err);
    const isBusinessError = err.message.includes('Stock insuffisant') || err.message.includes('introuvable');
    return res.status(isBusinessError ? 422 : 500).json({
      success: false,
      message: isBusinessError ? err.message : 'Erreur serveur lors de la vente',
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

    if (role === 'gerant') {
      const dateVente = parseSqliteUtc(vente.date_vente);
      const heures    = (Date.now() - dateVente.getTime()) / 3600000;
      if (heures > 24) {
        return res.status(403).json({
          success: false,
          message: 'Annulation impossible : la vente date de plus de 24h. Contactez un administrateur.',
          data: { heures_ecoulees: Math.round(heures * 10) / 10 },
        });
      }
    }

    db.transaction(() => {
      const details = db.prepare('SELECT * FROM vente_details WHERE vente_id = ?').all(id);

      for (const ligne of details) {
        const produit    = db.prepare('SELECT stock_actuel FROM produits WHERE id = ?').get(ligne.produit_id);
        const stockAvant = produit.stock_actuel;
        const stockApres = Math.round((stockAvant + ligne.quantite) * 1000) / 1000;

        db.prepare(`UPDATE produits SET stock_actuel = ?, updated_at = datetime('now') WHERE id = ?`)
          .run(stockApres, ligne.produit_id);

        db.prepare(`
          INSERT INTO mouvements_stock
            (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
             reference_id, reference_type, utilisateur_id, notes)
          VALUES (?, ?, 'retour', ?, ?, ?, ?, 'vente', ?, ?)
        `).run(ligne.produit_id, mid, ligne.quantite, stockAvant, stockApres,
               id, req.user.sub, `Annulation ${vente.numero_facture}`);
      }

      db.prepare(`
        UPDATE ventes SET statut = 'annule', updated_at = datetime('now') WHERE id = ? AND magasin_id = ?
      `).run(id, mid);
    })();

    logFromReq(req, 'ANNULATION', 'vente', id, vente.numero_facture, { total_ttc: vente.total_ttc });
    return res.json({ success: true, message: 'Vente annulée – stock restauré' });
  } catch (err) {
    console.error('[ventes/DELETE]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
