-- ============================================================
--  migrations/001_init.sql
--  Schéma SQLite – Poissonnerie Pro
--  Converti depuis MySQL (InnoDB → SQLite)
-- ============================================================

PRAGMA foreign_keys = OFF;

-- ── magasins ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS magasins (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  code_magasin  TEXT    NOT NULL UNIQUE,
  nom           TEXT    NOT NULL,
  adresse       TEXT,
  ville         TEXT,
  telephone     TEXT,
  email         TEXT,
  logo_url      TEXT,
  actif         INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- ── utilisateurs ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS utilisateurs (
  id                   INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id           INTEGER NOT NULL,
  nom                  TEXT    NOT NULL,
  prenom               TEXT,
  email                TEXT    NOT NULL UNIQUE,
  telephone            TEXT,
  poste                TEXT,
  mot_de_passe         TEXT    NOT NULL,
  role                 TEXT    NOT NULL DEFAULT 'vendeur'
                         CHECK (role IN ('super_admin','admin','gerant','vendeur')),
  actif                INTEGER NOT NULL DEFAULT 1,
  must_change_password INTEGER NOT NULL DEFAULT 0,
  dernier_login        TEXT,
  created_at           TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (magasin_id) REFERENCES magasins(id) ON DELETE CASCADE
);

-- ── categories_produits ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories_produits (
  id      INTEGER PRIMARY KEY AUTOINCREMENT,
  nom     TEXT NOT NULL,
  couleur TEXT NOT NULL DEFAULT '#0ea5e9'
);

-- ── produits ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS produits (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id    INTEGER NOT NULL,
  categorie_id  INTEGER,
  code_produit  TEXT,
  nom           TEXT    NOT NULL,
  description   TEXT,
  prix_achat    REAL    NOT NULL DEFAULT 0,
  prix_vente    REAL    NOT NULL,
  stock_actuel  REAL    NOT NULL DEFAULT 0,
  stock_minimum REAL    NOT NULL DEFAULT 0,
  unite         TEXT    NOT NULL DEFAULT 'kg'
                  CHECK (unite IN ('kg','g','piece','lot','litre')),
  actif         INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at    TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (magasin_id)   REFERENCES magasins(id)           ON DELETE CASCADE,
  FOREIGN KEY (categorie_id) REFERENCES categories_produits(id) ON DELETE SET NULL
);

-- ── fournisseurs ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS fournisseurs (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id INTEGER NOT NULL,
  nom        TEXT    NOT NULL,
  contact    TEXT,
  telephone  TEXT,
  email      TEXT,
  ville      TEXT,
  adresse    TEXT,
  notes      TEXT,
  actif      INTEGER NOT NULL DEFAULT 1,
  created_at TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (magasin_id) REFERENCES magasins(id) ON DELETE CASCADE
);

-- ── ventes ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS ventes (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id      INTEGER NOT NULL,
  utilisateur_id  INTEGER NOT NULL,
  numero_facture  TEXT    NOT NULL UNIQUE,
  client_nom      TEXT,
  client_telephone TEXT,
  total_ht        REAL    NOT NULL DEFAULT 0,
  tva             REAL    NOT NULL DEFAULT 0,
  total_ttc       REAL    NOT NULL DEFAULT 0,
  remise          REAL    NOT NULL DEFAULT 0,
  mode_paiement   TEXT    NOT NULL DEFAULT 'especes'
                    CHECK (mode_paiement IN ('especes','carte','mobile_money','virement','credit')),
  statut          TEXT    NOT NULL DEFAULT 'valide'
                    CHECK (statut IN ('valide','annule','en_attente')),
  notes           TEXT,
  date_vente      TEXT    NOT NULL DEFAULT (datetime('now')),
  created_at      TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at      TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (magasin_id)     REFERENCES magasins(id),
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
);

-- ── vente_details ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS vente_details (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  vente_id    INTEGER NOT NULL,
  produit_id  INTEGER NOT NULL,
  quantite    REAL    NOT NULL,
  prix_unit   REAL    NOT NULL,
  remise_pct  REAL    NOT NULL DEFAULT 0,
  sous_total  REAL    NOT NULL,
  FOREIGN KEY (vente_id)   REFERENCES ventes(id)   ON DELETE CASCADE,
  FOREIGN KEY (produit_id) REFERENCES produits(id)
);

-- ── approvisionnements ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS approvisionnements (
  id                    INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id            INTEGER NOT NULL,
  fournisseur_id        INTEGER,
  utilisateur_id        INTEGER NOT NULL,
  numero_bon            TEXT    NOT NULL UNIQUE,
  numero_bon_fournisseur TEXT,
  date_appro            TEXT    NOT NULL DEFAULT (datetime('now')),
  total                 REAL    NOT NULL DEFAULT 0,
  statut                TEXT    NOT NULL DEFAULT 'recu'
                          CHECK (statut IN ('en_attente','recu','partiel','annule')),
  notes                 TEXT,
  created_at            TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (magasin_id)     REFERENCES magasins(id),
  FOREIGN KEY (fournisseur_id) REFERENCES fournisseurs(id) ON DELETE SET NULL,
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
);

-- ── appro_details ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS appro_details (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  appro_id        INTEGER NOT NULL,
  produit_id      INTEGER NOT NULL,
  quantite        REAL    NOT NULL,
  prix_achat_unit REAL    NOT NULL,
  sous_total      REAL    NOT NULL,
  FOREIGN KEY (appro_id)   REFERENCES approvisionnements(id) ON DELETE CASCADE,
  FOREIGN KEY (produit_id) REFERENCES produits(id)
);

-- ── mouvements_stock ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS mouvements_stock (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  produit_id      INTEGER NOT NULL,
  magasin_id      INTEGER NOT NULL,
  type_mouvement  TEXT    NOT NULL
                    CHECK (type_mouvement IN ('entree','sortie','correction','retour')),
  quantite        REAL    NOT NULL,
  stock_avant     REAL,
  stock_apres     REAL,
  reference_id    INTEGER,
  reference_type  TEXT,
  utilisateur_id  INTEGER,
  date_mouvement  TEXT    NOT NULL DEFAULT (datetime('now')),
  notes           TEXT,
  FOREIGN KEY (produit_id)    REFERENCES produits(id),
  FOREIGN KEY (magasin_id)    REFERENCES magasins(id),
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
);

-- ── refresh_tokens ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS refresh_tokens (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  utilisateur_id INTEGER NOT NULL,
  token_hash     TEXT    NOT NULL UNIQUE,
  expires_at     TEXT    NOT NULL,
  created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
);

-- ── logs_actions ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS logs_actions (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  magasin_id      INTEGER NOT NULL DEFAULT 0,
  utilisateur_id  INTEGER NOT NULL DEFAULT 0,
  utilisateur_nom TEXT,
  role            TEXT,
  action          TEXT    NOT NULL,
  entite          TEXT    NOT NULL,
  entite_id       INTEGER,
  entite_nom      TEXT,
  details         TEXT,
  ip_address      TEXT,
  statut          TEXT    NOT NULL DEFAULT 'succes',
  created_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- ── connexions ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS connexions (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  utilisateur_id  INTEGER NOT NULL,
  magasin_id      INTEGER NOT NULL,
  ip_address      TEXT,
  user_agent      TEXT,
  statut          TEXT    NOT NULL DEFAULT 'succes',
  created_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- ── Index ─────────────────────────────────────────────────────
CREATE INDEX IF NOT EXISTS idx_util_magasin        ON utilisateurs(magasin_id);
CREATE INDEX IF NOT EXISTS idx_prod_magasin_actif  ON produits(magasin_id, actif);
CREATE INDEX IF NOT EXISTS idx_ventes_magasin_date ON ventes(magasin_id, date_vente);
CREATE INDEX IF NOT EXISTS idx_ventes_statut       ON ventes(statut);
CREATE INDEX IF NOT EXISTS idx_mvt_produit         ON mouvements_stock(produit_id);
CREATE INDEX IF NOT EXISTS idx_mvt_magasin_date    ON mouvements_stock(magasin_id, date_mouvement);
CREATE INDEX IF NOT EXISTS idx_appro_magasin       ON approvisionnements(magasin_id, date_appro);
CREATE INDEX IF NOT EXISTS idx_refresh_token       ON refresh_tokens(token_hash);
CREATE INDEX IF NOT EXISTS idx_logs_magasin_date   ON logs_actions(magasin_id, created_at);

PRAGMA foreign_keys = ON;
