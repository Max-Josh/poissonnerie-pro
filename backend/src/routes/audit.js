'use strict';
// ============================================================
//  routes/audit.js – Journal d'audit sécurité & actions
// ============================================================
const router = require('express').Router();
const { getDB } = require('../config/database');
const { requireAuth } = require('../middleware/auth');
const { requireMinRole } = require('../middleware/roleCheck');

router.use(requireAuth, requireMinRole('admin'));

// ── GET /api/audit/logs ──────────────────────────────────────
router.get('/logs', (req, res) => {
  const db    = getDB();
  const limit = Math.min(Math.max(parseInt(req.query.limit || '100', 10) || 100, 1), 500);

  try {
    let sql = 'SELECT * FROM logs_actions';
    const params = [];

    if (req.user.role !== 'super_admin') {
      sql += ' WHERE magasin_id IN (?, 0)';
      params.push(req.user.magasin_id);
    }

    sql += ' ORDER BY created_at DESC, id DESC LIMIT ?';
    params.push(limit);

    const logs = db.prepare(sql).all(...params);
    return res.json({ success: true, data: { logs } });
  } catch (err) {
    console.error('[audit/logs]', err);
    return res.status(500).json({ success: false, message: 'Erreur serveur' });
  }
});

module.exports = router;
