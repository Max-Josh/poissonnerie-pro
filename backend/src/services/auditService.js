'use strict';
// ============================================================
//  src/services/auditService.js – Journalisation des actions
// ============================================================
const { getDB } = require('../config/database');

/**
 * Enregistre une action dans logs_actions sans jamais bloquer la requête.
 */
function logAction({
  magasin_id      = 0,
  utilisateur_id  = 0,
  utilisateur_nom = 'Système',
  role            = 'inconnu',
  action,
  entite,
  entite_id       = null,
  entite_nom      = null,
  details         = null,
  ip_address      = null,
  statut          = 'succes',
}) {
  try {
    const db = getDB();
    db.prepare(`
      INSERT INTO logs_actions
        (magasin_id, utilisateur_id, utilisateur_nom, role,
         action, entite, entite_id, entite_nom, details, ip_address, statut)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    `).run(
      magasin_id,
      utilisateur_id,
      utilisateur_nom,
      role,
      String(action || '').toUpperCase(),
      String(entite || '').toLowerCase(),
      entite_id,
      entite_nom,
      details ? JSON.stringify(details) : null,
      ip_address,
      statut
    );
  } catch (err) {
    console.warn('[auditService] Log ignoré :', err.message);
  }
}

function logFromReq(req, action, entite, entiteId = null, entiteNom = null, details = null, statut = 'succes') {
  const user = req.user || {};
  const fullName = [user.nom, user.prenom].filter(Boolean).join(' ') || 'Système';
  logAction({
    magasin_id:      user.magasin_id || 0,
    utilisateur_id:  user.sub || 0,
    utilisateur_nom: fullName,
    role:            user.role || 'inconnu',
    action,
    entite,
    entite_id:       entiteId,
    entite_nom:      entiteNom,
    details,
    ip_address:      req.ip || null,
    statut,
  });
}

module.exports = { logAction, logFromReq };
