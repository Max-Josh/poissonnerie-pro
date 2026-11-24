  <?php
  // ============================================================
  //  api/stock/mouvements.php — Journal des mouvements de stock
  // ============================================================
  require_once __DIR__ . '/../../config/database.php';
  require_once __DIR__ . '/../../config/auth.php';
  requireLogin();

  $pdo = getPDO();
  $method = $_SERVER['REQUEST_METHOD'];

  if ($method !== 'GET')
    jsonResponse(false, 'Méthode non autorisée', [], 405);

  try {
    $magasin_id = getMagasinId();
    $debut  = $_GET['debut'] ?? date('Y-m-01');
    $fin    = $_GET['fin']   ?? date('Y-m-d');
    $type   = $_GET['type']  ?? '';
    $limit  = min(intval($_GET['limit'] ?? 500), 2000);

    // Construire la requête avec filtre type optionnel
    $whereType = $type ? "AND ms.type_mouvement = :type" : '';

    $stmt = $pdo->prepare("
      SELECT
        ms.id,
        ms.produit_id,
        p.nom                  AS produit_nom,
        ms.type_mouvement,
        ms.quantite,
        ms.stock_avant,
        ms.stock_apres,
        ms.reference_type,
        ms.reference_id,
        ms.motif,
        ms.date_mouvement,
        u.nom                  AS agent_nom,
        u.prenom               AS agent_prenom
      FROM mouvements_stock ms
      JOIN produits p
        ON p.id = ms.produit_id
      LEFT JOIN utilisateurs u
        ON u.id = ms.utilisateur_id
      WHERE ms.magasin_id = :magasin_id
        AND DATE(ms.date_mouvement) BETWEEN :debut AND :fin
        {$whereType}
      ORDER BY ms.date_mouvement DESC
      LIMIT :limit
    ");

    $stmt->bindValue(':magasin_id', $magasin_id, PDO::PARAM_INT);
    $stmt->bindValue(':debut',      $debut,       PDO::PARAM_STR);
    $stmt->bindValue(':fin',        $fin,         PDO::PARAM_STR);
    $stmt->bindValue(':limit',      $limit,       PDO::PARAM_INT);
    if ($type) $stmt->bindValue(':type', $type,   PDO::PARAM_STR);

    $stmt->execute();
    $mouvements = $stmt->fetchAll();

    // Formatter nom agent
    foreach ($mouvements as &$m) {
      $m['agent_nom'] = trim(($m['agent_nom'] ?? '') . ' ' . ($m['agent_prenom'] ?? ''));
    }

    jsonResponse(true, 'OK', ['mouvements' => $mouvements]);

  } catch (Exception $e) {
    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
  }

/*
<?php
// ============================================================
//  api/stock/mouvements.php — Liste des mouvements de stock
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET')
    jsonResponse(false, 'Méthode non autorisée', [], 405);

$pdo = getPDO();

$debut  = $_GET['debut'] ?? date('Y-m-01');
$fin    = $_GET['fin']   ?? date('Y-m-d');
$type   = $_GET['type']  ?? '';
$limit  = intval($_GET['limit'] ?? 500);

$params = [getMagasinId(), $debut . ' 00:00:00', $fin . ' 23:59:59'];
$where  = 'ms.magasin_id = ? AND ms.date_mouvement BETWEEN ? AND ?';

if ($type) {
    $where   .= ' AND ms.type_mouvement = ?';
    $params[] = $type;
}

try {
    $stmt = $pdo->prepare("
        SELECT ms.*,
               p.nom  AS produit_nom,
               p.unite,
               CONCAT(u.nom, ' ', COALESCE(u.prenom,'')) AS agent_nom
        FROM   mouvements_stock ms
        JOIN   produits     p ON p.id = ms.produit_id
        LEFT JOIN utilisateurs u ON u.id = ms.utilisateur_id
        WHERE  $where
        ORDER  BY ms.date_mouvement DESC
        LIMIT  $limit
    ");
    $stmt->execute($params);
    jsonResponse(true, 'OK', ['mouvements' => $stmt->fetchAll()]);

} catch (Exception $e) {
    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}
  */