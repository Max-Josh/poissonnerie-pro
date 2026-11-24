'use strict';
// ============================================================
//  src/config/database.js – SQLite via better-sqlite3
// ============================================================
const Database = require('better-sqlite3');
const path     = require('path');
const fs       = require('fs');
const env      = require('./env');

const DB_PATH = path.resolve(env.DB_PATH);

// S'assurer que le dossier existe
fs.mkdirSync(path.dirname(DB_PATH), { recursive: true });

/** Singleton de connexion SQLite */
let _db = null;

function getDB() {
  if (!_db) {
    _db = new Database(DB_PATH, { verbose: env.NODE_ENV === 'development' ? null : null });
    _db.pragma('journal_mode = WAL');
    _db.pragma('foreign_keys = ON');
    _db.pragma('busy_timeout = 5000');
  }
  return _db;
}

/** Initialise le schéma et les migrations */
function initDB() {
  const db = getDB();
  const schema = fs.readFileSync(path.join(__dirname, '../../migrations/001_init.sql'), 'utf8');
  db.exec(schema);
  console.log('[DB] Schéma initialisé avec succès');
  return db;
}

module.exports = { getDB, initDB };
