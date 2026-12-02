'use strict';
// ============================================================
//  routes/approvisionnements.js – Approvisionnements sécurisés
// ============================================================
const crypto = require('crypto');
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');
const { logFromReq } = require('../services/auditService');

router.use(requireAuth);

function genererNumeroBon(codeMagasin) {
  const date = new Date().toISOString().slice(0, 10).replace(/-/g, '');
  const rand = crypto.randomBytes(2).toString('hex').toUpperCase();
  return `BON-${codeMagasin}-${date}-${rand}`;
}

// ── GET /api/approvisionnements ──────────────────────────────
router.get('/', (req, res) => {
  const db  = getDB();
  const mid = req.user.magasin_id;
  try {
    if (req.query.id) {
      const appro = db.prepare(`
        SELECT a.*, f.nom AS fournisseur_nom,
               (u.nom || ' ' || COALESCE(u.prenom, '')) AS agent_nom
        FROM approvisionnements a
        LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id
        LEFT JOIN utilisateurs u ON u.id = a.utilisateur_id
        WHERE a.id = ? AND a.magasin_id = ?
      `).get(parseInt(req.query.id, 10), mid);

      if (!appro) return res.status(404).json({ success: false, message: 'Bon introuvable' });

      appro.lignes = db.prepare(`
        SELECT ad.*, p.nom AS produit_nom, p.unite
        FROM appro_details ad
        JOIN produits p ON p.id = ad.produit_id
        WHERE ad.appro_id = ?
      `).all(appro.id);

      return res.json({ success: true, data: { approvisionnement: appro } });
    }

    const debut = req.query.debut || new Date().toISOString().slice(0, 7) + '-01';
    const fin   = req.query.fin   || new Date().toISOString().slice(0, 10);

    const appros = db.prepare(`
      SELECT a.*, f.nom AS fournisseur_nom,
             (u.nom || ' ' || COALESCE(u.prenom, '')) AS agent_nom,
             COUNT(ad.id) AS nb_articles
      FROM approvisionnements a
      LEFT JOIN fournisseurs  f  ON f.id  = a.fournisseur_id
      LEFT JOIN utilisateurs  u  ON u.id  = a.utilisateur_id
      LEFT JOIN appro_details ad ON ad.appro_id = a.id
      WHERE a.magasin_id = ? AND date(a.date_appro) BETWEEN ? AND ?
      GROUP BY a.id
      ORDER BY a.date_appro DESC, a.id DESC
    `).all(mid, debut, fin);

    return res.json({ success: true, data: { approvisionnements: appros } });
  } catch (err) {
    console.error('[appros/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/approvisionnements ─────────────────────────────
router.post('/', requireMinRole('gerant'), [
  body('articles').isArray({ min: 1 }).withMessage('Au moins un article requis'),
  body('articles.*.produit_id').isInt({ min: 1 }),
  body('articles.*.quantite').isFloat({ min: 0.001 }),
  body('articles.*.prix_unitaire').isFloat({ min: 0 }),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: 'Données invalides', errors: errors.array() });
  }

  const db  = getDB();
  const mid = req.user.magasin_id;
  const { articles, fournisseur_id, numero_bon_fournisseur, notes } = req.body;

  try {
    const magasin = db.prepare('SELECT code_magasin FROM magasins WHERE id = ?').get(mid);
    if (!magasin) return res.status(404).json({ success: false, message: 'Magasin introuvable' });

    if (fournisseur_id) {
      const fourn = db.prepare('SELECT id FROM fournisseurs WHERE id = ? AND magasin_id = ? AND actif = 1')
        .get(parseInt(fournisseur_id, 10), mid);
      if (!fourn) {
        return res.status(422).json({ success: false, message: 'Fournisseur introuvable pour ce magasin' });
      }
    }

    const doAppro = db.transaction(() => {
      let total = 0;
      const lignes = [];

      for (const art of articles) {
        const pid     = parseInt(art.produit_id, 10);
        const qte     = parseFloat(art.quantite);
        const pu      = parseFloat(art.prix_unitaire);
        const produit = db.prepare('SELECT id, nom, stock_actuel FROM produits WHERE id = ? AND magasin_id = ? AND actif = 1')
          .get(pid, mid);

        if (!produit) {
          throw new Error(`Produit ${pid} introuvable dans ce magasin`);
        }

        const sousTotal = Math.round(qte * pu * 100) / 100;
        total += sousTotal;
        lignes.push({ pid, qte, pu, sousTotal, produit });
      }

      let numeroBon;
      let attempts = 0;
      do {
        numeroBon = genererNumeroBon(magasin.code_magasin);
        attempts++;
        if (attempts > 15) throw new Error('Impossible de générer un numéro de bon unique');
      } while (db.prepare('SELECT id FROM approvisionnements WHERE numero_bon = ?').get(numeroBon));

      const approResult = db.prepare(`
        INSERT INTO approvisionnements
          (magasin_id, fournisseur_id, utilisateur_id, numero_bon,
           numero_bon_fournisseur, total, statut, notes)
        VALUES (?, ?, ?, ?, ?, ?, 'recu', ?)
      `).run(
        mid,
        fournisseur_id ? parseInt(fournisseur_id, 10) : null,
        req.user.sub,
        numeroBon,
        numero_bon_fournisseur ? String(numero_bon_fournisseur).trim() : null,
        total,
        notes ? String(notes).trim() : null
      );

      const approId = approResult.lastInsertRowid;

      for (const l of lignes) {
        const current    = db.prepare('SELECT stock_actuel FROM produits WHERE id = ?').get(l.pid);
        const stockAvant = current.stock_actuel;
        const stockApres = Math.round((stockAvant + l.qte) * 1000) / 1000;

        db.prepare(`
          INSERT INTO appro_details (appro_id, produit_id, quantite, prix_achat_unit, sous_total)
          VALUES (?, ?, ?, ?, ?)
        `).run(approId, l.pid, l.qte, l.pu, l.sousTotal);

        db.prepare(`UPDATE produits SET stock_actuel = ?, prix_achat = ?, updated_at = datetime('now') WHERE id = ? AND magasin_id = ?`)
          .run(stockApres, l.pu, l.pid, mid);

        db.prepare(`
          INSERT INTO mouvements_stock
            (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres,
             reference_id, reference_type, utilisateur_id, notes)
          VALUES (?, ?, 'entree', ?, ?, ?, ?, 'approvisionnement', ?, ?)
        `).run(l.pid, mid, l.qte, stockAvant, stockApres, approId, req.user.sub, `Approvisionnement ${numeroBon}`);
      }

      return { approId, numeroBon, total };
    });

    const result = doAppro();
    logFromReq(req, 'CREATION', 'approvisionnement', result.approId, result.numeroBon, { total: result.total });
    return res.status(201).json({ success: true, message: `Bon ${result.numeroBon} enregistré`, data: result });
  } catch (err) {
    console.error('[appros/POST]', err);
    const isBiz = err.message.includes('introuvable');
    return res.status(isBiz ? 422 : 500).json({ success: false, message: isBiz ? err.message : 'Erreur serveur' });
  }
});

module.exports = router;
