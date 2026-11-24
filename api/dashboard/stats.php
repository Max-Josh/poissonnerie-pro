<?php
// ============================================================
//  api/dashboard/stats.php — Statistiques tableau de bord
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();

$pdo       = getPDO();
$magasinId = getMagasinId();
$today     = date('Y-m-d');
$monthStart= date('Y-m-01');

// ---- 1. Chiffre d'affaires aujourd'hui ----
$caJour = $pdo->prepare("
    SELECT COALESCE(SUM(total_ttc),0) AS ca
    FROM ventes WHERE magasin_id=? AND DATE(date_vente)=? AND statut='valide'
");
$caJour->execute([$magasinId, $today]);
$caJourVal = (float)$caJour->fetchColumn();

// ---- 2. CA du mois ----
$caMois = $pdo->prepare("
    SELECT COALESCE(SUM(total_ttc),0) AS ca
    FROM ventes WHERE magasin_id=?
      AND DATE(date_vente) BETWEEN ? AND ? AND statut='valide'
");
$caMois->execute([$magasinId, $monthStart, $today]);
$caMoisVal = (float)$caMois->fetchColumn();

// ---- 3. Nombre de ventes aujourd'hui ----
$nbVentes = $pdo->prepare("
    SELECT COUNT(*) FROM ventes
    WHERE magasin_id=? AND DATE(date_vente)=? AND statut='valide'
");
$nbVentes->execute([$magasinId, $today]);
$nbVentesVal = (int)$nbVentes->fetchColumn();

// ---- 4. Produits en alerte de stock ----
$alertes = $pdo->prepare("
    SELECT id, nom, stock_actuel, stock_minimum, unite
    FROM produits
    WHERE magasin_id=? AND actif=1 AND stock_actuel <= stock_minimum
    ORDER BY (stock_actuel - stock_minimum) ASC
    LIMIT 10
");
$alertes->execute([$magasinId]);
$alertesListe = $alertes->fetchAll();

// ---- 5. Top 5 produits vendus ce mois ----
$top5 = $pdo->prepare("
    SELECT p.nom, SUM(vd.quantite) AS qte_totale, SUM(vd.sous_total) AS ca_total
    FROM vente_details vd
    JOIN produits p ON p.id = vd.produit_id
    JOIN ventes v   ON v.id = vd.vente_id
    WHERE v.magasin_id=?
      AND DATE(v.date_vente) BETWEEN ? AND ?
      AND v.statut='valide'
    GROUP BY p.id, p.nom
    ORDER BY qte_totale DESC
    LIMIT 5
");
$top5->execute([$magasinId, $monthStart, $today]);
$top5Liste = $top5->fetchAll();

// ---- 6. CA par jour (30 derniers jours) ----
$caJours = $pdo->prepare("
    SELECT DATE(date_vente) AS jour, COALESCE(SUM(total_ttc),0) AS ca
    FROM ventes
    WHERE magasin_id=?
      AND date_vente >= DATE_SUB(NOW(), INTERVAL 30 DAY)
      AND statut='valide'
    GROUP BY DATE(date_vente)
    ORDER BY jour ASC
");
$caJours->execute([$magasinId]);
$caJoursListe = $caJours->fetchAll();

// ---- 7. Nombre total de produits ----
$nbProduits = $pdo->prepare("SELECT COUNT(*) FROM produits WHERE magasin_id=? AND actif=1");
$nbProduits->execute([$magasinId]);
$nbProduitsVal = (int)$nbProduits->fetchColumn();

// ---- 8. Dernières ventes ----
$dernieresVentes = $pdo->prepare("
    SELECT v.numero_facture, v.total_ttc, v.mode_paiement, v.date_vente,
           v.client_nom, u.nom AS vendeur
    FROM ventes v
    JOIN utilisateurs u ON u.id = v.utilisateur_id
    WHERE v.magasin_id=? AND v.statut='valide'
    ORDER BY v.date_vente DESC
    LIMIT 5
");
$dernieresVentes->execute([$magasinId]);

jsonResponse(true, 'OK', [
    'ca_jour'          => $caJourVal,
    'ca_mois'          => $caMoisVal,
    'nb_ventes_jour'   => $nbVentesVal,
    'nb_produits'      => $nbProduitsVal,
    'alertes_stock'    => $alertesListe,
    'top5_produits'    => $top5Liste,
    'ca_30_jours'      => $caJoursListe,
    'dernieres_ventes' => $dernieresVentes->fetchAll(),
]);

/*

<?php
// ============================================================
//  api/dashboard/stats.php — KPIs tableau de bord
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pdo = getPDO();
$mid = getMagasinId();

try {
    // CA aujourd'hui
    $s = $pdo->prepare("SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=? AND DATE(date_vente)=CURDATE() AND statut='valide'");
    $s->execute([$mid]); $ca_jour = floatval($s->fetchColumn());

    // CA ce mois
    $s = $pdo->prepare("SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=? AND MONTH(date_vente)=MONTH(CURDATE()) AND YEAR(date_vente)=YEAR(CURDATE()) AND statut='valide'");
    $s->execute([$mid]); $ca_mois = floatval($s->fetchColumn());

    // Nb ventes aujourd'hui
    $s = $pdo->prepare("SELECT COUNT(*) FROM ventes WHERE magasin_id=? AND DATE(date_vente)=CURDATE() AND statut='valide'");
    $s->execute([$mid]); $nb_ventes_jour = intval($s->fetchColumn());

    // Alertes stock
    $s = $pdo->prepare("SELECT id, nom, stock_actuel, stock_minimum, unite FROM produits WHERE magasin_id=? AND actif=1 AND stock_actuel <= stock_minimum ORDER BY stock_actuel ASC LIMIT 20");
    $s->execute([$mid]); $alertes_stock = $s->fetchAll();

    // CA 30 derniers jours
    $s = $pdo->prepare("
        SELECT DATE(date_vente) AS jour, COALESCE(SUM(total_ttc),0) AS ca
        FROM ventes
        WHERE magasin_id=? AND date_vente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND statut='valide'
        GROUP BY DATE(date_vente)
        ORDER BY jour ASC
    ");
    $s->execute([$mid]); $ca_30_jours = $s->fetchAll();

    // Top 5 produits ce mois
    $s = $pdo->prepare("
        SELECT p.nom, SUM(vd.quantite) AS qte_totale, SUM(vd.sous_total) AS ca_total
        FROM vente_details vd
        JOIN ventes v ON v.id = vd.vente_id
        JOIN produits p ON p.id = vd.produit_id
        WHERE v.magasin_id=? AND MONTH(v.date_vente)=MONTH(CURDATE()) AND v.statut='valide'
        GROUP BY vd.produit_id
        ORDER BY ca_total DESC
        LIMIT 5
    ");
    $s->execute([$mid]); $top5_produits = $s->fetchAll();

    // Dernières ventes
    $s = $pdo->prepare("
        SELECT v.numero_facture, v.total_ttc, v.mode_paiement,
               CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS vendeur
        FROM ventes v
        JOIN utilisateurs u ON u.id = v.utilisateur_id
        WHERE v.magasin_id=? AND v.statut='valide'
        ORDER BY v.date_vente DESC LIMIT 5
    ");
    $s->execute([$mid]); $dernieres_ventes = $s->fetchAll();

    jsonResponse(true, 'OK', [
        'ca_jour'          => $ca_jour,
        'ca_mois'          => $ca_mois,
        'nb_ventes_jour'   => $nb_ventes_jour,
        'alertes_stock'    => $alertes_stock,
        'ca_30_jours'      => $ca_30_jours,
        'top5_produits'    => $top5_produits,
        'dernieres_ventes' => $dernieres_ventes,
    ]);

} catch (Exception $e) {
    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}
    */