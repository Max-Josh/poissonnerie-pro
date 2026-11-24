-- ============================================================
--  Création des utilisateurs par magasin
--  Mot de passe temporaire : Poisson@2026
--  must_change_password = 1 → changement obligatoire
-- ============================================================

SET NAMES utf8mb4;
SET @hash = '$2y$10$ezdoURbAoUrmyJlYkpTvO.6s6n4CbfErzLGYYlZKnPYqyv4qdZzKO';
SET @now  = NOW();

INSERT IGNORE INTO utilisateurs
    (magasin_id, nom, prenom, email, mot_de_passe, role, poste, actif, must_change_password, created_at)
VALUES

-- ── Magasin 1 : Poissonnerie du Port ──────────────────────
(1, 'Admin',   'Port',    'admin@port.ci',   @hash, 'admin',   'Administrateur',   1, 1, @now),
(1, 'Gérant',  'Port',    'gerant@port.ci',  @hash, 'gerant',  'Gérant principal', 1, 1, @now),
(1, 'Vendeur', 'Port',    'vendeur@port.ci', @hash, 'vendeur', 'Agent de vente',   1, 1, @now),

-- ── Magasin 2 : Poissonnerie du Marché ────────────────────
(2, 'Admin',   'Marché',       'admin@marche.ci',   @hash, 'admin',   'Administrateur',   1, 1, @now),
(2, 'Gérant',  'Marché',       'gerant@marche.ci',  @hash, 'gerant',  'Gérant principal', 1, 1, @now),
(2, 'Vendeur', 'Marché',       'vendeur@marche.ci', @hash, 'vendeur', 'Agent de vente',   1, 1, @now),

-- ── Magasin 3 : Magasin de San Pedro ──────────────────────
(3, 'Kouadio', 'Vences',      'admin@sanpedro.ci',   @hash, 'admin',   'Administrateur',   1, 1, @now),
(3, 'Gérant',  'San Pedro',   'gerant@sanpedro.ci',  @hash, 'gerant',  'Gérant principal', 1, 1, @now),
(3, 'Vendeur', 'San Pedro',   'vendeur@sanpedro.ci', @hash, 'vendeur', 'Agent de vente',   1, 1, @now),

-- ── Magasin 5 : Magasin du grand marché ───────────────────
(5, 'Kouassi', 'Edith',        'admin@grandmarche.ci',    @hash, 'admin',   'Administrateur',   1, 1, @now),
(5, 'Gérant',  'Grand Marché', 'gerant@grandmarche.ci',   @hash, 'gerant',  'Gérant principal', 1, 1, @now),
(5, 'Vendeur', 'Grand Marché', 'vendeur@grandmarche.ci',  @hash, 'vendeur', 'Agent de vente',   1, 1, @now);

-- ── Vérification ──────────────────────────────────────────
SELECT
    m.nom        AS magasin,
    u.nom        AS nom,
    u.prenom     AS prenom,
    u.email      AS email,
    u.role       AS role,
    u.actif      AS actif,
    u.must_change_password AS doit_changer_mdp
FROM utilisateurs u
JOIN magasins m ON m.id = u.magasin_id
WHERE u.magasin_id IN (1, 2, 3, 5)
ORDER BY u.magasin_id, u.role;
