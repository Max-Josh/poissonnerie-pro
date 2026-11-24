-- ============================================================
--  POISSONNERIE PRO — Base de données complète v3
--  Généré depuis le dashboard views/dashboard.php
--  Encodage : utf8mb4 | Moteur : InnoDB
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET NAMES utf8mb4;

DROP DATABASE IF EXISTS poissonnerie_db;
CREATE DATABASE poissonnerie_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE poissonnerie_db;

-- ============================================================
--  1. MAGASINS
-- ============================================================
CREATE TABLE magasins (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  nom             VARCHAR(150) NOT NULL,
  code_magasin    VARCHAR(20)  NOT NULL,
  adresse         TEXT             NULL,
  telephone       VARCHAR(20)      NULL,
  email           VARCHAR(150)     NULL,
  ville           VARCHAR(100)     NULL,
  responsable     VARCHAR(150)     NULL,
  actif           TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_code_magasin (code_magasin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  2. UTILISATEURS
-- ============================================================
CREATE TABLE utilisateurs (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  magasin_id      INT(11)      NOT NULL,
  nom             VARCHAR(100) NOT NULL,
  prenom          VARCHAR(100)     NULL,
  email           VARCHAR(150) NOT NULL,
  mot_de_passe    VARCHAR(255) NOT NULL,
  role            ENUM('super_admin','admin','gerant','vendeur') NOT NULL DEFAULT 'vendeur',
  telephone       VARCHAR(20)      NULL,
  poste           VARCHAR(100)     NULL,
  actif           TINYINT(1)   NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  dernier_login   DATETIME         NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email_magasin (email, magasin_id),
  KEY idx_magasin_id  (magasin_id),
  KEY idx_role        (role),
  KEY idx_actif       (actif),
  CONSTRAINT fk_util_magasin FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  3. CONNEXIONS  (journal de connexions)
-- ============================================================
CREATE TABLE connexions (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  utilisateur_id  INT(11)      NOT NULL,
  magasin_id      INT(11)      NOT NULL,
  ip_address      VARCHAR(45)      NULL,
  user_agent      TEXT             NULL,
  statut          ENUM('succes','echec') NOT NULL DEFAULT 'succes',
  date_connexion  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_utilisateur    (utilisateur_id),
  KEY idx_magasin        (magasin_id),
  KEY idx_date_connexion (date_connexion),
  KEY idx_statut         (statut),
  CONSTRAINT fk_conn_util    FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_conn_magasin FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  4. CATEGORIES_PRODUITS
-- ============================================================
CREATE TABLE categories_produits (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  nom             VARCHAR(100) NOT NULL,
  couleur         VARCHAR(7)   NOT NULL DEFAULT '#0ea5e9',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  5. PRODUITS
-- ============================================================
CREATE TABLE produits (
  id              INT(11)          NOT NULL AUTO_INCREMENT,
  magasin_id      INT(11)          NOT NULL,
  categorie_id    INT(11)              NULL,
  nom             VARCHAR(200)     NOT NULL,
  code_produit    VARCHAR(50)          NULL,
  description     TEXT                 NULL,
  unite           ENUM('kg','g','piece','lot','litre') NOT NULL DEFAULT 'kg',
  prix_achat      DECIMAL(10,2)    NOT NULL DEFAULT 0.00,
  prix_vente      DECIMAL(10,2)    NOT NULL,
  stock_actuel    DECIMAL(10,3)    NOT NULL DEFAULT 0.000,
  stock_minimum   DECIMAL(10,3)    NOT NULL DEFAULT 0.000,
  actif           TINYINT(1)       NOT NULL DEFAULT 1,
  created_at      DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME             NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_code_produit_magasin (code_produit, magasin_id),
  KEY idx_magasin_id   (magasin_id),
  KEY idx_categorie_id (categorie_id),
  KEY idx_stock        (stock_actuel),
  KEY idx_actif        (actif),
  CONSTRAINT fk_prod_magasin  FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_prod_categorie FOREIGN KEY (categorie_id)
    REFERENCES categories_produits (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  6. FOURNISSEURS
-- ============================================================
CREATE TABLE fournisseurs (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  magasin_id      INT(11)      NOT NULL,
  nom             VARCHAR(150) NOT NULL,
  contact         VARCHAR(100)     NULL,
  telephone       VARCHAR(20)      NULL,
  email           VARCHAR(150)     NULL,
  ville           VARCHAR(100)     NULL,
  adresse         TEXT             NULL,
  notes           TEXT             NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_magasin_id (magasin_id),
  CONSTRAINT fk_fourn_magasin FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  7. APPROVISIONNEMENTS
-- ============================================================
CREATE TABLE approvisionnements (
  id                      INT(11)      NOT NULL AUTO_INCREMENT,
  magasin_id              INT(11)      NOT NULL,
  fournisseur_id          INT(11)          NULL,
  utilisateur_id          INT(11)      NOT NULL,
  numero_bon              VARCHAR(30)  NOT NULL,
  numero_bon_fournisseur  VARCHAR(50)      NULL,
  date_appro              DATE         NOT NULL,
  total                   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  statut                  ENUM('en_cours','recu','annule') NOT NULL DEFAULT 'recu',
  notes                   TEXT             NULL,
  created_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at              DATETIME         NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_numero_bon (numero_bon),
  KEY idx_magasin_id    (magasin_id),
  KEY idx_fournisseur   (fournisseur_id),
  KEY idx_utilisateur   (utilisateur_id),
  KEY idx_date_appro    (date_appro),
  KEY idx_statut        (statut),
  CONSTRAINT fk_appro_magasin    FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_appro_fournisseur FOREIGN KEY (fournisseur_id)
    REFERENCES fournisseurs (id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_appro_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  8. APPRO_DETAILS  (lignes de bon)
-- ============================================================
CREATE TABLE appro_details (
  id              INT(11)       NOT NULL AUTO_INCREMENT,
  appro_id        INT(11)       NOT NULL,
  produit_id      INT(11)       NOT NULL,
  quantite        DECIMAL(10,3) NOT NULL,
  prix_achat_unit DECIMAL(10,2) NOT NULL,
  sous_total      DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_appro_id   (appro_id),
  KEY idx_produit_id (produit_id),
  CONSTRAINT fk_ad_appro   FOREIGN KEY (appro_id)
    REFERENCES approvisionnements (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_ad_produit FOREIGN KEY (produit_id)
    REFERENCES produits (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  9. VENTES
-- ============================================================
CREATE TABLE ventes (
  id              INT(11)       NOT NULL AUTO_INCREMENT,
  magasin_id      INT(11)       NOT NULL,
  utilisateur_id  INT(11)       NOT NULL,
  numero_facture  VARCHAR(30)   NOT NULL,
  client_nom      VARCHAR(150)      NULL,
  date_vente      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sous_total      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  remise          DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  total_ttc       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  montant_recu    DECIMAL(12,2)     NULL,
  mode_paiement   ENUM('especes','mobile_money','carte','cheque') NOT NULL DEFAULT 'especes',
  statut          ENUM('valide','annule') NOT NULL DEFAULT 'valide',
  created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME          NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_numero_facture (numero_facture),
  KEY idx_magasin_id   (magasin_id),
  KEY idx_utilisateur  (utilisateur_id),
  KEY idx_date_vente   (date_vente),
  KEY idx_statut       (statut),
  KEY idx_mode_paiement (mode_paiement),
  CONSTRAINT fk_vente_magasin    FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_vente_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  10. VENTE_DETAILS  (lignes de facture)
-- ============================================================
CREATE TABLE vente_details (
  id              INT(11)       NOT NULL AUTO_INCREMENT,
  vente_id        INT(11)       NOT NULL,
  produit_id      INT(11)       NOT NULL,
  quantite        DECIMAL(10,3) NOT NULL,
  prix_unitaire   DECIMAL(10,2) NOT NULL,
  sous_total      DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_vente_id   (vente_id),
  KEY idx_produit_id (produit_id),
  CONSTRAINT fk_vd_vente   FOREIGN KEY (vente_id)
    REFERENCES ventes (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_vd_produit FOREIGN KEY (produit_id)
    REFERENCES produits (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  11. MOUVEMENTS_STOCK
-- ============================================================
CREATE TABLE mouvements_stock (
  id              INT(11)       NOT NULL AUTO_INCREMENT,
  magasin_id      INT(11)       NOT NULL,
  produit_id      INT(11)       NOT NULL,
  utilisateur_id  INT(11)           NULL,
  type_mouvement  ENUM('entree','sortie','correction','retour') NOT NULL,
  quantite        DECIMAL(10,3) NOT NULL,
  stock_avant     DECIMAL(10,3)     NULL,
  stock_apres     DECIMAL(10,3)     NULL,
  reference_type  VARCHAR(50)       NULL  COMMENT 'vente | approvisionnement | correction',
  reference_id    INT(11)           NULL,
  motif           VARCHAR(255)      NULL,
  date_mouvement  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_magasin_id     (magasin_id),
  KEY idx_produit_id     (produit_id),
  KEY idx_utilisateur    (utilisateur_id),
  KEY idx_type_mouvement (type_mouvement),
  KEY idx_date_mouvement (date_mouvement),
  KEY idx_reference      (reference_type, reference_id),
  CONSTRAINT fk_ms_magasin    FOREIGN KEY (magasin_id)
    REFERENCES magasins (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ms_produit    FOREIGN KEY (produit_id)
    REFERENCES produits (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ms_utilisateur FOREIGN KEY (utilisateur_id)
    REFERENCES utilisateurs (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  DONNÉES DE DÉMARRAGE
-- ============================================================

-- Journal d'audit (utilisé par config/auth.php::logAction())
CREATE TABLE logs_actions (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  magasin_id      INT          NOT NULL,
  utilisateur_id  INT          NOT NULL,
  utilisateur_nom VARCHAR(150) NOT NULL,
  role            VARCHAR(30)  NOT NULL,
  action          VARCHAR(50)  NOT NULL,
  entite          VARCHAR(50)  NOT NULL,
  entite_id       INT              NULL,
  entite_nom      VARCHAR(150)     NULL,
  details         JSON             NULL,
  ip_address      VARCHAR(45)      NULL,
  statut          VARCHAR(20)  NOT NULL DEFAULT 'succes',
  created_at      DATETIME     NOT NULL,
  INDEX idx_logs_magasin (magasin_id),
  INDEX idx_logs_utilisateur (utilisateur_id),
  INDEX idx_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Magasins de démo (les ids 3 et 5 sont utilisés par sql/seed_utilisateurs.sql)
INSERT INTO magasins (id, nom, code_magasin, ville, responsable, actif) VALUES
  (1, 'Poissonnerie du Port',   'MAG001', 'Abidjan',   'Admin Port',   1),
  (2, 'Poissonnerie du Marché', 'MAG002', 'Abidjan',   'Admin Marché', 1),
  (3, 'Magasin de San Pedro',   'MAG003', 'San Pedro', 'Admin San Pedro', 1),
  (5, 'Magasin du Grand Marché','MAG005', 'Abidjan',   'Admin Grand Marché', 1);

-- Catégories produits
INSERT INTO categories_produits (nom, couleur) VALUES
  ('Poissons frais',   '#0ea5e9'),
  ('Poissons fumés',   '#f97316'),
  ('Crustacés',        '#22c55e'),
  ('Céphalopodes',     '#8b5cf6'),
  ('Conserves',        '#f59e0b');

-- Les comptes utilisateurs de démo sont créés par sql/seed_utilisateurs.sql
-- (mot de passe unique documenté : Poisson@2026) — ne pas les insérer ici
-- pour éviter un conflit d'email silencieusement ignoré par ce script.

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  FIN  —  poissonnerie_db
-- ============================================================
