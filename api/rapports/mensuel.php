<?php
// ============================================================
//  api/rapports/mensuel.php — Rapport mensuel (JSON + PDF HTML)
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

requireLogin();

$magasinId = getMagasinId();
$pdo       = getPDO();
$annee     = (int)($_GET['annee'] ?? date('Y'));
$mois      = (int)($_GET['mois']  ?? date('m'));
$format    = $_GET['format'] ?? 'json';

if ($mois < 1 || $mois > 12) {
    jsonResponse(false, 'Mois invalide', [], 400);
}

$dateDebut = sprintf('%04d-%02d-01', $annee, $mois);
$dateFin   = date('Y-m-t', strtotime($dateDebut));
$nomsMois  = ['','Janvier','Février','Mars','Avril','Mai','Juin',
               'Juillet','Août','Septembre','Octobre','Novembre','Décembre'];

// ---- Récupération données magasin ----
$magasin = $pdo->prepare("SELECT * FROM magasins WHERE id=?");
$magasin->execute([$magasinId]);
$mag = $magasin->fetch();

// ---- KPIs ----
$caTotal = $pdo->prepare("
    SELECT COALESCE(SUM(total_ttc),0) FROM ventes
    WHERE magasin_id=? AND DATE(date_vente) BETWEEN ? AND ? AND statut='validee'
");
$caTotal->execute([$magasinId, $dateDebut, $dateFin]);
$caTotalVal = (float)$caTotal->fetchColumn();

$nbVentes = $pdo->prepare("
    SELECT COUNT(*) FROM ventes
    WHERE magasin_id=? AND DATE(date_vente) BETWEEN ? AND ? AND statut='validee'
");
$nbVentes->execute([$magasinId, $dateDebut, $dateFin]);
$nbVentesVal = (int)$nbVentes->fetchColumn();

$coutAppros = $pdo->prepare("
    SELECT COALESCE(SUM(total),0) FROM approvisionnements
    WHERE magasin_id=? AND DATE(date_appro) BETWEEN ? AND ? AND statut='recu'
");
$coutAppros->execute([$magasinId, $dateDebut, $dateFin]);
$coutApprosVal = (float)$coutAppros->fetchColumn();

$beneficeEstime = $caTotalVal - $coutApprosVal;

$panierMoyen = $nbVentesVal > 0 ? $caTotalVal / $nbVentesVal : 0;

// ---- Ventes par jour ----
$ventesJour = $pdo->prepare("
    SELECT DATE(date_vente) AS jour, COUNT(*) AS nb_ventes, SUM(total_ttc) AS ca
    FROM ventes
    WHERE magasin_id=? AND DATE(date_vente) BETWEEN ? AND ? AND statut='validee'
    GROUP BY DATE(date_vente)
    ORDER BY jour ASC
");
$ventesJour->execute([$magasinId, $dateDebut, $dateFin]);
$ventesJourList = $ventesJour->fetchAll();

// ---- Top produits ----
$topProduits = $pdo->prepare("
    SELECT p.nom, p.unite, SUM(vd.quantite) AS qte_totale, SUM(vd.sous_total) AS ca_total
    FROM vente_details vd
    JOIN produits p ON p.id = vd.produit_id
    JOIN ventes v ON v.id = vd.vente_id
    WHERE v.magasin_id=? AND DATE(v.date_vente) BETWEEN ? AND ? AND v.statut='validee'
    GROUP BY p.id, p.nom, p.unite
    ORDER BY ca_total DESC
    LIMIT 10
");
$topProduits->execute([$magasinId, $dateDebut, $dateFin]);
$topProduitsListe = $topProduits->fetchAll();

// ---- Ventes par mode de paiement ----
$parMode = $pdo->prepare("
    SELECT mode_paiement, COUNT(*) AS nb, SUM(total_ttc) AS ca
    FROM ventes
    WHERE magasin_id=? AND DATE(date_vente) BETWEEN ? AND ? AND statut='validee'
    GROUP BY mode_paiement
    ORDER BY ca DESC
");
$parMode->execute([$magasinId, $dateDebut, $dateFin]);
$parModeListe = $parMode->fetchAll();

// ---- Ventes par vendeur ----
$parVendeur = $pdo->prepare("
    SELECT u.nom AS vendeur, COUNT(v.id) AS nb_ventes, SUM(v.total_ttc) AS ca_total
    FROM ventes v JOIN utilisateurs u ON u.id=v.utilisateur_id
    WHERE v.magasin_id=? AND DATE(v.date_vente) BETWEEN ? AND ? AND v.statut='validee'
    GROUP BY u.id, u.nom
    ORDER BY ca_total DESC
");
$parVendeur->execute([$magasinId, $dateDebut, $dateFin]);
$parVendeurListe = $parVendeur->fetchAll();

// ---- Réponse JSON ----
if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'data' => [
            'periode'         => ['annee' => $annee, 'mois' => $mois, 'nom_mois' => $nomsMois[$mois]],
            'ca_total'        => $caTotalVal,
            'nb_ventes'       => $nbVentesVal,
            'cout_appros'     => $coutApprosVal,
            'benefice_estime' => $beneficeEstime,
            'panier_moyen'    => $panierMoyen,
            'ventes_par_jour' => $ventesJourList,
            'top_produits'    => $topProduitsListe,
            'par_mode_paiement'=> $parModeListe,
            'par_vendeur'     => $parVendeurListe,
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- VERSION HTML IMPRIMABLE ----
header('Content-Type: text/html; charset=utf-8');
$fmt = fn($n) => number_format($n, 0, ',', ' ') . ' FCFA';
$beneficeCouleur = $beneficeEstime >= 0 ? '#16a34a' : '#dc2626';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Rapport <?= $nomsMois[$mois] ?> <?= $annee ?> — <?= htmlspecialchars($mag['nom']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;600;700&family=IBM+Plex+Mono&display=swap" rel="stylesheet">
<style>
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:'IBM Plex Sans',sans-serif; background:#f0f9ff; color:#0f172a; }
  .wrap { max-width:900px; margin:0 auto; padding:32px 24px; }

  /* En-tête */
  .header { background:#0c4a6e; color:#fff; padding:32px 36px; border-radius:14px; margin-bottom:28px; display:flex; justify-content:space-between; align-items:center; }
  .header h1 { font-size:22px; font-weight:700; }
  .header .period { font-size:28px; font-weight:700; color:#7dd3fc; }
  .header .sub    { font-size:13px; color:rgba(255,255,255,0.6); margin-top:4px; }

  /* KPIs */
  .kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:28px; }
  .kpi { background:#fff; border-radius:12px; padding:20px; border:1px solid #e2e8f0; border-top:3px solid var(--c,#0ea5e9); }
  .kpi .label { font-size:11px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.6px; margin-bottom:6px; }
  .kpi .value { font-size:22px; font-weight:700; color:var(--c,#0c4a6e); font-family:'IBM Plex Mono',monospace; }
  .kpi .sub   { font-size:11px; color:#94a3b8; margin-top:3px; }

  /* Sections */
  .section { background:#fff; border-radius:12px; border:1px solid #e2e8f0; margin-bottom:20px; overflow:hidden; }
  .section-header { padding:14px 20px; border-bottom:1px solid #e2e8f0; font-size:14px; font-weight:700; color:#0c4a6e; }
  .section-body { padding:0; }

  table { width:100%; border-collapse:collapse; }
  th { background:#f8fafc; padding:10px 16px; font-size:11px; font-weight:600; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; text-align:left; border-bottom:1px solid #e2e8f0; }
  td { padding:10px 16px; font-size:13px; border-bottom:1px solid #f1f5f9; }
  tr:last-child td { border-bottom:none; }
  tr:hover td { background:#f8fafc; }
  .mono { font-family:'IBM Plex Mono',monospace; font-size:12px; }
  .strong { font-weight:700; }

  /* Barre graphique */
  .bar-cell { width:120px; }
  .bar-track { background:#e2e8f0; border-radius:3px; height:8px; overflow:hidden; }
  .bar-fill  { background:#0ea5e9; height:100%; border-radius:3px; transition:width 0.3s; }

  /* Badge */
  .badge { display:inline-block; padding:2px 10px; border-radius:20px; font-size:11px; font-weight:600; }
  .badge.success { background:#dcfce7; color:#166534; }
  .badge.info    { background:#e0f2fe; color:#0c4a6e; }

  /* Footer */
  .footer { text-align:center; margin-top:28px; font-size:12px; color:#94a3b8; }

  /* Bouton impression */
  .print-bar { text-align:center; margin-bottom:24px; }
  .btn-print { padding:12px 28px; background:#0c4a6e; color:#fff; border:none; border-radius:8px; font-family:inherit; font-size:14px; font-weight:600; cursor:pointer; }
  .btn-print:hover { background:#0a3d5c; }

  @media print {
    .print-bar { display:none; }
    body { background:#fff; }
    .wrap { padding:0; }
    .header { border-radius:0; }
  }
</style>
</head>
<body>
<div class="wrap">
  <div class="print-bar no-print">
    <button class="btn-print" onclick="window.print()">🖨️ Imprimer / Enregistrer en PDF</button>
  </div>

  <!-- En-tête -->
  <div class="header">
    <div>
      <div style="font-size:13px;color:rgba(255,255,255,0.6);margin-bottom:4px">🐟 <?= htmlspecialchars($mag['nom']) ?></div>
      <h1>Rapport mensuel d'activité</h1>
      <div class="sub">Généré le <?= date('d/m/Y à H:i') ?></div>
    </div>
    <div class="period"><?= $nomsMois[$mois] ?> <?= $annee ?></div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="kpi" style="--c:#0ea5e9">
      <div class="label">Chiffre d'affaires</div>
      <div class="value"><?= number_format($caTotalVal, 0, ',', ' ') ?></div>
      <div class="sub">FCFA</div>
    </div>
    <div class="kpi" style="--c:#22c55e">
      <div class="label">Nombre de ventes</div>
      <div class="value"><?= $nbVentesVal ?></div>
      <div class="sub">transactions</div>
    </div>
    <div class="kpi" style="--c:#f97316">
      <div class="label">Coût approvisionnements</div>
      <div class="value"><?= number_format($coutApprosVal, 0, ',', ' ') ?></div>
      <div class="sub">FCFA</div>
    </div>
    <div class="kpi" style="--c:<?= $beneficeCouleur ?>">
      <div class="label">Bénéfice estimé</div>
      <div class="value" style="color:<?= $beneficeCouleur ?>"><?= number_format($beneficeEstime, 0, ',', ' ') ?></div>
      <div class="sub">FCFA · Panier moy. <?= number_format($panierMoyen, 0, ',', ' ') ?> FCFA</div>
    </div>
  </div>

  <!-- Top 10 produits -->
  <div class="section">
    <div class="section-header">🏆 Top 10 produits vendus</div>
    <div class="section-body">
      <?php
        $maxCa = $topProduitsListe ? max(array_column($topProduitsListe, 'ca_total')) : 1;
      ?>
      <table>
        <thead><tr><th>#</th><th>Produit</th><th>Qté vendue</th><th>CA total</th><th class="bar-cell">Part</th></tr></thead>
        <tbody>
        <?php foreach ($topProduitsListe as $i => $p): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td class="strong"><?= htmlspecialchars($p['nom']) ?></td>
            <td class="mono"><?= number_format($p['qte_totale'], 2) ?> <?= $p['unite'] ?></td>
            <td class="mono strong" style="color:#0c4a6e"><?= $fmt($p['ca_total']) ?></td>
            <td class="bar-cell">
              <div class="bar-track">
                <div class="bar-fill" style="width:<?= round($p['ca_total'] / $maxCa * 100) ?>%"></div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$topProduitsListe): ?>
          <tr><td colspan="5" style="text-align:center;color:#94a3b8;padding:20px">Aucune vente ce mois</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Activité par jour -->
  <div class="section">
    <div class="section-header">📅 Activité quotidienne</div>
    <div class="section-body">
      <table>
        <thead><tr><th>Date</th><th>Nb ventes</th><th>CA journalier</th><th class="bar-cell">Progression</th></tr></thead>
        <tbody>
        <?php
          $maxCaJour = $ventesJourList ? max(array_column($ventesJourList, 'ca')) : 1;
          foreach ($ventesJourList as $j):
        ?>
          <tr>
            <td><?= date('d/m/Y', strtotime($j['jour'])) ?> (<?= ['','Lun','Mar','Mer','Jeu','Ven','Sam','Dim'][date('N', strtotime($j['jour']))] ?>)</td>
            <td><?= $j['nb_ventes'] ?></td>
            <td class="mono"><?= $fmt($j['ca']) ?></td>
            <td class="bar-cell">
              <div class="bar-track">
                <div class="bar-fill" style="width:<?= round($j['ca'] / $maxCaJour * 100) ?>%;background:#22c55e"></div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ventesJourList): ?>
          <tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:20px">Aucune activité ce mois</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
    <!-- Modes de paiement -->
    <div class="section">
      <div class="section-header">💳 Modes de paiement</div>
      <div class="section-body">
        <table>
          <thead><tr><th>Mode</th><th>Nb</th><th>Total</th></tr></thead>
          <tbody>
          <?php foreach ($parModeListe as $m): ?>
            <tr>
              <td><span class="badge info"><?= ucfirst(str_replace('_',' ',$m['mode_paiement'])) ?></span></td>
              <td><?= $m['nb'] ?></td>
              <td class="mono"><?= $fmt($m['ca']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Performance vendeurs -->
    <div class="section">
      <div class="section-header">👤 Performance vendeurs</div>
      <div class="section-body">
        <table>
          <thead><tr><th>Vendeur</th><th>Ventes</th><th>CA</th></tr></thead>
          <tbody>
          <?php foreach ($parVendeurListe as $v): ?>
            <tr>
              <td class="strong"><?= htmlspecialchars($v['vendeur']) ?></td>
              <td><?= $v['nb_ventes'] ?></td>
              <td class="mono"><?= $fmt($v['ca_total']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="footer">
    <p><?= htmlspecialchars(APP_NAME) ?> — <?= htmlspecialchars($mag['nom']) ?> — Rapport <?= $nomsMois[$mois] ?> <?= $annee ?></p>
  </div>
</div>
</body>
</html>

