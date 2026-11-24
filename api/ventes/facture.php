<?php
// ============================================================
//  api/ventes/facture.php
//  Génère une facture HTML imprimable / PDF navigateur
//
//  Usage : /api/ventes/facture.php?id=42
//  Rôles : tous les utilisateurs connectés
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

requireLogin();

$venteId   = (int)($_GET['id'] ?? 0);
$magasinId = getMagasinId();

if ($venteId <= 0) {
    die('<p style="color:red;font-family:sans-serif">Identifiant de vente manquant.</p>');
}

$pdo = getPDO();

// ---- En-tête de vente ----
$stmtVente = $pdo->prepare("
    SELECT v.*,
           m.nom       AS magasin_nom,
           m.adresse   AS magasin_adresse,
           m.ville     AS magasin_ville,
           m.telephone AS magasin_tel,
           m.email     AS magasin_email,
           u.nom       AS vendeur_nom,
           u.prenom    AS vendeur_prenom
    FROM ventes v
    JOIN magasins     m ON m.id = v.magasin_id
    JOIN utilisateurs u ON u.id = v.utilisateur_id
    WHERE v.id = ? AND v.magasin_id = ? AND v.statut != 'annulee'
");
$stmtVente->execute([$venteId, $magasinId]);
$vente = $stmtVente->fetch();

if (!$vente) {
    die('<p style="color:red;font-family:sans-serif">Facture introuvable ou accès refusé.</p>');
}

// ---- Lignes de détail ----
$stmtDetails = $pdo->prepare("
    SELECT vd.*, p.nom AS produit_nom, p.unite, p.code_produit
    FROM vente_details vd
    JOIN produits p ON p.id = vd.produit_id
    WHERE vd.vente_id = ?
    ORDER BY vd.id ASC
");
$stmtDetails->execute([$venteId]);
$details = $stmtDetails->fetchAll();

// ---- Formatage ----
$dateF    = date('d/m/Y à H:i', strtotime($vente['date_vente']));
$fmt      = fn($n) => number_format((float)$n, 0, ',', ' ') . ' FCFA';
$vendeur  = trim($vente['vendeur_nom'] . ' ' . $vente['vendeur_prenom']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Facture <?= htmlspecialchars($vente['numero_facture']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;600&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --ocean: #0c4a6e;
    --wave:  #0ea5e9;
    --foam:  #e0f2fe;
    --muted: #64748b;
    --border:#e2e8f0;
    --text:  #0f172a;
  }

  body {
    font-family: 'IBM Plex Sans', sans-serif;
    background: #f0f9ff;
    color: var(--text);
    padding: 24px;
  }

  /* ---- Carte facture ---- */
  .facture {
    max-width: 720px;
    margin: 0 auto;
    background: #fff;
    border-radius: 14px;
    box-shadow: 0 4px 32px rgba(12,74,110,0.12);
    overflow: hidden;
  }

  /* ---- En-tête coloré ---- */
  .facture-header {
    background: var(--ocean);
    padding: 28px 36px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
  }
  .magasin-info h1 {
    font-size: 20px;
    font-weight: 700;
    color: #fff;
    letter-spacing: -0.3px;
  }
  .magasin-info p {
    font-size: 12px;
    color: rgba(255,255,255,0.65);
    margin-top: 3px;
    line-height: 1.6;
  }
  .facture-ref {
    text-align: right;
  }
  .facture-ref .label {
    font-size: 10px;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    color: rgba(255,255,255,0.5);
    margin-bottom: 4px;
  }
  .facture-ref .numero {
    font-family: 'IBM Plex Mono', monospace;
    font-size: 15px;
    font-weight: 600;
    color: #7dd3fc;
  }
  .facture-ref .date-str {
    font-size: 11px;
    color: rgba(255,255,255,0.55);
    margin-top: 5px;
  }
  .badge-statut {
    display: inline-block;
    margin-top: 8px;
    padding: 3px 12px;
    border-radius: 20px;
    background: #dcfce7;
    color: #166534;
    font-size: 11px;
    font-weight: 600;
  }

  /* ---- Corps ---- */
  .facture-body { padding: 28px 36px; }

  /* Infos client / vendeur */
  .meta-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--border);
  }
  .meta-block .meta-label {
    font-size: 10px;
    font-weight: 600;
    color: var(--muted);
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-bottom: 5px;
  }
  .meta-block .meta-val {
    font-size: 14px;
    font-weight: 500;
    color: var(--ocean);
  }
  .meta-block .meta-sub {
    font-size: 12px;
    color: var(--muted);
    margin-top: 2px;
  }

  /* Tableau articles */
  table.articles {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
  }
  table.articles thead th {
    background: var(--ocean);
    color: #fff;
    padding: 10px 14px;
    font-size: 11px;
    font-weight: 600;
    text-align: left;
    letter-spacing: 0.3px;
  }
  table.articles thead th:nth-child(2),
  table.articles thead th:nth-child(3),
  table.articles thead th:nth-child(4) { text-align: right; }
  table.articles tbody tr:nth-child(even) { background: #f8fafc; }
  table.articles tbody td {
    padding: 10px 14px;
    font-size: 13px;
    border-bottom: 1px solid #f1f5f9;
  }
  table.articles tbody td:nth-child(2),
  table.articles tbody td:nth-child(3),
  table.articles tbody td:nth-child(4) {
    text-align: right;
    font-family: 'IBM Plex Mono', monospace;
    font-size: 12px;
  }
  table.articles tbody tr:hover td { background: var(--foam); }

  /* Totaux */
  .totaux {
    margin-left: auto;
    width: 280px;
    border-top: 2px solid var(--border);
    padding-top: 12px;
  }
  .totaux-row {
    display: flex;
    justify-content: space-between;
    padding: 4px 0;
    font-size: 13px;
    color: var(--muted);
  }
  .totaux-row .val { font-family: 'IBM Plex Mono', monospace; }
  .totaux-row.remise { color: #dc2626; }
  .totaux-row.total {
    font-size: 17px;
    font-weight: 700;
    color: var(--ocean);
    border-top: 2px solid var(--ocean);
    margin-top: 8px;
    padding-top: 10px;
  }
  .totaux-row.mode {
    font-size: 12px;
    color: var(--muted);
    margin-top: 6px;
  }

  /* Pied de page facture */
  .facture-footer {
    text-align: center;
    padding: 20px 36px 28px;
    font-size: 12px;
    color: var(--muted);
    border-top: 1px dashed var(--border);
    margin-top: 24px;
    line-height: 1.7;
  }
  .facture-footer strong { color: var(--ocean); }

  /* Barre d'actions (pas imprimée) */
  .action-bar {
    max-width: 720px;
    margin: 20px auto 0;
    display: flex;
    gap: 12px;
    justify-content: center;
  }
  .btn {
    padding: 11px 24px;
    border-radius: 9px;
    border: none;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }
  .btn-primary { background: var(--ocean); color: #fff; }
  .btn-primary:hover { background: #0a3d5c; }
  .btn-outline { background: #fff; color: var(--ocean); border: 1.5px solid var(--ocean); }
  .btn-outline:hover { background: var(--foam); }

  /* Impression */
  @media print {
    body { background: #fff; padding: 0; }
    .facture { box-shadow: none; border-radius: 0; }
    .action-bar { display: none !important; }
  }
</style>
</head>
<body>

<div class="facture">

  <!-- En-tête -->
  <div class="facture-header">
    <div class="magasin-info">
      <h1>🐟 <?= htmlspecialchars($vente['magasin_nom']) ?></h1>
      <p>
        <?= htmlspecialchars($vente['magasin_adresse'] ?? '') ?>
        <?php if ($vente['magasin_ville']): ?>
          · <?= htmlspecialchars($vente['magasin_ville']) ?>
        <?php endif; ?>
      </p>
      <?php if ($vente['magasin_tel']): ?>
        <p>Tél : <?= htmlspecialchars($vente['magasin_tel']) ?></p>
      <?php endif; ?>
    </div>
    <div class="facture-ref">
      <div class="label">Facture</div>
      <div class="numero"><?= htmlspecialchars($vente['numero_facture']) ?></div>
      <div class="date-str"><?= $dateF ?></div>
      <div><span class="badge-statut">✓ Payée</span></div>
    </div>
  </div>

  <!-- Corps -->
  <div class="facture-body">

    <!-- Méta client / vendeur -->
    <div class="meta-grid">
      <div class="meta-block">
        <div class="meta-label">Client</div>
        <div class="meta-val">
          <?= htmlspecialchars($vente['client_nom'] ?: 'Client de passage') ?>
        </div>
        <?php if (!empty($vente['client_tel'])): ?>
          <div class="meta-sub"><?= htmlspecialchars($vente['client_tel']) ?></div>
        <?php endif; ?>
      </div>
      <div class="meta-block">
        <div class="meta-label">Vendeur</div>
        <div class="meta-val"><?= htmlspecialchars($vendeur) ?></div>
        <div class="meta-sub">
          Mode : <?= ucfirst(str_replace('_', ' ', $vente['mode_paiement'])) ?>
        </div>
      </div>
    </div>

    <!-- Articles -->
    <table class="articles">
      <thead>
        <tr>
          <th>Produit</th>
          <th>Quantité</th>
          <th>Prix unit.</th>
          <th>Sous-total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($details as $d): ?>
        <tr>
          <td>
            <strong><?= htmlspecialchars($d['produit_nom']) ?></strong>
            <?php if ($d['code_produit']): ?>
              <br><span style="font-size:11px;color:var(--muted)"><?= htmlspecialchars($d['code_produit']) ?></span>
            <?php endif; ?>
          </td>
          <td><?= number_format((float)$d['quantite'], 3) ?> <?= htmlspecialchars($d['unite']) ?></td>
          <td><?= $fmt($d['prix_unitaire']) ?></td>
          <td><?= $fmt($d['sous_total']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <!-- Totaux -->
    <div class="totaux">
      <div class="totaux-row">
        <span>Sous-total</span>
        <span class="val"><?= $fmt($vente['sous_total']) ?></span>
      </div>
      <?php if ((float)$vente['remise'] > 0): ?>
      <div class="totaux-row remise">
        <span>Remise (<?= (float)$vente['remise'] ?>%)</span>
        <span class="val">
          − <?= $fmt((float)$vente['sous_total'] * (float)$vente['remise'] / 100) ?>
        </span>
      </div>
      <?php endif; ?>
      <div class="totaux-row total">
        <span>TOTAL TTC</span>
        <span class="val"><?= $fmt($vente['total_ttc']) ?></span>
      </div>
      <div class="totaux-row mode">
        <span>Mode de paiement</span>
        <span><?= ucfirst(str_replace('_', ' ', $vente['mode_paiement'])) ?></span>
      </div>
    </div>

    <?php if (!empty($vente['notes'])): ?>
    <div style="margin-top:20px;padding:12px 16px;background:#f8fafc;border-radius:8px;font-size:13px;color:var(--muted);border-left:3px solid var(--wave)">
      <strong>Note :</strong> <?= htmlspecialchars($vente['notes']) ?>
    </div>
    <?php endif; ?>

    <!-- Pied de page -->
    <div class="facture-footer">
      Merci de votre achat ! —
      <strong><?= htmlspecialchars($vente['magasin_nom']) ?></strong><br>
      Ce document tient lieu de reçu officiel.
      Document généré par <strong><?= APP_NAME ?></strong>.
    </div>

  </div><!-- /.facture-body -->
</div><!-- /.facture -->

<!-- Barre d'actions (masquée à l'impression) -->
<div class="action-bar">
  <button class="btn btn-primary" onclick="window.print()">
    🖨️ Imprimer / PDF
  </button>
  <a class="btn btn-outline" href="javascript:history.back()">
    ← Retour
  </a>
</div>

</body>
</html>
