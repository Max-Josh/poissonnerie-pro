-- ============================================================
--  POISSONNERIE PRO — Schéma complet de base de données
--  Tables nécessaires à api/ventes/index.php :
--
--    ventes           (INSERT, SELECT, UPDATE)
--    vente_details    (INSERT)
--    produits         (SELECT FOR UPDATE, UPDATE stock_actuel)
--    mouvements_stock (INSERT)
--    utilisateurs     (JOIN pour le GET)
--    magasins         (JOIN via utilisateurs)
--    categories_produits (JOIN via produits)
--
--  Compatible MySQL 5.7+ / MariaDB 10.3+ / WAMP / MAMP
-- ============================================================

CREATE DATABASE IF NOT EXISTS poissonnerie_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE poissonnerie_db;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
--  TABLE : magasins
--  Entité principale — chaque magasin est isolé
-- ============================================================
CREATE TABLE IF NOT EXISTS magasins (
  id             INT          NOT NULL AUTO_INCREMENT,
  code_magasin   VARCHAR(20)  NOT NULL,           -- clé de connexion : MAG001
  nom            VARCHAR(100) NOT NULL,
  adresse        VARCHAR(200)     NULL,
  ville          VARCHAR(100)     NULL,
  telephone      VARCHAR(20)      NULL,
  email          VARCHAR(100)     NULL,
  logo_url       VARCHAR(255)     NULL,
  actif          TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_code_magasin (code_magasin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : utilisateurs
--  Référencée par $_SESSION['user_id'] dans api/ventes/index.php
-- ============================================================
CREATE TABLE IF NOT EXISTS utilisateurs (
  id            INT          NOT NULL AUTO_INCREMENT,
  magasin_id    INT          NOT NULL,
  nom           VARCHAR(100) NOT NULL,
  prenom        VARCHAR(100)     NULL,
  email         VARCHAR(150) NOT NULL,
  mot_de_passe  VARCHAR(255) NOT NULL,             -- hash bcrypt
  role          ENUM('super_admin','admin','gerant','vendeur')
                             NOT NULL DEFAULT 'vendeur',
  actif         TINYINT(1)   NOT NULL DEFAULT 1,
  dernier_login TIMESTAMP        NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email),
  KEY idx_magasin_id (magasin_id),
  CONSTRAINT fk_util_magasin
    FOREIGN KEY (magasin_id) REFERENCES magasins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : categories_produits
-- ============================================================
CREATE TABLE IF NOT EXISTS categories_produits (
  id      INT         NOT NULL AUTO_INCREMENT,
  nom     VARCHAR(100) NOT NULL,
  couleur VARCHAR(7)   NOT NULL DEFAULT '#0ea5e9',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : produits
--  Lue avec FOR UPDATE dans la transaction vente (verrouillage)
--  Mise à jour : stock_actuel = stock_actuel - quantite
-- ============================================================
CREATE TABLE IF NOT EXISTS produits (
  id            INT             NOT NULL AUTO_INCREMENT,
  magasin_id    INT             NOT NULL,
  categorie_id  INT                 NULL,
  code_produit  VARCHAR(50)         NULL,           -- code-barres / SKU
  nom           VARCHAR(150)    NOT NULL,
  description   TEXT                NULL,
  prix_achat    DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  prix_vente    DECIMAL(10,2)   NOT NULL,
  stock_actuel  DECIMAL(10,3)   NOT NULL DEFAULT 0.000,
  stock_minimum DECIMAL(10,3)   NOT NULL DEFAULT 0.000,  -- seuil alerte
  unite         ENUM('kg','g','piece','lot','litre')
                                NOT NULL DEFAULT 'kg',
  actif         TINYINT(1)      NOT NULL DEFAULT 1,
  created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_magasin_actif (magasin_id, actif),
  KEY idx_code_produit  (code_produit),
  CONSTRAINT fk_prod_magasin
    FOREIGN KEY (magasin_id)  REFERENCES magasins(id)           ON DELETE CASCADE,
  CONSTRAINT fk_prod_categorie
    FOREIGN KEY (categorie_id)REFERENCES categories_produits(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : fournisseurs
-- ============================================================
CREATE TABLE IF NOT EXISTS fournisseurs (
  id          INT         NOT NULL AUTO_INCREMENT,
  magasin_id  INT         NOT NULL,
  nom         VARCHAR(150) NOT NULL,
  contact     VARCHAR(100)    NULL,
  telephone   VARCHAR(20)     NULL,
  email       VARCHAR(150)    NULL,
  adresse     TEXT            NULL,
  actif       TINYINT(1)  NOT NULL DEFAULT 1,
  created_at  TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_fourn_magasin (magasin_id),
  CONSTRAINT fk_fourn_magasin
    FOREIGN KEY (magasin_id) REFERENCES magasins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : ventes
--  Créée en INSERT dans api/ventes/index.php (case POST)
--  Mise à jour statut en DELETE (annulation)
-- ============================================================
CREATE TABLE IF NOT EXISTS ventes (
  id              INT             NOT NULL AUTO_INCREMENT,
  magasin_id      INT             NOT NULL,
  utilisateur_id  INT             NOT NULL,
  numero_facture  VARCHAR(30)     NOT NULL,           -- FAC-01-20240115-AB3F
  client_nom      VARCHAR(150)        NULL,
  client_tel      VARCHAR(20)         NULL,
  date_vente      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sous_total      DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  remise          DECIMAL(5,2)    NOT NULL DEFAULT 0.00,   -- % remise
  total_ttc       DECIMAL(12,2)   NOT NULL DEFAULT 0.00,
  mode_paiement   ENUM('especes','mobile_money','carte','cheque')
                                  NOT NULL DEFAULT 'especes',
  statut          ENUM('brouillon','validee','annulee')
                                  NOT NULL DEFAULT 'validee',
  notes           TEXT                NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_numero_facture (numero_facture),
  KEY idx_vente_magasin_date  (magasin_id, date_vente),
  KEY idx_vente_statut        (statut),
  CONSTRAINT fk_vente_magasin
    FOREIGN KEY (magasin_id)     REFERENCES magasins(id),
  CONSTRAINT fk_vente_utilisateur
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : vente_details
--  Ligne de détail de chaque article vendu
--  INSERT dans la transaction api/ventes/index.php (case POST)
-- ============================================================
CREATE TABLE IF NOT EXISTS vente_details (
  id            INT           NOT NULL AUTO_INCREMENT,
  vente_id      INT           NOT NULL,
  produit_id    INT           NOT NULL,
  quantite      DECIMAL(10,3) NOT NULL,
  prix_unitaire DECIMAL(10,2) NOT NULL,
  remise_ligne  DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  sous_total    DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_detail_vente   (vente_id),
  KEY idx_detail_produit (produit_id),
  CONSTRAINT fk_detail_vente
    FOREIGN KEY (vente_id)   REFERENCES ventes(id)   ON DELETE CASCADE,
  CONSTRAINT fk_detail_produit
    FOREIGN KEY (produit_id) REFERENCES produits(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : approvisionnements
-- ============================================================
CREATE TABLE IF NOT EXISTS approvisionnements (
  id              INT           NOT NULL AUTO_INCREMENT,
  magasin_id      INT           NOT NULL,
  fournisseur_id  INT               NULL,
  utilisateur_id  INT           NOT NULL,
  numero_bon      VARCHAR(30)   NOT NULL,
  date_appro      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  total           DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  statut          ENUM('en_cours','recu','annule') NOT NULL DEFAULT 'recu',
  notes           TEXT              NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_numero_bon (numero_bon),
  KEY idx_appro_magasin (magasin_id),
  CONSTRAINT fk_appro_magasin
    FOREIGN KEY (magasin_id)    REFERENCES magasins(id),
  CONSTRAINT fk_appro_fourn
    FOREIGN KEY (fournisseur_id)REFERENCES fournisseurs(id) ON DELETE SET NULL,
  CONSTRAINT fk_appro_util
    FOREIGN KEY (utilisateur_id)REFERENCES utilisateurs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : appro_details
-- ============================================================
CREATE TABLE IF NOT EXISTS appro_details (
  id              INT           NOT NULL AUTO_INCREMENT,
  appro_id        INT           NOT NULL,
  produit_id      INT           NOT NULL,
  quantite        DECIMAL(10,3) NOT NULL,
  prix_achat_unit DECIMAL(10,2) NOT NULL,
  sous_total      DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_approd_appro   (appro_id),
  KEY idx_approd_produit (produit_id),
  CONSTRAINT fk_approd_appro
    FOREIGN KEY (appro_id)   REFERENCES approvisionnements(id) ON DELETE CASCADE,
  CONSTRAINT fk_approd_prod
    FOREIGN KEY (produit_id) REFERENCES produits(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABLE : mouvements_stock
--  INSERT systématique à chaque vente / annulation / appro
--  Traçabilité complète des flux de stock
-- ============================================================
CREATE TABLE IF NOT EXISTS mouvements_stock (
  id              INT           NOT NULL AUTO_INCREMENT,
  produit_id      INT           NOT NULL,
  magasin_id      INT           NOT NULL,
  type_mouvement  ENUM('entree','sortie','correction','retour') NOT NULL,
  quantite        DECIMAL(10,3) NOT NULL,
  stock_avant     DECIMAL(10,3)     NULL,
  stock_apres     DECIMAL(10,3)     NULL,
  reference_id    INT               NULL,   -- vente_id ou appro_id
  reference_type  VARCHAR(20)       NULL,   -- 'vente' | 'approvisionnement'
  utilisateur_id  INT               NULL,
  date_mouvement  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  notes           TEXT              NULL,
  PRIMARY KEY (id),
  KEY idx_mvt_produit  (produit_id),
  KEY idx_mvt_magasin  (magasin_id),
  KEY idx_mvt_date     (date_mouvement),
  KEY idx_mvt_type     (type_mouvement),
  CONSTRAINT fk_mvt_produit
    FOREIGN KEY (produit_id)    REFERENCES produits(id),
  CONSTRAINT fk_mvt_magasin
    FOREIGN KEY (magasin_id)    REFERENCES magasins(id),
  CONSTRAINT fk_mvt_util
    FOREIGN KEY (utilisateur_id)REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  DONNÉES DE DÉMONSTRATION
--  Mot de passe pour tous les comptes : password
--  (hash bcrypt de 'password' généré avec password_hash())
-- ============================================================

INSERT INTO magasins (code_magasin, nom, adresse, ville, telephone, email) VALUES
  ('MAG001', 'Poissonnerie du Port',    'Rue du Port, Zone Franche', 'San-Pédro', '+225 07 00 00 01', 'port@poissonnerie.ci'),
  ('MAG002', 'Poissonnerie du Marché',  'Marché Central',            'Abidjan',   '+225 07 00 00 02', 'marche@poissonnerie.ci');

INSERT INTO utilisateurs (magasin_id, nom, prenom, email, mot_de_passe, role) VALUES
  (1, 'KONÉ',   'Amadou',  'admin@port.ci',     '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
  (1, 'BAMBA',  'Fatouma', 'vendeur@port.ci',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'vendeur'),
  (2, 'DIALLO', 'Sekou',   'admin@marche.ci',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

INSERT INTO categories_produits (nom, couleur) VALUES
  ('Poissons frais',  '#0ea5e9'),
  ('Poissons fumés',  '#f97316'),
  ('Fruits de mer',   '#8b5cf6'),
  ('Poissons séchés', '#84cc16'),
  ('Crustacés',       '#ec4899');

INSERT INTO produits
  (magasin_id, categorie_id, code_produit, nom, prix_achat, prix_vente, stock_actuel, stock_minimum, unite)
VALUES
  (1, 1, 'P001', 'Thon Frais',      1500, 2500, 85.000, 10.000, 'kg'),
  (1, 1, 'P002', 'Carpe Fraîche',   1000, 1800, 50.000,  8.000, 'kg'),
  (1, 2, 'P003', 'Maquereau Fumé',   800, 1500, 30.000,  5.000, 'kg'),
  (1, 3, 'P004', 'Crevettes',       3000, 5500, 12.500,  3.000, 'kg'),
  (1, 1, 'P005', 'Sardines',         400,  900, 45.000,  5.000, 'kg'),
  (1, 4, 'P006', 'Capitaine Séché', 1200, 2200, 20.000,  4.000, 'kg'),
  (2, 1, 'P007', 'Tilapia Frais',    900, 1600, 60.000, 10.000, 'kg'),
  (2, 3, 'P008', 'Homard',          5000, 9000,  5.000,  1.000, 'piece');

INSERT INTO fournisseurs (magasin_id, nom, contact, telephone) VALUES
  (1, 'Pêcheurs du Port',     'M. Ouattara',  '+225 07 11 22 33'),
  (1, 'Marée Fraîche SARL',   'Mme Traoré',   '+225 05 44 55 66'),
  (2, 'Pêche Côtière CI',     'M. N\'Goran',  '+225 07 77 88 99');
