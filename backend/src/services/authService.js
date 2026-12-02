'use strict';
// ============================================================
//  src/services/authService.js – JWT + bcryptjs
// ============================================================
const jwt    = require('jsonwebtoken');
const bcrypt = require('bcryptjs');
const crypto = require('crypto');
const env    = require('../config/env');
const { getDB } = require('../config/database');

const SALT_ROUNDS = 10;

async function hashPassword(password) {
  return bcrypt.hash(password, SALT_ROUNDS);
}

async function verifyPassword(plain, hash) {
  if (!plain || !hash) return false;
  // Compatibilité avec anciens hash PHP $2y$
  const normalized = hash.startsWith('$2y$') ? '$2a$' + hash.slice(4) : hash;
  return bcrypt.compare(plain, normalized);
}

function generateAccessToken(user) {
  return jwt.sign(
    {
      sub:          user.id,
      magasin_id:   user.magasin_id,
      magasin_nom:  user.magasin_nom || '',
      code_magasin: user.code_magasin || '',
      email:        user.email,
      role:         user.role,
      nom:          user.nom,
      prenom:       user.prenom || '',
    },
    env.JWT_SECRET,
    { expiresIn: env.JWT_EXPIRES_IN }
  );
}

async function generateRefreshToken(userId) {
  const token = crypto.randomBytes(48).toString('hex');
  const hash  = crypto.createHash('sha256').update(token).digest('hex');
  const expiresAt = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString();

  const db = getDB();
  db.prepare('DELETE FROM refresh_tokens WHERE utilisateur_id = ?').run(userId);
  db.prepare(
    'INSERT INTO refresh_tokens (utilisateur_id, token_hash, expires_at) VALUES (?, ?, ?)'
  ).run(userId, hash, expiresAt);

  return token;
}

function validateRefreshToken(token) {
  const hash = crypto.createHash('sha256').update(token).digest('hex');
  const db   = getDB();
  const row  = db.prepare(`
    SELECT rt.utilisateur_id, rt.expires_at,
           u.id, u.magasin_id, u.email, u.role, u.nom, u.prenom, u.actif,
           m.nom AS magasin_nom, m.code_magasin
    FROM refresh_tokens rt
    JOIN utilisateurs u ON u.id = rt.utilisateur_id
    JOIN magasins m ON m.id = u.magasin_id
    WHERE rt.token_hash = ?
  `).get(hash);

  if (!row) return null;
  if (new Date(row.expires_at) < new Date()) {
    db.prepare('DELETE FROM refresh_tokens WHERE token_hash = ?').run(hash);
    return null;
  }
  if (!row.actif) return null;
  return row;
}

function revokeRefreshTokens(userId) {
  getDB().prepare('DELETE FROM refresh_tokens WHERE utilisateur_id = ?').run(userId);
}

module.exports = {
  hashPassword,
  verifyPassword,
  generateAccessToken,
  generateRefreshToken,
  validateRefreshToken,
  revokeRefreshTokens,
};
