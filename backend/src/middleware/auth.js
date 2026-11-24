'use strict';
// ============================================================
//  middleware/auth.js – Vérification JWT
// ============================================================
const jwt = require('jsonwebtoken');
const env  = require('../config/env');
const { getDB } = require('../config/database');

/**
 * Middleware d'authentification JWT.
 * Extrait le token du header Authorization: Bearer <token>
 * et attache req.user avec les données du payload.
 */
function requireAuth(req, res, next) {
  const authHeader = req.headers['authorization'];
  if (!authHeader || !authHeader.startsWith('Bearer ')) {
    return res.status(401).json({ success: false, message: 'Token d\'accès manquant' });
  }

  const token = authHeader.slice(7);
  try {
    const payload = jwt.verify(token, env.JWT_SECRET);
    req.user = payload;
    return next();
  } catch (err) {
    if (err.name === 'TokenExpiredError') {
      return res.status(401).json({ success: false, message: 'Token expiré', code: 'TOKEN_EXPIRED' });
    }
    return res.status(401).json({ success: false, message: 'Token invalide' });
  }
}

/**
 * Middleware optionnel – attache req.user si token valide, sinon continue.
 */
function optionalAuth(req, res, next) {
  const authHeader = req.headers['authorization'];
  if (authHeader && authHeader.startsWith('Bearer ')) {
    try {
      req.user = jwt.verify(authHeader.slice(7), env.JWT_SECRET);
    } catch (_) { /* ignoré */ }
  }
  return next();
}

module.exports = { requireAuth, optionalAuth };
