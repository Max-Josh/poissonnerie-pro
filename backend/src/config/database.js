'use strict';
// ============================================================
//  src/config/database.js – SQLite WebAssembly (sql.js)
//  Compatible local (./data/poissonnerie.db) & Vercel (/tmp)
// ============================================================
const initSqlJs = require('sql.js');
const fs        = require('fs');
const path      = require('path');
const env       = require('./env');

let _sqlDb       = null;
let _wrapper     = null;
let _initPromise = null;
let _txDepth     = 0;

function normalizeParams(args) {
  const flat = args.length === 1 && Array.isArray(args[0]) ? args[0] : args;
  return flat.map((v) => (v === undefined ? null : v));
}

function locateSqlJsWasm() {
  // Résolution compatible Node local et bundle Vercel
  const candidates = [
    path.join(path.dirname(require.resolve('sql.js')), 'sql-wasm.wasm'),
    path.join(process.cwd(), 'node_modules/sql.js/dist/sql-wasm.wasm'),
  ];
  for (const p of candidates) {
    if (fs.existsSync(p)) return p;
  }
  return undefined;
}

function persistDB() {
  if (!_sqlDb || env.DB_PATH === ':memory:') return;
  try {
    const dir = path.dirname(env.DB_PATH);
    if (!fs.existsSync(dir)) {
      fs.mkdirSync(dir, { recursive: true });
    }
    const data = _sqlDb.export();
    fs.writeFileSync(env.DB_PATH, Buffer.from(data));
  } catch (err) {
    console.warn('[DB] Impossible de persister la base sur disque :', err.message);
  }
}

function createWrapper(sqlDb) {
  return {
    pragma(stmt) {
      sqlDb.run(`PRAGMA ${stmt};`);
    },

    exec(sql) {
      sqlDb.exec(sql);
      if (_txDepth === 0) persistDB();
    },

    prepare(sql) {
      return {
        get(...args) {
          const stmt = sqlDb.prepare(sql);
          try {
            stmt.bind(normalizeParams(args));
            if (stmt.step()) {
              return stmt.getAsObject();
            }
            return undefined;
          } finally {
            stmt.free();
          }
        },

        all(...args) {
          const stmt = sqlDb.prepare(sql);
          const rows = [];
          try {
            stmt.bind(normalizeParams(args));
            while (stmt.step()) {
              rows.push(stmt.getAsObject());
            }
            return rows;
          } finally {
            stmt.free();
          }
        },

        run(...args) {
          const stmt = sqlDb.prepare(sql);
          try {
            stmt.bind(normalizeParams(args));
            stmt.step();
          } finally {
            stmt.free();
          }
          const changes = sqlDb.getRowsModified();
          const idRes   = sqlDb.exec('SELECT last_insert_rowid() AS id');
          const lastId  = idRes.length && idRes[0].values.length ? idRes[0].values[0][0] : 0;
          if (_txDepth === 0) persistDB();
          return { changes, lastInsertRowid: lastId };
        },
      };
    },

    transaction(fn) {
      return (...args) => {
        const depth = _txDepth;
        _txDepth++;
        const spName = `sp_${depth}`;
        if (depth === 0) {
          sqlDb.run('BEGIN TRANSACTION;');
        } else {
          sqlDb.run(`SAVEPOINT ${spName};`);
        }

        try {
          const result = fn(...args);
          if (depth === 0) {
            sqlDb.run('COMMIT;');
            persistDB();
          } else {
            sqlDb.run(`RELEASE SAVEPOINT ${spName};`);
          }
          return result;
        } catch (err) {
          try {
            if (depth === 0) {
              sqlDb.run('ROLLBACK;');
            } else {
              sqlDb.run(`ROLLBACK TO SAVEPOINT ${spName};`);
            }
          } catch (_) { /* ignoré */ }
          throw err;
        } finally {
          _txDepth--;
        }
      };
    },
  };
}

async function initDB(forceReset = false) {
  if (_wrapper && !forceReset) return _wrapper;
  if (_initPromise && !forceReset) return _initPromise;

  _initPromise = (async () => {
    const wasmPath = locateSqlJsWasm();
    const SQL = await initSqlJs(wasmPath ? { locateFile: () => wasmPath } : undefined);

    if (!forceReset && env.DB_PATH !== ':memory:' && fs.existsSync(env.DB_PATH)) {
      const fileBuf = fs.readFileSync(env.DB_PATH);
      _sqlDb = new SQL.Database(fileBuf);
    } else {
      _sqlDb = new SQL.Database();
    }

    _wrapper = createWrapper(_sqlDb);
    _wrapper.pragma('foreign_keys = ON');

    const schemaPath = path.join(__dirname, '../../migrations/001_init.sql');
    const schema     = fs.readFileSync(schemaPath, 'utf8');
    _sqlDb.exec(schema);

    // Vérifier si la base est vide → seed automatique de démonstration
    const countRow = _wrapper.prepare('SELECT COUNT(*) AS nb FROM magasins').get();
    if (!countRow || countRow.nb === 0) {
      const { seedDemoData } = require('../seeds/demo');
      seedDemoData(_wrapper);
      persistDB();
    }

    return _wrapper;
  })();

  return _initPromise;
}

function getDB() {
  if (!_wrapper) {
    throw new Error('Base de données non initialisée. Appelez await initDB() d\'abord.');
  }
  return _wrapper;
}

function resetDBForTests() {
  _sqlDb       = null;
  _wrapper     = null;
  _initPromise = null;
  _txDepth     = 0;
}

module.exports = { initDB, getDB, persistDB, resetDBForTests };
