'use strict';
// ============================================================
//  src/config/env.js – Chargement et validation des variables d'env
// ============================================================
require('dotenv').config({ path: require('path').join(__dirname, '../../.env') });

const env = {
  PORT:                    parseInt(process.env.PORT || '3000', 10),
  NODE_ENV:                process.env.NODE_ENV || 'development',
  APP_URL:                 process.env.APP_URL || 'http://localhost:3000',

  JWT_SECRET:              process.env.JWT_SECRET || 'dev_secret_change_in_prod',
  JWT_REFRESH_SECRET:      process.env.JWT_REFRESH_SECRET || 'dev_refresh_secret_change_in_prod',
  JWT_EXPIRES_IN:          process.env.JWT_EXPIRES_IN || '8h',
  JWT_REFRESH_EXPIRES_IN:  process.env.JWT_REFRESH_EXPIRES_IN || '7d',

  DB_PATH:                 process.env.DB_PATH || './data/poissonnerie.db',

  SMTP_HOST:               process.env.SMTP_HOST || 'smtp.gmail.com',
  SMTP_PORT:               parseInt(process.env.SMTP_PORT || '587', 10),
  SMTP_SECURE:             process.env.SMTP_SECURE === 'true',
  SMTP_USER:               process.env.SMTP_USER || '',
  SMTP_PASS:               process.env.SMTP_PASS || '',
  EMAIL_FROM:              process.env.EMAIL_FROM || 'Poissonnerie Pro <noreply@poissonnerie.ci>',

  CORS_ORIGINS:            (process.env.CORS_ORIGINS || 'http://localhost').split(',').map(s => s.trim()),

  RATE_LIMIT_WINDOW_MS:    parseInt(process.env.RATE_LIMIT_WINDOW_MS || '900000', 10),
  RATE_LIMIT_MAX:          parseInt(process.env.RATE_LIMIT_MAX || '100', 10),
  AUTH_RATE_LIMIT_MAX:     parseInt(process.env.AUTH_RATE_LIMIT_MAX || '10', 10),

  LOG_LEVEL:               process.env.LOG_LEVEL || 'combined',
};

module.exports = env;
