'use strict';
// ============================================================
//  middleware/rateLimiter.js
// ============================================================
const rateLimit = require('express-rate-limit');
const env       = require('../config/env');

/** Limiter général pour toutes les routes API */
const apiLimiter = rateLimit({
  windowMs: env.RATE_LIMIT_WINDOW_MS,
  max:      env.RATE_LIMIT_MAX,
  standardHeaders: true,
  legacyHeaders:   false,
  message: { success: false, message: 'Trop de requêtes, réessayez plus tard.' },
});

/** Limiter strict pour les routes d'authentification */
const authLimiter = rateLimit({
  windowMs: 15 * 60 * 1000, // 15 min
  max:      env.AUTH_RATE_LIMIT_MAX,
  standardHeaders: true,
  legacyHeaders:   false,
  message: { success: false, message: 'Trop de tentatives de connexion, réessayez dans 15 minutes.' },
});

module.exports = { apiLimiter, authLimiter };
