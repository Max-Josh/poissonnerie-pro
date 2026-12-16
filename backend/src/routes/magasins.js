'use strict';
// ============================================================
//  routes/magasins.js – Gestion des magasins & onboarding client
// ============================================================
const router = require('express').Router();
const { body, validationResult } = require('express-validator');
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole, requireRole } = require('../middleware/roleCheck');
const authSvc = require('../services/authService');
const { logFromReq } = require('../services/auditService');

router.use(requireAuth, requireMinRole('admin'));

// ── GET /api/magasins ────────────────────────────────────────
router.get('/', (req, res) => {
  const db = getDB();
  try {
    let sql = `
      SELECT m.*,
             (SELECT COUNT(*) FROM utilisateurs u WHERE u.magasin_id = m.id AND u.actif = 1) AS nb_utilisateurs,
             (SELECT COUNT(*) FROM produits p WHERE p.magasin_id = m.id AND p.actif = 1) AS nb_produits,
             (SELECT COALESCE(SUM(v.total_ttc), 0) FROM ventes v WHERE v.magasin_id = m.id AND v.statut = 'valide') AS ca_total
      FROM magasins m
    `;
    const params = [];
    if (req.user.role !== 'super_admin') {
      sql += ' WHERE m.id = ?';
      params.push(req.user.magasin_id);
    }
    sql += ' ORDER BY m.id ASC';

    const magasins = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { magasins } });
  } catch (err) {
    console.error('[magasins/GET]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── POST /api/magasins (super_admin : magasin + admin initial optionnel) ──
router.post('/', requireRole(['super_admin']), [
  body('code_magasin').trim().notEmpty().withMessage('Code magasin requis'),
  body('nom').trim().notEmpty().withMessage('Nom du magasin requis'),
  body('email').optional({ checkFalsy: true }).isEmail().withMessage('Email magasin invalide'),
  body('admin_initial.email').optional({ checkFalsy: true }).isEmail().withMessage('Email administrateur invalide'),
  body('admin_initial.mot_de_passe').optional({ checkFalsy: true }).isLength({ min: 6 }).withMessage('Mot de passe admin min. 6 caractères'),
], async (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db   = getDB();
  const code = String(req.body.code_magasin).trim().toUpperCase();
  const adminInit = req.body.admin_initial;

  try {
    const exists = db.prepare('SELECT id FROM magasins WHERE UPPER(code_magasin) = ?').get(code);
    if (exists) {
      return res.status(422).json({ success: false, message: 'Ce code magasin existe déjà' });
    }

    if (adminInit && adminInit.email) {
      if (!adminInit.nom || !adminInit.mot_de_passe) {
        return res.status(422).json({
          success: false,
          message: 'Nom, email et mot de passe sont requis pour l\'administrateur initial',
        });
      }
      const userExists = db.prepare('SELECT id FROM utilisateurs WHERE LOWER(email) = LOWER(?)').get(adminInit.email.trim());
      if (userExists) {
        return res.status(422).json({ success: false, message: 'Cet email utilisateur est déjà utilisé' });
      }
    }

    const adminHash = (adminInit && adminInit.email)
      ? await authSvc.hashPassword(adminInit.mot_de_passe)
      : null;

    const result = db.transaction(() => {
      const ins = db.prepare(`
        INSERT INTO magasins (code_magasin, nom, adresse, ville, telephone, email)
        VALUES (?, ?, ?, ?, ?, ?)
      `).run(
        code,
        String(req.body.nom).trim(),
        req.body.adresse ? String(req.body.adresse).trim() : null,
        req.body.ville ? String(req.body.ville).trim() : null,
        req.body.telephone ? String(req.body.telephone).trim() : null,
        req.body.email ? String(req.body.email).trim() : null
      );

      const magasinId = ins.lastInsertRowid;
      let adminUser = null;

      if (adminInit && adminInit.email && adminHash) {
        const uIns = db.prepare(`
          INSERT INTO utilisateurs
            (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role, actif, must_change_password)
          VALUES (?, ?, ?, ?, ?, ?, ?, 'admin', 1, ?)
        `).run(
          magasinId,
          String(adminInit.nom).trim(),
          adminInit.prenom ? String(adminInit.prenom).trim() : null,
          adminInit.email.trim().toLowerCase(),
          adminInit.telephone ? String(adminInit.telephone).trim() : null,
          adminInit.poste ? String(adminInit.poste).trim() : 'Administrateur Magasin',
          adminHash,
          adminInit.must_change_password ? 1 : 0
        );
        adminUser = {
          id: uIns.lastInsertRowid,
          email: adminInit.email.trim().toLowerCase(),
          nom: String(adminInit.nom).trim(),
          role: 'admin',
        };
      }

      return { id: magasinId, code_magasin: code, nom: String(req.body.nom).trim(), admin_created: adminUser };
    })();

    logFromReq(req, 'CREATION', 'magasin', result.id, result.nom, {
      code_magasin: result.code_magasin,
      admin_cree: result.admin_created?.email || null,
    });

    return res.status(201).json({
      success: true,
      message: result.admin_created
        ? `Magasin ${result.code_magasin} et compte admin créés`
        : `Magasin ${result.code_magasin} créé`,
      data: result,
    });
  } catch (err) {
    console.error('[magasins/POST]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

// ── PUT /api/magasins/:id ────────────────────────────────────
router.put('/:id', [
  body('nom').optional().trim().notEmpty(),
  body('email').optional({ checkFalsy: true }).isEmail().withMessage('Email invalide'),
], (req, res) => {
  const errors = validationResult(req);
  if (!errors.isEmpty()) {
    return res.status(422).json({ success: false, message: errors.array()[0].msg, errors: errors.array() });
  }

  const db = getDB();
  const id = parseInt(req.params.id, 10);

  if (req.user.role !== 'super_admin' && id !== req.user.magasin_id) {
    return res.status(403).json({ success: false, message: 'Accès refusé' });
  }

  try {
    const existing = db.prepare('SELECT * FROM magasins WHERE id = ?').get(id);
    if (!existing) return res.status(404).json({ success: false, message: 'Magasin introuvable' });

    const updates = [];
    const params  = [];
    for (const f of ['nom', 'adresse', 'ville', 'telephone', 'email', 'actif']) {
      if (req.body[f] !== undefined) {
        if (f === 'actif' && req.user.role !== 'super_admin') continue;
        updates.push(`${f} = ?`);
        params.push(f === 'actif' ? (req.body[f] ? 1 : 0) : (req.body[f] ? String(req.body[f]).trim() : null));
      }
    }

    if (updates.length === 0) return res.status(400).json({ success: false, message: 'Aucune donnée' });
    params.push(id);
    db.prepare(`UPDATE magasins SET ${updates.join(', ')} WHERE id = ?`).run(...params);
    logFromReq(req, 'MODIFICATION', 'magasin', id, req.body.nom || existing.nom);
    return res.json({ success: true, message: 'Magasin mis à jour' });
  } catch (err) {
    console.error('[magasins/PUT]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
