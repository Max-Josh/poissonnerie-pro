'use strict';
// ============================================================
//  middleware/roleCheck.js – Vérification des rôles
// ============================================================

const ROLE_HIERARCHY = {
  super_admin: 4,
  admin:       3,
  gerant:      2,
  vendeur:     1,
};

/**
 * requireRole(['admin', 'super_admin']) → autorise uniquement ces rôles
 */
function requireRole(roles) {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ success: false, message: 'Non authentifié' });
    }
    if (!roles.includes(req.user.role)) {
      return res.status(403).json({
        success: false,
        message: `Accès refusé – rôle requis : ${roles.join(' ou ')}`,
      });
    }
    return next();
  };
}

/**
 * requireMinRole('gerant') → autorise gerant, admin, super_admin
 */
function requireMinRole(minRole) {
  return (req, res, next) => {
    if (!req.user) {
      return res.status(401).json({ success: false, message: 'Non authentifié' });
    }
    const userLevel = ROLE_HIERARCHY[req.user.role] || 0;
    const minLevel  = ROLE_HIERARCHY[minRole] || 99;
    if (userLevel < minLevel) {
      return res.status(403).json({
        success: false,
        message: `Accès refusé – rôle minimum requis : ${minRole}`,
      });
    }
    return next();
  };
}

module.exports = { requireRole, requireMinRole, ROLE_HIERARCHY };
