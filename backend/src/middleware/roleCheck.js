'use strict';
// ============================================================
//  middleware/roleCheck.js – Contrôle RBAC + Audit des refus
// ============================================================
const { logFromReq } = require('../services/auditService');

const ROLE_HIERARCHY = {
  super_admin: 4,
  admin:       3,
  gerant:      2,
  vendeur:     1,
};

function requireRole(roles) {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ success: false, message: 'Non authentifié' });
    }
    if (!roles.includes(req.user.role)) {
      logFromReq(req, 'ACCES_REFUSE', 'systeme', null, req.originalUrl, { roles_requis: roles }, 'bloque');
      return res.status(403).json({
        success: false,
        message: `Accès refusé – rôle requis : ${roles.join(' ou ')}`,
      });
    }
    return next();
  };
}

function requireMinRole(minRole) {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ success: false, message: 'Non authentifié' });
    }
    const userLevel = ROLE_HIERARCHY[req.user.role] || 0;
    const minLevel  = ROLE_HIERARCHY[minRole] || 99;
    if (userLevel < minLevel) {
      logFromReq(req, 'ACCES_REFUSE', 'systeme', null, req.originalUrl, { role_min: minRole }, 'bloque');
      return res.status(403).json({
        success: false,
        message: `Accès refusé – rôle minimum requis : ${minRole}`,
      });
    }
    return next();
  };
}

module.exports = { requireRole, requireMinRole, ROLE_HIERARCHY };
