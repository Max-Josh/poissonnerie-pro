'use strict';
// ============================================================
//  src/app.js – Application Express (Local + Vercel Serverless)
// ============================================================
const express = require('express');
const helmet  = require('helmet');
const cors    = require('cors');
const env     = require('./config/env');
const { initDB, getDB } = require('./config/database');
const { apiLimiter }    = require('./middleware/rateLimiter');

const app = express();

// Requis derrière le proxy Vercel pour l'IP réelle (rate limiting, logs)
app.set('trust proxy', 1);

// Sécurité HTTP headers
app.use(helmet({
  contentSecurityPolicy: {
    directives: {
      defaultSrc: ["'self'"],
      scriptSrc:  ["'self'", "'unsafe-inline'"],
      styleSrc:   ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
      fontSrc:    ["'self'", 'https://fonts.gstatic.com', 'data:'],
      imgSrc:     ["'self'", 'data:', 'blob:'],
      connectSrc: ["'self'"],
      objectSrc:  ["'none'"],
      baseUri:    ["'self'"],
      frameAncestors: ["'none'"],
    },
  },
  crossOriginEmbedderPolicy: false,
}));

// CORS restreint
app.use(cors({
  origin(origin, callback) {
    if (!origin) return callback(null, true); // même origine / curl / server-to-server
    if (!env.IS_PROD && /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(origin)) {
      return callback(null, true);
    }
    if (env.CORS_ORIGINS.includes(origin)) {
      return callback(null, true);
    }
    if (/^https:\/\/[a-z0-9-]+\.vercel\.app$/i.test(origin)) {
      return callback(null, true);
    }
    return callback(new Error('Origine non autorisée par CORS'));
  },
  credentials: true,
}));

app.use(express.json({ limit: '1mb' }));
app.use(express.urlencoded({ extended: false, limit: '1mb' }));

// S'assurer que SQLite (sql.js) est initialisé & seedé avant toute route API
app.use('/api', async (req, res, next) => {
  try {
    await initDB();
    return next();
  } catch (err) {
    console.error('[DB Init Error]', err);
    return res.status(500).json({ success: false, message: 'Erreur d\'initialisation de la base de données' });
  }
});

// Rate limiter global sur /api
app.use('/api', apiLimiter);

// Health check
app.get('/api/health', (req, res) => {
  try {
    const db       = getDB();
    const magasins = db.prepare('SELECT COUNT(*) AS nb FROM magasins WHERE actif = 1').get().nb;
    const produits = db.prepare('SELECT COUNT(*) AS nb FROM produits WHERE actif = 1').get().nb;
    return res.json({
      success: true,
      message: 'Poissonnerie Pro API opérationnelle',
      data: {
        status: 'ok',
        version: '3.1.0',
        environment: env.NODE_ENV,
        vercel: env.IS_VERCEL,
        magasins,
        produits,
      },
    });
  } catch (err) {
    return res.status(500).json({ success: false, message: 'Health check failed' });
  }
});

// Routes API
app.use('/api/auth',               require('./routes/auth'));
app.use('/api/dashboard',          require('./routes/dashboard'));
app.use('/api/produits',           require('./routes/produits'));
app.use('/api/ventes',             require('./routes/ventes'));
app.use('/api/approvisionnements', require('./routes/approvisionnements'));
app.use('/api/stock',              require('./routes/stock'));
app.use('/api/fournisseurs',       require('./routes/fournisseurs'));
app.use('/api/utilisateurs',       require('./routes/utilisateurs'));
app.use('/api/magasins',           require('./routes/magasins'));
app.use('/api/rapports',           require('./routes/rapports'));
app.use('/api/exports',            require('./routes/exports'));
app.use('/api/audit',              require('./routes/audit'));

// 404 API
app.use('/api/*', (req, res) => {
  return res.status(404).json({ success: false, message: 'Endpoint API introuvable' });
});

// Gestionnaire d'erreurs global
app.use((err, req, res, _next) => {
  console.error('[Express Error]', err.message);
  if (err.message && err.message.includes('CORS')) {
    return res.status(403).json({ success: false, message: err.message });
  }
  return res.status(500).json({
    success: false,
    message: env.IS_PROD ? 'Erreur interne du serveur' : err.message,
  });
});

module.exports = app;
