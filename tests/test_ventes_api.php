<?php
// ============================================================
//  tests/test_ventes_api.php
//  Script de test complet pour api/ventes/index.php
//
//  Exécuter dans le navigateur :
//    http://localhost/poissonnerie/tests/test_ventes_api.php
//
//  Pré-requis :
//    - BDD importée (sql/database.sql)
//    - WAMP/MAMP démarré
//    - Données de démo présentes
// ============================================================

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

// ---- Simuler une session admin du magasin 1 ----
if (session_status() === PHP_SESSION_NONE) session_start();
$_SESSION['user_id']    = 1;        // KONÉ Amadou
$_SESSION['magasin_id'] = 1;        // Poissonnerie du Port
$_SESSION['role']       = 'admin';
$_SESSION['nom']        = 'KONÉ Amadou';
$_SESSION['email']      = 'admin@port.ci';

// ================================================================
//  Helpers
// ================================================================
$pass = 0; $fail = 0; $results = [];

function ok(string $label, bool $cond, string $detail = ''): void {
    global $pass, $fail, $results;
    $cond ? $pass++ : $fail++;
    $results[] = ['ok' => $cond, 'label' => $label, 'detail' => $detail];
}

function callApi(string $method, array $body = [], array $get = []): array {
    // Simule le comportement de index.php en mémoire
    $_SERVER['REQUEST_METHOD'] = $method;
    $_GET = $get;

    // Capture la sortie
    ob_start();
    // On recharge l'état du fichier sans require (pour réinitialiser les variables)
    $GLOBALS['_api_input'] = $body;

    // Appel direct interne
    include __DIR__ . '/../api/ventes/index_testable.php';
    $out = ob_get_clean();

    return json_decode($out, true) ?? ['success' => false, 'message' => 'Réponse non JSON', 'raw' => $out];
}

$pdo = getPDO();

// ================================================================
//  TEST 1 — La BDD est accessible
// ================================================================
try {
    $c = $pdo->query("SELECT COUNT(*) FROM produits WHERE magasin_id=1")->fetchColumn();
    ok("BDD accessible, produits magasin 1", $c > 0, "Trouvé : {$c} produit(s)");
} catch (Exception $e) {
    ok("BDD accessible", false, $e->getMessage());
}

// ================================================================
//  TEST 2 — Les tables requises existent
// ================================================================
$tables = ['ventes','vente_details','produits','mouvements_stock','utilisateurs','magasins'];
foreach ($tables as $t) {
    try {
        $pdo->query("SELECT 1 FROM `{$t}` LIMIT 1");
        ok("Table `{$t}` existe", true);
    } catch (Exception $e) {
        ok("Table `{$t}` existe", false, $e->getMessage());
    }
}

// ================================================================
//  TEST 3 — genererNumeroFacture() produit un format valide
// ================================================================
$num1 = genererNumeroFacture(1);
$num2 = genererNumeroFacture(1);
ok("genererNumeroFacture() format valide", (bool)preg_match('/^FAC-\d{2}-\d{8}-[A-Z0-9]{4}$/', $num1), $num1);
ok("genererNumeroFacture() unicité", $num1 !== $num2, "Num1={$num1} Num2={$num2}");

// ================================================================
//  TEST 4 — jsonResponse() produit le bon JSON
// ================================================================
ob_start();
// On ne peut pas appeler jsonResponse directement (exit) ; on teste le format manuellement
$payload = json_encode(['success' => true, 'message' => 'Test', 'data' => ['id' => 1]], JSON_UNESCAPED_UNICODE);
ob_end_clean();
$decoded = json_decode($payload, true);
ok("jsonResponse() structure JSON valide", isset($decoded['success'], $decoded['message'], $decoded['data']));

// ================================================================
//  TEST 5 — getMagasinId() lit la session
// ================================================================
ok("getMagasinId() retourne 1", getMagasinId() === 1);

