'use strict';
// ============================================================
//  src/config/env.js – Configuration sécurisée & validation
// ============================================================
const crypto = require('crypto');
const path   = require('path');
const os     = require('os');

require('dotenv').config({ path: path.join(__dirname, '../../.env') });

const isProd   = process.env.NODE_ENV === 'production' || Boolean(process.env.VERCEL);
const isVercel = Boolean(process.env.VERCEL);

// En production sans variable configurée, générer un secret fort en mémoire
// (en Vercel, configurer JWT_SECRET et JWT_REFRESH_SECRET dans les variables d'env)
function resolveSecret(envKey, devFallback) {
  const val = process.env[envKey];
  if (val && val.length >= 16) return val;
  if (isProd) {
    if (!val) {
      console.warn(`[SECURITY] ${envKey} non défini en production : utilisation d'un secret éphémère.`);
    }
    return crypto.randomBytes(48).toString('hex');
  }
  return devFallback;
}

const defaultDbPath = isVercel
  ? path.join(os.tmpdir(), 'poissonnerie.db')
  : path.join(__dirname, '../../data/poissonnerie.db');

const env = {
  PORT:                   parseInt(process.env.PORT || '3000', 10),
  NODE_ENV:               process.env.NODE_ENV || (isVercel ? 'production' : 'development'),
  IS_VERCEL:              isVercel,
  IS_PROD:                isProd,
  DEMO_MODE:              process.env.DEMO_MODE === 'true',
  APP_URL:                process.env.APP_URL || (process.env.VERCEL_URL ? `https://${process.env.VERCEL_URL}` : 'http://localhost:3000'),

  JWT_SECRET:             resolveSecret('JWT_SECRET', 'dev_only_local_jwt_secret_poissonnerie_2026'),
  JWT_REFRESH_SECRET:     resolveSecret('JWT_REFRESH_SECRET', 'dev_only_local_refresh_secret_poissonnerie_2026'),
  JWT_EXPIRES_IN:         process.env.JWT_EXPIRES_IN || '8h',
  JWT_REFRESH_EXPIRES_IN: process.env.JWT_REFRESH_EXPIRES_IN || '7d',

  DB_PATH:                process.env.DB_PATH || defaultDbPath,

  CORS_ORIGINS:           (process.env.CORS_ORIGINS || '')
    .split(',')
    .map((s) => s.trim())
    .filter(Boolean),

  RATE_LIMIT_WINDOW_MS:   parseInt(process.env.RATE_LIMIT_WINDOW_MS || '900000', 10),
  RATE_LIMIT_MAX:         parseInt(process.env.RATE_LIMIT_MAX || '300', 10),
  AUTH_RATE_LIMIT_MAX:    parseInt(process.env.AUTH_RATE_LIMIT_MAX || '25', 10),
};

module.exports = env;
