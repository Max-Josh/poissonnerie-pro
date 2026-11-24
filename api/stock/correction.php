
<?php
// ============================================================
//  api/stock/correction.php — Correction manuelle du stock
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    jsonResponse(false, 'Méthode non autorisée', [], 405);

$pdo  = getPDO();
$body = json_decode(file_get_contents('php://input'), true) ?? [];

$produit_id       = intval($body['produit_id'] ?? 0);
$nouvelle_quantite= floatval($body['nouvelle_quantite'] ?? -1);
$motif            = trim($body['motif'] ?? 'Correction manuelle');

if (!$produit_id || $nouvelle_quantite < 0)
    jsonResponse(false, 'Données invalides', [], 422);

try {
    // Récupérer le stock actuel
    $stmt = $pdo->prepare("SELECT stock_actuel FROM produits WHERE id=? AND magasin_id=? AND actif=1");
    $stmt->execute([$produit_id, getMagasinId()]);
    $produit = $stmt->fetch();
    if (!$produit) jsonResponse(false, 'Produit introuvable', [], 404);

    $stock_avant = floatval($produit['stock_actuel']);

    // Mettre à jour le stock
    $pdo->prepare("UPDATE produits SET stock_actuel=? WHERE id=? AND magasin_id=?")
        ->execute([$nouvelle_quantite, $produit_id, getMagasinId()]);

    // Enregistrer le mouvement
    $pdo->prepare("
        INSERT INTO mouvements_stock
            (magasin_id, produit_id, utilisateur_id, type_mouvement,
             quantite, stock_avant, stock_apres, motif)
        VALUES (?,?,?,'correction',?,?,?,?)
    ")->execute([
        getMagasinId(),
        $produit_id,
        $_SESSION['user_id'],
        abs($nouvelle_quantite - $stock_avant),
        $stock_avant,
        $nouvelle_quantite,
        $motif,
    ]);

    jsonResponse(true, 'Stock corrigé : ' . $stock_avant . ' → ' . $nouvelle_quantite);

} catch (Exception $e) {
    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}

/*
<?php
// ============================================================
//  api/stock/correction.php — Correction manuelle de stock
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireRole(['admin','gerant','super_admin']);

$pdo       = getPDO();
$magasinId = getMagasinId();
$input     = json_decode(file_get_contents('php://input'), true) ?? [];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Méthode non autorisée', [], 405);
}

$produitId       = (int)($input['produit_id'] ?? 0);
$nouvelleQuantite= isset($input['nouvelle_quantite']) ? (float)$input['nouvelle_quantite'] : null;
$motif           = trim($input['motif'] ?? '');

if (!$produitId || $nouvelleQuantite === null || $nouvelleQuantite < 0) {
    jsonResponse(false, 'Produit ID et nouvelle quantité requis', [], 400);
}

$pdo->beginTransaction();
try {
    // Vérifier que le produit appartient au magasin
    $stmt = $pdo->prepare("SELECT stock_actuel, nom FROM produits WHERE id=? AND magasin_id=? AND actif=1 FOR UPDATE");
    $stmt->execute([$produitId, $magasinId]);
    $prod = $stmt->fetch();
    if (!$prod) throw new Exception('Produit introuvable');

    $stockAvant = (float)$prod['stock_actuel'];
    $stockApres = $nouvelleQuantite;
    $diff = abs($stockApres - $stockAvant);

    // Mettre à jour le stock
    $pdo->prepare("UPDATE produits SET stock_actuel=? WHERE id=? AND magasin_id=?")
        ->execute([$stockApres, $produitId, $magasinId]);

    // Log du mouvement
    $pdo->prepare("
        INSERT INTO mouvements_stock
          (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres, utilisateur_id, notes)
        VALUES (?,?,'correction',?,?,?,?,?)
    ")->execute([
        $produitId, $magasinId, $diff, $stockAvant, $stockApres,
        $_SESSION['user_id'],
        $motif ?: "Correction manuelle : {$stockAvant} → {$stockApres}"
    ]);

    $pdo->commit();
    jsonResponse(true, "Stock de \"{$prod['nom']}\" corrigé", [
        'produit_id'   => $produitId,
        'stock_avant'  => $stockAvant,
        'stock_apres'  => $stockApres,
    ]);
} catch (Exception $e) {
    $pdo->rollBack();
    jsonResponse(false, $e->getMessage(), [], 422);
}
*/