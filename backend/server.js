'use strict';
// ============================================================
//  backend/server.js – Serveur HTTP local (API + Frontend dist)
// ============================================================
const path    = require('path');
const fs      = require('fs');
const express = require('express');
const env     = require('./src/config/env');
const { initDB } = require('./src/config/database');
const app     = require('./src/app');

const distDir = path.join(__dirname, '../frontend/dist');

if (fs.existsSync(distDir)) {
  app.use(express.static(distDir));
  app.get('/app', (req, res) => res.sendFile(path.join(distDir, 'app.html')));
  app.get('*', (req, res, next) => {
    if (req.path.startsWith('/api')) return next();
    const target = req.path === '/app.html' ? 'app.html' : 'index.html';
    return res.sendFile(path.join(distDir, target));
  });
}

async function start() {
  await initDB();
  const server = app.listen(env.PORT, () => {
    console.log(`[Poissonnerie Pro] Serveur démarré sur http://localhost:${env.PORT}`);
  });
  return server;
}

if (require.main === module) {
  start().catch((err) => {
    console.error('Échec démarrage serveur :', err);
    process.exit(1);
  });
}

module.exports = { app, start };