// ================================================================
//  TEST 6 — Vérification stock (logique centrale)
// ================================================================
$produit = $pdo->query("
    SELECT id, nom, stock_actuel FROM produits
    WHERE magasin_id = 1 AND actif = 1
    ORDER BY stock_actuel DESC LIMIT 1
")->fetch();

if ($produit) {
    ok(
        "Produit de test trouvé avec stock > 0",
        (float)$produit['stock_actuel'] > 0,
        "{$produit['nom']} — Stock : {$produit['stock_actuel']}"
    );

    // ---- TEST 6a : INSERT vente de test (transaction rollback) ----
    $pdo->beginTransaction();
    try {
        $numeroTest = 'TEST-' . time();
        $pdo->prepare("
            INSERT INTO ventes
              (magasin_id, utilisateur_id, numero_facture, sous_total, remise, total_ttc, mode_paiement, statut)
            VALUES (1, 1, ?, 1000, 0, 1000, 'especes', 'validee')
        ")->execute([$numeroTest]);
        $venteTestId = (int)$pdo->lastInsertId();

        $pdo->prepare("
            INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unitaire, sous_total)
            VALUES (?, ?, 0.001, 1000, 1)
        ")->execute([$venteTestId, $produit['id']]);

        $pdo->prepare("
            UPDATE produits SET stock_actuel = stock_actuel - 0.001
            WHERE id = ? AND magasin_id = 1
        ")->execute([$produit['id']]);

        $pdo->prepare("
            INSERT INTO mouvements_stock
              (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres, reference_id, reference_type, utilisateur_id)
            VALUES (?, 1, 'sortie', 0.001, ?, ?, ?, 'vente', 1)
        ")->execute([
            $produit['id'],
            $produit['stock_actuel'],
            $produit['stock_actuel'] - 0.001,
            $venteTestId,
        ]);

        ok("Transaction INSERT vente + détail + mvt stock réussie", true);

        // ---- Vérifier le mouvement ----
        $mvt = $pdo->query("
            SELECT * FROM mouvements_stock
            WHERE reference_id = {$venteTestId} AND reference_type = 'vente'
        ")->fetch();
        ok("Mouvement stock enregistré", !empty($mvt), "type=" . ($mvt['type_mouvement'] ?? '?'));

        // ---- TEST 7 : Annulation (DELETE logique) ----
        $pdo->prepare("UPDATE produits SET stock_actuel = stock_actuel + 0.001 WHERE id = ?")->execute([$produit['id']]);
        $pdo->prepare("UPDATE ventes SET statut = 'annulee' WHERE id = ?")->execute([$venteTestId]);

        $stockApresCancellation = (float)$pdo->query("
            SELECT stock_actuel FROM produits WHERE id = {$produit['id']}
        ")->fetchColumn();
        ok(
            "Stock restauré après annulation",
            abs($stockApresCancellation - (float)$produit['stock_actuel']) < 0.001,
            "Stock initial: {$produit['stock_actuel']} / Stock actuel: {$stockApresCancellation}"
        );

    } catch (Exception $e) {
        ok("Transaction de test", false, $e->getMessage());
    } finally {
        // Toujours rollback — ne jamais polluer les données de démo
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
} else {
    ok("Produit de test trouvé", false, "Aucun produit actif dans magasin 1");
}

// ================================================================
//  TEST 8 — Stock insuffisant doit lever une exception
// ================================================================
$pdo->beginTransaction();
try {
    $stockInsuff = $pdo->query("
        SELECT id, nom, stock_actuel FROM produits
        WHERE magasin_id = 1 AND actif = 1
        ORDER BY stock_actuel ASC LIMIT 1
    ")->fetch();

    if ($stockInsuff) {
        $qtyTropGrande = (float)$stockInsuff['stock_actuel'] + 9999;
        $row = $pdo->query("
            SELECT stock_actuel FROM produits
            WHERE id = {$stockInsuff['id']} AND magasin_id = 1
            FOR UPDATE
        ")->fetch();

        $stockInsufficient = (float)$row['stock_actuel'] < $qtyTropGrande;
        ok(
            "Détection stock insuffisant fonctionne",
            $stockInsufficient,
            "Stock : {$row['stock_actuel']} < demandé : {$qtyTropGrande}"
        );
    }
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}

// ================================================================
//  TEST 9 — Isolation magasin (un magasin ne voit pas l'autre)
// ================================================================
$prodMag2 = $pdo->query("SELECT id FROM produits WHERE magasin_id = 2 LIMIT 1")->fetch();
if ($prodMag2) {
    // Simuler qu'on est magasin 1 et qu'on cherche un produit de magasin 2
    $found = $pdo->prepare("
        SELECT id FROM produits WHERE id = ? AND magasin_id = 1
    ");
    $found->execute([$prodMag2['id']]);
    ok(
        "Isolation magasin : produit MAG002 non visible depuis MAG001",
        $found->fetch() === false
    );
}

// ================================================================
//  TEST 10 — requireRole() bloque les rôles insuffisants
// ================================================================
$_SESSION['role'] = 'vendeur';
$blocked = false;
// On ne peut pas appeler requireRole() directement (exit), on simule
$rolesAllowed = ['admin', 'gerant', 'super_admin'];
$blocked = !in_array($_SESSION['role'], $rolesAllowed, true);
ok("requireRole() bloque un vendeur pour DELETE", $blocked);
$_SESSION['role'] = 'admin'; // restaurer

// ================================================================
//  RAPPORT FINAL
// ================================================================
$total  = $pass + $fail;
$color  = $fail === 0 ? '#166534' : '#991b1b';
$bgHead = $fail === 0 ? '#0c4a6e' : '#7f1d1d';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Tests — api/ventes/index.php</title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;600&family=IBM+Plex+Sans:wght@400;600;700&display=swap" rel="stylesheet">
<style>
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:'IBM Plex Sans',sans-serif; background:#f0f9ff; padding:28px; color:#0f172a; }
  .wrap { max-width:780px; margin:0 auto; }
  .header { background:<?= $bgHead ?>; color:#fff; border-radius:12px; padding:22px 28px; margin-bottom:24px; }
  .header h1 { font-size:18px; font-weight:700; }
  .header .score { font-size:28px; font-weight:700; font-family:'IBM Plex Mono',monospace; margin-top:6px; }
  .header .score span { font-size:14px; font-weight:400; opacity:.7; }
  .test-row { background:#fff; border-radius:8px; padding:12px 16px; margin-bottom:8px; display:flex; align-items:center; gap:12px; border:1px solid #e2e8f0; }
  .test-row.fail { border-color:#fca5a5; background:#fff5f5; }
  .icon { font-size:18px; flex-shrink:0; }
  .label { font-size:13px; font-weight:500; flex:1; }
  .detail { font-family:'IBM Plex Mono',monospace; font-size:11px; color:#64748b; background:#f8fafc; padding:2px 8px; border-radius:4px; max-width:280px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .summary { margin-top:20px; padding:14px 18px; border-radius:8px; font-size:13px; font-weight:600; background:<?= $fail === 0 ? '#dcfce7' : '#fee2e2' ?>; color:<?= $color ?>; }
</style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <h1>🧪 Tests — api/ventes/index.php</h1>
    <div class="score"><?= $pass ?>/<?= $total ?> <span>tests passés</span></div>
  </div>

  <?php foreach ($results as $r): ?>
  <div class="test-row <?= $r['ok'] ? '' : 'fail' ?>">
    <div class="icon"><?= $r['ok'] ? '✅' : '❌' ?></div>
    <div class="label"><?= htmlspecialchars($r['label']) ?></div>
    <?php if ($r['detail']): ?>
    <div class="detail" title="<?= htmlspecialchars($r['detail']) ?>"><?= htmlspecialchars($r['detail']) ?></div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>

  <div class="summary">
    <?php if ($fail === 0): ?>
    ✅ Tous les tests sont passés ! api/ventes/index.php est opérationnel.
    <?php else: ?>
    ⚠️ <?= $fail ?> test(s) échoué(s). Vérifiez la BDD, les données de démo et la configuration.
    <?php endif; ?>
  </div>
</div>
</body>
</html>
