<?php
// ============================================================
//  api/ventes/facture_pdf.php — Génération PDF de la facture
//  Utilise FPDF (à installer dans /lib/fpdf/)
//  Télécharger : http://www.fpdf.org/
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
// FPDF doit être téléchargé et placé ici :
// require_once __DIR__ . '/../../lib/fpdf/fpdf.php';

requireLogin();

$venteId   = (int)($_GET['id'] ?? 0);
$magasinId = getMagasinId();

if (!$venteId) die('ID de vente requis');

$pdo = getPDO();

// Récupérer la vente
$stmt = $pdo->prepare("
    SELECT v.*, m.nom AS magasin_nom, m.adresse, m.ville, m.telephone AS mag_tel,
           m.email AS mag_email, u.nom AS vendeur_nom
    FROM ventes v
    JOIN magasins m ON m.id = v.magasin_id
    JOIN utilisateurs u ON u.id = v.utilisateur_id
    WHERE v.id=? AND v.magasin_id=?
");
$stmt->execute([$venteId, $magasinId]);
$vente = $stmt->fetch();
if (!$vente) die('Facture introuvable');

// Récupérer les articles
$stmtDet = $pdo->prepare("
    SELECT vd.*, p.nom AS produit_nom, p.unite
    FROM vente_details vd
    JOIN produits p ON p.id = vd.produit_id
    WHERE vd.vente_id = ?
");
$stmtDet->execute([$venteId]);
$details = $stmtDet->fetchAll();

// ============================================================
//  Si FPDF n'est pas encore installé, on génère un HTML imprimable
//  à la place (fallback pratique pour démarrer)
// ============================================================
if (!class_exists('FPDF')) {
    header('Content-Type: text/html; charset=utf-8');
    $total  = number_format($vente['total_ttc'], 0, ',', ' ');
    $sSTotal = number_format($vente['sous_total'], 0, ',', ' ');
    $dateF  = date('d/m/Y H:i', strtotime($vente['date_vente']));
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Facture <?= htmlspecialchars($vente['numero_facture']) ?></title>
<style>
  @import url('https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;600&family=IBM+Plex+Sans:wght@400;600;700&display=swap');
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'IBM Plex Sans',sans-serif; background:#f4f4f0; color:#1a1a1a; padding:20px; }
  .facture { max-width:700px; margin:0 auto; background:#fff; padding:40px; border-radius:12px; box-shadow:0 2px 24px rgba(0,0,0,0.10); }
  .header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:32px; }
  .logo-zone h1 { font-size:22px; font-weight:700; color:#0c4a6e; letter-spacing:-0.5px; }
  .logo-zone p { font-size:12px; color:#666; margin-top:2px; }
  .facture-num { text-align:right; }
  .facture-num .num { font-family:'IBM Plex Mono',monospace; font-size:16px; font-weight:600; color:#0ea5e9; }
  .facture-num .date { font-size:12px; color:#888; margin-top:4px; }
  .divider { border:none; border-top:2px solid #e8f4fb; margin:20px 0; }
  .info-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:28px; }
  .info-box h3 { font-size:11px; text-transform:uppercase; letter-spacing:1px; color:#94a3b8; margin-bottom:6px; }
  .info-box p { font-size:13px; color:#374151; line-height:1.6; }
  table { width:100%; border-collapse:collapse; margin-bottom:24px; }
  thead th { background:#0c4a6e; color:#fff; padding:10px 12px; font-size:12px; font-weight:600; text-align:left; }
  thead th:last-child, thead th:nth-child(3) { text-align:right; }
  tbody tr:nth-child(even) { background:#f8fafc; }
  tbody td { padding:9px 12px; font-size:13px; border-bottom:1px solid #e2e8f0; }
  tbody td:last-child, tbody td:nth-child(3) { text-align:right; font-family:'IBM Plex Mono',monospace; }
  .totaux { margin-left:auto; width:260px; }
  .totaux-row { display:flex; justify-content:space-between; padding:5px 0; font-size:13px; }
  .totaux-row.total { font-weight:700; font-size:16px; border-top:2px solid #0c4a6e; padding-top:10px; margin-top:6px; color:#0c4a6e; }
  .totaux-row span:last-child { font-family:'IBM Plex Mono',monospace; }
  .footer { text-align:center; margin-top:36px; font-size:11px; color:#94a3b8; }
  .badge { display:inline-block; padding:3px 10px; border-radius:20px; font-size:11px; font-weight:600; background:#dcfce7; color:#166534; }
  @media print {
    body { background:#fff; padding:0; }
    .facture { box-shadow:none; border-radius:0; }
    .no-print { display:none !important; }
  }
</style>
</head>
<body>
<div class="facture">
  <div class="header">
    <div class="logo-zone">
      <h1>🐟 <?= htmlspecialchars($vente['magasin_nom']) ?></h1>
      <p><?= htmlspecialchars($vente['adresse'] . ', ' . $vente['ville']) ?></p>
      <p>Tél : <?= htmlspecialchars($vente['mag_tel']) ?></p>
    </div>
    <div class="facture-num">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:1px;color:#94a3b8;margin-bottom:4px;">Facture</div>
      <div class="num"><?= htmlspecialchars($vente['numero_facture']) ?></div>
      <div class="date"><?= $dateF ?></div>
      <div style="margin-top:8px"><span class="badge">Payée</span></div>
    </div>
  </div>

  <hr class="divider">

  <div class="info-grid">
    <div class="info-box">
      <h3>Vendu par</h3>
      <p><?= htmlspecialchars($vente['vendeur_nom']) ?></p>
    </div>
    <div class="info-box">
      <h3>Client</h3>
      <p><?= htmlspecialchars($vente['client_nom'] ?: 'Client de passage') ?></p>
      <?php if ($vente['client_tel']): ?>
      <p><?= htmlspecialchars($vente['client_tel']) ?></p>
      <?php endif; ?>
    </div>
  </div>

  <table>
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
        <td><?= htmlspecialchars($d['produit_nom']) ?></td>
        <td><?= number_format($d['quantite'], 2) ?> <?= $d['unite'] ?></td>
        <td><?= number_format($d['prix_unitaire'], 0, ',', ' ') ?> FCFA</td>
        <td><?= number_format($d['sous_total'], 0, ',', ' ') ?> FCFA</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="totaux">
    <div class="totaux-row">
      <span>Sous-total</span>
      <span><?= $sSTotal ?> FCFA</span>
    </div>
    <?php if ($vente['remise'] > 0): ?>
    <div class="totaux-row" style="color:#dc2626">
      <span>Remise (<?= $vente['remise'] ?>%)</span>
      <span>-<?= number_format($vente['sous_total'] * $vente['remise'] / 100, 0, ',', ' ') ?> FCFA</span>
    </div>
    <?php endif; ?>
    <div class="totaux-row total">
      <span>TOTAL</span>
      <span><?= $total ?> FCFA</span>
    </div>
    <div class="totaux-row" style="font-size:12px;color:#64748b;margin-top:8px;">
      <span>Paiement</span>
      <span><?= ucfirst(str_replace('_',' ', $vente['mode_paiement'])) ?></span>
    </div>
  </div>

  <div class="footer">
    <p>Merci de votre achat ! <?= htmlspecialchars(APP_NAME) ?> — <?= htmlspecialchars($vente['magasin_nom']) ?></p>
    <p style="margin-top:4px">Ce document tient lieu de reçu officiel.</p>
  </div>
</div>

<div class="no-print" style="text-align:center;margin:20px 0;">
  <button onclick="window.print()"
    style="padding:12px 32px;background:#0c4a6e;color:#fff;border:none;border-radius:8px;
           font-size:14px;font-weight:600;cursor:pointer;font-family:inherit">
    🖨️ Imprimer / Enregistrer en PDF
  </button>
</div>
</body>
</html>
<?php
    exit;
}

// ============================================================
//  VERSION FPDF (quand la lib est installée)
// ============================================================
class FacturePDF extends FPDF {
    public string $magasinNom = '';
    public string $numeroFacture = '';

    function Header() {
        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(12, 74, 110);
        $this->Cell(0, 10, $this->magasinNom, 0, 1);
        $this->SetFont('Arial', '', 9);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 5, 'Facture : ' . $this->numeroFacture, 0, 1);
        $this->Ln(4);
        $this->SetDrawColor(14, 165, 233);
        $this->SetLineWidth(0.5);
        $this->Line(10, $this->GetY(), 200, $this->GetY());
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(150, 150, 150);
        $this->Cell(0, 10, 'Merci de votre achat ! - Page ' . $this->PageNo(), 0, 0, 'C');
    }
}

$pdf = new FacturePDF();
$pdf->magasinNom    = $vente['magasin_nom'];
$pdf->numeroFacture = $vente['numero_facture'];
$pdf->AddPage();
$pdf->SetFont('Arial', '', 10);
// ... reste de la mise en page FPDF
$pdf->Output('I', 'Facture_' . $vente['numero_facture'] . '.pdf');
