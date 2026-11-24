'use strict';
// ============================================================
//  services/authService.js – JWT + bcrypt
// ============================================================
const jwt    = require('jsonwebtoken');
const bcrypt = require('bcrypt');
const crypto = require('crypto');
const env    = require('../config/env');
const { getDB } = require('../config/database');

const SALT_ROUNDS = 12;

/** Hash d'un mot de passe */
async function hashPassword(password) {
  return bcrypt.hash(password, SALT_ROUNDS);
}

/** Vérification d'un mot de passe */
async function verifyPassword(plain, hash) {
  return bcrypt.compare(plain, hash);
}

/** Génère un access token JWT (8h) */
function generateAccessToken(user) {
  return jwt.sign(
    {
      sub:        user.id,
      magasin_id: user.magasin_id,
      email:      user.email,
      role:       user.role,
      nom:        user.nom,
      prenom:     user.prenom,
    },
    env.JWT_SECRET,
    { expiresIn: env.JWT_EXPIRES_IN }
  );
}

/** Génère un refresh token (opaque) et le persiste en base */
async function generateRefreshToken(userId) {
  const token = crypto.randomBytes(64).toString('hex');
  const hash  = crypto.createHash('sha256').update(token).digest('hex');
  const expiresAt = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString();

  const db = getDB();
  // Supprimer les anciens tokens de l'utilisateur
  db.prepare('DELETE FROM refresh_tokens WHERE utilisateur_id = ?').run(userId);
  db.prepare(
    'INSERT INTO refresh_tokens (utilisateur_id, token_hash, expires_at) VALUES (?, ?, ?)'
  ).run(userId, hash, expiresAt);

  return token;
}

/** Valide un refresh token et retourne l'utilisateur associé */
function validateRefreshToken(token) {
  const hash = crypto.createHash('sha256').update(token).digest('hex');
  const db   = getDB();
  const row  = db.prepare(`
    SELECT rt.utilisateur_id, rt.expires_at,
           u.id, u.magasin_id, u.email, u.role, u.nom, u.prenom, u.actif
    FROM refresh_tokens rt
    JOIN utilisateurs u ON u.id = rt.utilisateur_id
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

/** Révoque tous les refresh tokens d'un utilisateur */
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
