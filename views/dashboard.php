<?php
// ============================================================
//  views/dashboard.php — Dashboard unifié Phase 1+2+3
//  Toutes les fonctionnalités en une seule page
// ============================================================
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
//require_once __DIR__ . '/config/database.php';
//require_once __DIR__ . '/config/auth.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Poissonnerie Pro — <?= htmlspecialchars($_SESSION['magasin_nom'] ?? 'Chargement...') ?></title>

<!-- PWA -->
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/icons/icon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="<?= APP_URL ?>/assets/icons/icon-180.png">
<link rel="manifest" href="<?= APP_URL ?>/assets/manifest.json">
<meta name="theme-color" content="#0c4a6e">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">

<!-- Polices -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">

<!-- Chart.js -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>


<!-- SignalR (Phase 3 — optionnel, se dégrade gracieusement) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/microsoft-signalr/7.0.5/signalr.min.js"></script>

<style>
/* ================================================================
   VARIABLES & RESET
================================================================ */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --ocean: #0c4a6e; --wave: #0ea5e9; --foam: #e0f2fe;
  --coral: #f97316; --green: #22c55e; --red: #ef4444; --amber: #f59e0b;
  --text: #0f172a; --muted: #64748b; --border: #e2e8f0;
  --bg: #f0f9ff; --white: #ffffff; --sidebar-w: 248px;
}
body { font-family:'Plus Jakarta Sans',sans-serif; background:var(--bg); color:var(--text); }

/* ================================================================
   SIDEBAR
================================================================ */
.sidebar {
  position:fixed; top:0; left:0; bottom:0; width:var(--sidebar-w);
  background:var(--ocean); display:flex; flex-direction:column; z-index:100;
  overflow-y:auto;
}
.sidebar-brand { padding:20px 18px 14px; border-bottom:1px solid rgba(255,255,255,0.1); }
.sidebar-brand h2 { color:#fff; font-size:15px; font-weight:700; }
.sidebar-brand p  { color:rgba(255,255,255,0.45); font-size:11px; margin-top:2px; }
.sidebar-store {
  margin:10px 14px 4px; padding:9px 11px;
  background:rgba(255,255,255,0.08); border-radius:9px;
  border:1px solid rgba(255,255,255,0.1);
}
.sidebar-store .lbl   { font-size:9px; color:rgba(255,255,255,0.45); text-transform:uppercase; letter-spacing:0.8px; }
.sidebar-store .sname { font-size:13px; font-weight:600; color:#fff; margin-top:2px; }
.sidebar-store .scode { font-family:'Space Mono',monospace; font-size:11px; color:var(--wave); }

/* Indicateur temps réel */
.rt-bar {
  margin:6px 14px 2px; padding:6px 10px; border-radius:7px;
  background:rgba(255,255,255,0.05);
  display:flex; align-items:center; gap:7px;
  font-size:11px; color:rgba(255,255,255,0.55);
}
#rtDot { width:7px; height:7px; border-radius:50%; background:#64748b; transition:background 0.3s; flex-shrink:0; }

nav { flex:1; padding:6px 12px; }
nav a {
  display:flex; align-items:center; gap:9px;
  padding:9px 11px; border-radius:9px;
  color:rgba(255,255,255,0.65); text-decoration:none;
  font-size:13px; font-weight:500; transition:all 0.15s; margin-bottom:2px;
}
nav a:hover, nav a.active { background:rgba(255,255,255,0.12); color:#fff; }
nav a.active { background:var(--wave); }
.nav-section {
  font-size:9px; color:rgba(255,255,255,0.3);
  text-transform:uppercase; letter-spacing:1px;
  padding:14px 11px 5px; margin-top:2px;
}
.sidebar-footer { padding:14px; border-top:1px solid rgba(255,255,255,0.1); }
.avatar {
  width:34px; height:34px; background:rgba(255,255,255,0.15);
  border-radius:50%; display:flex; align-items:center; justify-content:center;
  font-size:13px; font-weight:700; color:#fff; flex-shrink:0;
}
.user-info { display:flex; align-items:center; gap:9px; }
.user-info .name { font-size:12px; font-weight:600; color:#fff; }
.user-info .role { font-size:10px; color:rgba(255,255,255,0.45); }
.btn-logout {
  display:block; width:100%; margin-top:8px; padding:7px;
  background:rgba(239,68,68,0.15); color:#fca5a5;
  border:none; border-radius:7px; font-family:inherit;
  font-size:12px; cursor:pointer; transition:background 0.2s; text-align:center;
}
.btn-logout:hover { background:rgba(239,68,68,0.3); }

/* ================================================================
   MAIN
================================================================ */
.main { margin-left:var(--sidebar-w); min-height:100vh; padding:24px; }
.topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:10px; }
.topbar h1 { font-size:20px; font-weight:700; color:var(--ocean); }

/* ================================================================
   KPIs
================================================================ */
.kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:20px; }
.kpi-card {
  background:var(--white); border-radius:12px; padding:18px 20px;
  border:1px solid var(--border); position:relative; overflow:hidden;
  transition:transform 0.15s, box-shadow 0.15s;
}
.kpi-card:hover { transform:translateY(-2px); box-shadow:0 6px 20px rgba(0,0,0,0.07); }
.kpi-card::before { content:''; position:absolute; top:0; left:0; right:0; height:3px; }
.kpi-card.blue::before   { background:var(--wave); }
.kpi-card.green::before  { background:var(--green); }
.kpi-card.amber::before  { background:var(--amber); }
.kpi-card.coral::before  { background:var(--coral); }
.kpi-label { font-size:10px; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:0.6px; }
.kpi-value { font-size:22px; font-weight:700; color:var(--ocean); margin:6px 0 2px; font-family:'Space Mono',monospace; }
.kpi-sub   { font-size:11px; color:var(--muted); }
.kpi-icon  { position:absolute; top:14px; right:16px; font-size:24px; opacity:0.12; }

/* ================================================================
   PANELS & GRIDS
================================================================ */
.grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px; }
.grid-3 { display:grid; grid-template-columns:2fr 1fr; gap:16px; margin-bottom:16px; }
.panel { background:var(--white); border-radius:12px; border:1px solid var(--border); overflow:hidden; }
.panel-header {
  display:flex; justify-content:space-between; align-items:center;
  padding:14px 18px; border-bottom:1px solid var(--border);
}
.panel-header h3 { font-size:13px; font-weight:600; color:var(--ocean); }
.panel-body { padding:18px; }

/* ================================================================
   TABLE
================================================================ */
table.dt { width:100%; border-collapse:collapse; }
table.dt th {
  font-size:10px; font-weight:600; color:var(--muted);
  text-transform:uppercase; letter-spacing:0.5px;
  padding:8px 12px; text-align:left; border-bottom:1px solid var(--border);
}
table.dt td { padding:9px 12px; font-size:13px; border-bottom:1px solid #f1f5f9; }
table.dt tr:last-child td { border-bottom:none; }
table.dt tr:hover td { background:#f8fafc; }

/* ================================================================
   BADGES & BUTTONS
================================================================ */
.badge { display:inline-block; padding:2px 9px; border-radius:20px; font-size:11px; font-weight:600; }
.badge.success { background:#dcfce7; color:#166534; }
.badge.warning { background:#fef3c7; color:#92400e; }
.badge.danger  { background:#fee2e2; color:#991b1b; }
.badge.info    { background:var(--foam); color:var(--ocean); }

.btn {
  padding:8px 16px; border-radius:8px; border:none;
  font-family:inherit; font-size:13px; font-weight:600;
  cursor:pointer; transition:all 0.15s; text-decoration:none;
  display:inline-flex; align-items:center; gap:5px;
}
.btn-primary { background:var(--ocean); color:#fff; }
.btn-primary:hover { background:#0a3d5c; }
.btn-outline { background:transparent; color:var(--ocean); border:1.5px solid var(--ocean); }
.btn-outline:hover { background:var(--foam); }
.btn-green { background:var(--green); color:#fff; }
.btn-green:hover { background:#16a34a; }
.btn-sm { padding:5px 11px; font-size:12px; }
.btn-danger { background:#fee2e2; color:#991b1b; border:none; }

/* ================================================================
   FORMS
================================================================ */
.form-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.form-group { margin-bottom:14px; }
.form-label { display:block; font-size:11px; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:5px; }
.form-control {
  width:100%; padding:9px 11px; border:1.5px solid var(--border);
  border-radius:8px; font-family:inherit; font-size:13px; color:var(--text);
  background:#f8fafc; transition:all 0.15s; outline:none;
}
.form-control:focus { border-color:var(--wave); background:#fff; box-shadow:0 0 0 3px rgba(14,165,233,0.1); }

/* ================================================================
   PAGES
================================================================ */
.page { display:none; }
.page.active { display:block; }

/* ================================================================
   PANIER VENTES
================================================================ */
.cart-item {
  display:flex; align-items:center; justify-content:space-between;
  padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:13px;
}
.cart-total {
  font-size:17px; font-weight:700; color:var(--ocean);
  font-family:'Space Mono',monospace;
  text-align:right; padding:14px 0 0;
  border-top:2px solid var(--border); margin-top:8px;
}

/* ================================================================
   ALERTES STOCK
================================================================ */
.stock-alert-item {
  display:flex; align-items:center; justify-content:space-between;
  padding:9px 0; border-bottom:1px solid #f1f5f9;
}
.stock-alert-item:last-child { border-bottom:none; }
.stock-bar-wrap { width:70px; height:5px; background:#e2e8f0; border-radius:3px; overflow:hidden; }
.stock-bar { height:100%; border-radius:3px; background:var(--red); }

/* ================================================================
   EXPORT MENU
================================================================ */
.export-menu-wrap { position:relative; }
.export-menu {
  display:none; position:absolute; right:0; top:38px;
  background:#fff; border:1px solid var(--border); border-radius:10px;
  box-shadow:0 8px 24px rgba(0,0,0,0.1); z-index:50; min-width:210px; overflow:hidden;
}
.export-menu a {
  display:block; padding:10px 15px; font-size:13px; color:var(--text);
  text-decoration:none; transition:background 0.15s;
}
.export-menu a:hover { background:var(--foam); color:var(--ocean); }
.export-menu a.sep { border-top:1px solid var(--border); color:var(--muted); }

/* ================================================================
   TOASTS
================================================================ */
#toastContainer {
  position:fixed; bottom:22px; right:22px;
  display:flex; flex-direction:column; gap:8px; z-index:9999;
}
.toast {
  padding:11px 16px; border-radius:9px; font-size:13px; font-weight:500;
  box-shadow:0 4px 16px rgba(0,0,0,0.12); max-width:310px;
  animation:slideIn 0.3s ease; cursor:pointer;
}
.toast.success { background:#dcfce7; color:#166534; border:1px solid #bbf7d0; }
.toast.warning { background:#fef3c7; color:#92400e; border:1px solid #fde68a; }
.toast.error   { background:#fee2e2; color:#991b1b; border:1px solid #fecaca; }
.toast.info    { background:var(--foam); color:var(--ocean); border:1px solid #bae6fd; }
@keyframes slideIn { from { transform:translateX(16px); opacity:0; } to { transform:translateX(0); opacity:1; } }

/* ================================================================
   MODALS
================================================================ */
.modal-overlay {
  display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45);
  z-index:200; align-items:center; justify-content:center;
}
.modal-box {
  background:#fff; border-radius:14px; padding:28px;
  width:540px; max-width:95vw; max-height:90vh; overflow-y:auto;
}
.modal-title { font-size:17px; font-weight:700; color:var(--ocean); margin-bottom:20px; }

/* Shimmer loading */
.shimmer {
  background:linear-gradient(90deg,#f0f9ff 25%,#e0f2fe 50%,#f0f9ff 75%);
  background-size:200% 100%; animation:shim 1.5s infinite;
  border-radius:6px; height:20px; margin:6px 0;
}
@keyframes shim { 0%{background-position:200% 0} 100%{background-position:-200% 0} }

/* Erreurs de champs */
.field-error { font-size:11px; color:var(--red); margin-top:4px; min-height:16px; }
.form-control.invalid { border-color:var(--red); background:#fff5f5; }
.form-control.valid   { border-color:var(--green); }

/* Ligne fournisseur hover actions */
.action-btns { display:flex; gap:5px; opacity:0.4; transition:opacity 0.15s; }
tr:hover .action-btns { opacity:1; }

/* Boutons mode paiement */
.mode-btn {
  padding:8px; border-radius:8px; border:1.5px solid var(--border);
  background:#f8fafc; font-family:inherit; font-size:12px; font-weight:500;
  cursor:pointer; transition:all 0.15s; color:var(--muted);
}
.mode-btn.active {
  background:var(--ocean); color:#fff; border-color:var(--ocean);
}
.mode-btn:hover:not(.active) { background:var(--foam); border-color:var(--wave); color:var(--ocean); }

/* Onglets modal */
.tab-btn {
  padding:7px 16px; border:none; background:none;
  font-family:inherit; font-size:13px; font-weight:500;
  cursor:pointer; color:var(--muted); border-bottom:2px solid transparent;
  margin-bottom:-2px; transition:all 0.15s;
}
.tab-btn.active { color:var(--ocean); border-bottom-color:var(--ocean); }
.tab-btn:hover:not(.active) { color:var(--text); }

/* Carte produit vue grille */
.produit-card {
  background:var(--white); border:1.5px solid var(--border);
  border-radius:12px; padding:16px; transition:all 0.15s;
  cursor:pointer; position:relative;
}
.produit-card:hover { border-color:var(--wave); box-shadow:0 4px 16px rgba(14,165,233,0.1); transform:translateY(-2px); }
.produit-card .stat-badge {
  position:absolute; top:10px; right:10px;
  padding:2px 8px; border-radius:20px; font-size:10px; font-weight:700;
}

/* Ligne appro supprimable */
.appro-ligne-row:hover td { background:#fff5f5; }
.appro-ligne-row td { transition:background 0.15s; }

/* Carte utilisateur */
.user-card {
  background:var(--white); border:1.5px solid var(--border);
  border-radius:12px; padding:18px; transition:all 0.15s;
  position:relative; overflow:hidden;
}
.user-card::before {
  content:''; position:absolute; top:0; left:0; right:0; height:3px;
}
.user-card.admin::before    { background:var(--coral); }
.user-card.gerant::before   { background:var(--amber); }
.user-card.vendeur::before  { background:var(--wave); }
.user-card.inactif { opacity:0.6; }
.user-card:hover { box-shadow:0 4px 16px rgba(0,0,0,0.08); transform:translateY(-2px); }

.user-avatar-lg {
  width:52px; height:52px; border-radius:50%;
  display:flex; align-items:center; justify-content:center;
  font-size:20px; font-weight:700; color:#fff; flex-shrink:0;
}

/* Barre progression rapport */
.rapport-bar-wrap {
  height:6px; background:#e2e8f0; border-radius:3px;
  overflow:hidden; margin-top:4px;
}
.rapport-bar {
  height:100%; border-radius:3px;
  background:var(--wave); transition:width 0.4s ease;
}

/* Indicateur tendance */
.tendance-up   { color:var(--green); font-weight:700; }
.tendance-down { color:var(--red);   font-weight:700; }
.tendance-flat { color:var(--muted); font-weight:600; }

/* Badges type mouvement */
.mouv-badge {
  display:inline-flex; align-items:center; gap:4px;
  padding:3px 10px; border-radius:20px;
  font-size:11px; font-weight:700;
}
.mouv-entree     { background:#dcfce7; color:#166534; }
.mouv-sortie     { background:#fee2e2; color:#991b1b; }
.mouv-correction { background:#fef3c7; color:#92400e; }
.mouv-retour     { background:#e0f2fe; color:#0c4a6e; }

/* Variation stock */
.var-up   { color:var(--green); font-weight:700; font-family:monospace; }
.var-down { color:var(--red);   font-weight:700; font-family:monospace; }

/* Pagination */
.page-btn {
  padding:5px 10px; border-radius:6px;
  border:1.5px solid var(--border); background:#fff;
  font-family:inherit; font-size:12px; cursor:pointer;
  transition:all 0.15s; color:var(--text);
}
.page-btn:hover   { border-color:var(--wave); color:var(--ocean); }
.page-btn.current { background:var(--ocean); color:#fff; border-color:var(--ocean); }
.page-btn:disabled{ opacity:0.4; cursor:not-allowed; }
</style>
</head>
<body>

<!-- ================================================================
     SIDEBAR
================================================================ -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <h2>🐟 Poissonnerie Pro</h2>
    <p>Système de gestion v3</p>
  </div>

  <div class="sidebar-store">
    <div class="lbl">Magasin actif</div>
    <!-- ✅ CORRIGÉ : magasin_nom et magasin_code (écrits par api/auth/login.php) -->

    <div class="sname"><?= htmlspecialchars($_SESSION['magasin_nom'] ?? '') ?></div>
    <div class="scode"><?= htmlspecialchars($_SESSION['magasin_code'] ?? '') ?></div>
  </div>

  <!-- Indicateur temps réel -->
  <div class="rt-bar">
    <span id="rtDot"></span>
    <span id="rtStatus">Connexion...</span>
  </div>

  <nav>
    <div class="nav-section">Principal</div>
    <a href="#" class="active" onclick="showPage('dashboard',this)">📊 Tableau de bord</a>
    <a href="#" onclick="showPage('ventes',this)">🛒 Nouvelle vente</a>
    <a href="#" onclick="showPage('historique',this)">📋 Historique ventes</a>

    <div class="nav-section">Stock</div>
    <a href="#" onclick="showPage('produits',this)">🐠 Produits</a>
    <a href="#" onclick="showPage('approvisionnements',this)">📦 Approvisionnements</a>
    <a href="#" onclick="showPage('mouvements',this)">↕️ Mouvements stock</a>

    <div class="nav-section">Gestion</div>
    <a href="#" onclick="showPage('rapports',this)">📈 Rapports mensuels</a>
    <a href="#" onclick="showPage('fournisseurs',this)">🤝 Fournisseurs</a>
    <?php if (in_array($_SESSION['role'], ['admin','gerant','super_admin'])): ?>
    <a href="#" onclick="showPage('utilisateurs',this)">👥 Utilisateurs</a>
    <?php endif; ?>

    <?php if (in_array($_SESSION['role'], ['admin','super_admin'])): ?>
    <a href="#" onclick="showPage('magasins',this)">🏪 Magasins</a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="user-info">
      <div class="avatar"><?= strtoupper(substr($_SESSION['nom'], 0, 1)) ?></div>
      <div>
        <div class="name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
        <div class="role"><?= ucfirst($_SESSION['role']) ?></div>
      </div>
    </div>
    <button class="btn-logout" onclick="logout()">🚪 Se déconnecter</button>
  </div>
</aside>

<!-- ================================================================
     MAIN
================================================================ -->
<main class="main">

<!-- ===== PAGE : DASHBOARD ===== -->
<div class="page active" id="page-dashboard">
  <div class="topbar">
    <div>
      <h1>Tableau de bord</h1>
      <div style="font-size:13px;color:var(--muted);margin-top:2px" id="dateBadge"></div>
    </div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <!-- Export -->
      <div class="export-menu-wrap">
        <button class="btn btn-outline btn-sm" onclick="toggleExport(event)">⬇️ Exporter</button>
        <div class="export-menu" id="exportMenu">
          <a href="<?= APP_URL ?>/api/exports/excel.php?type=stock">📦 Stock (Excel/CSV)</a>
          <a href="#" onclick="exportVentes()">💰 Ventes du mois</a>
          <a href="#" onclick="exportComplet()">📊 Export complet</a>
          <a href="#" onclick="lancerSauvegarde()" class="sep">💾 Sauvegarde BDD</a>
        </div>
      </div>
      <button class="btn btn-outline btn-sm" onclick="openModal('modalBarcode')">📷 Code-barres</button>
      <button class="btn btn-primary btn-sm" id="btnInstall" style="display:none" onclick="installPwa()">📱 Installer</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="kpi-card blue">
      <div class="kpi-icon">💰</div>
      <div class="kpi-label">CA aujourd'hui</div>
      <div class="kpi-value" id="kpiCaJour">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">📅</div>
      <div class="kpi-label">CA ce mois</div>
      <div class="kpi-value" id="kpiCaMois">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">🛒</div>
      <div class="kpi-label">Ventes aujourd'hui</div>
      <div class="kpi-value" id="kpiNbVentes">—</div>
      <div class="kpi-sub">transactions</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">⚠️</div>
      <div class="kpi-label">Alertes stock</div>
      <div class="kpi-value" id="kpiAlertes">—</div>
      <div class="kpi-sub">à réapprovisionner</div>
    </div>
  </div>

  <div class="grid-3">
    <div class="panel">
      <div class="panel-header"><h3>CA — 30 derniers jours</h3></div>
      <div class="panel-body"><canvas id="caChart" height="80"></canvas></div>
    </div>
    <div class="panel">
      <div class="panel-header">
        <h3>⚠️ Alertes stock</h3>
        <button class="btn btn-sm btn-outline" onclick="showPage('approvisionnements')">Commander</button>
      </div>
      <div class="panel-body" id="alertesPanel"><div class="shimmer"></div><div class="shimmer" style="width:70%"></div></div>
    </div>
  </div>

  <div class="grid-2">
    <div class="panel">
      <div class="panel-header"><h3>🏆 Top 5 produits ce mois</h3></div>
      <div class="panel-body" id="top5Panel"><div class="shimmer"></div><div class="shimmer" style="width:75%"></div></div>
    </div>
    <div class="panel">
      <div class="panel-header">
        <h3>Dernières ventes</h3>
        <button class="btn btn-sm btn-primary" onclick="showPage('ventes')">+ Nouvelle</button>
      </div>
      <div class="panel-body" id="dernieresVentesPanel"><div class="shimmer"></div><div class="shimmer" style="width:85%"></div></div>
    </div>
  </div>
</div>

<!-- ===== PAGE : NOUVELLE VENTE ===== -->
<div class="page" id="page-ventes">
  <div class="topbar">
    <h1>🛒 Nouvelle vente</h1>
    <div style="display:flex;gap:8px">
      <button class="btn btn-outline" onclick="openModal('modalBarcode')">📷 Scanner</button>
      <button class="btn btn-outline btn-sm" onclick="clearCart()" id="btnViderPanier" style="display:none">🗑️ Vider panier</button>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 380px;gap:16px">
    <!-- Liste produits -->
    <div class="panel">
      <div class="panel-header">
        <h3>Produits disponibles</h3>
        <div style="display:flex;gap:8px;align-items:center">
          <select class="form-control" id="filterCategorie" style="width:140px" onchange="filtrerProduits()">
            <option value="">Toutes catégories</option>
          </select>
          <input type="text" class="form-control" style="width:200px" id="searchProduit"
                 placeholder="🔍 Rechercher..." oninput="filtrerProduits()">
        </div>
      </div>
      <div class="panel-body" id="produitsList" style="max-height:540px;overflow-y:auto;padding:8px 18px">
        <div class="shimmer"></div>
      </div>
    </div>

    <!-- Panier + Paiement -->
    <div style="display:flex;flex-direction:column;gap:14px">
      <div class="panel">
        <div class="panel-header">
          <h3>🛒 Panier <span id="cartCount" style="background:var(--wave);color:#fff;border-radius:20px;padding:1px 8px;font-size:11px;margin-left:4px">0</span></h3>
          <button class="btn btn-sm btn-danger" onclick="clearCart()">Vider</button>
        </div>
        <div class="panel-body" style="padding:10px 16px">
          <div id="cartItems">
            <p style="color:var(--muted);font-size:13px;text-align:center;padding:20px 0">
              Aucun article — cliquez sur un produit
            </p>
          </div>
          <div class="cart-total" id="cartTotal">Total : 0 FCFA</div>
          <div id="cartRemiseInfo" style="text-align:right;font-size:11px;color:var(--muted);margin-top:4px;display:none"></div>
        </div>
      </div>

      <div class="panel">
        <div class="panel-header"><h3>💳 Paiement</h3></div>
        <div class="panel-body">
          <div class="form-group">
            <label class="form-label">Client (optionnel)</label>
            <input type="text" class="form-control" id="clientNom" placeholder="Nom du client">
          </div>
          <div class="form-group">
            <label class="form-label">Mode de paiement</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px" id="modesPaiement">
              <button type="button" class="mode-btn active" data-mode="especes">💵 Espèces</button>
              <button type="button" class="mode-btn" data-mode="mobile_money">📱 Mobile Money</button>
              <button type="button" class="mode-btn" data-mode="carte">💳 Carte</button>
              <button type="button" class="mode-btn" data-mode="cheque">📄 Chèque</button>
            </div>
            <input type="hidden" id="modePaiement" value="especes">
          </div>
          <div class="form-group">
            <label class="form-label">Remise (%)</label>
            <div style="display:flex;align-items:center;gap:8px">
              <input type="range" id="remiseRange" min="0" max="50" value="0"
                     style="flex:1" oninput="syncRemise(this.value)">
              <input type="number" class="form-control" id="remisePct"
                     min="0" max="50" value="0" style="width:64px"
                     oninput="syncRemise(this.value)">
              <span style="font-size:13px;color:var(--muted)">%</span>
            </div>
          </div>

          <!-- Montant reçu (espèces) -->
          <div class="form-group" id="montantRecuGroup">
            <label class="form-label">Montant reçu (FCFA)</label>
            <input type="number" class="form-control" id="montantRecu" min="0"
                   placeholder="0" oninput="calcMonnaie()">
            <div id="monnaieInfo" style="font-size:12px;color:var(--green);margin-top:4px;font-weight:600"></div>
          </div>

          <button class="btn btn-green" style="width:100%;padding:12px;font-size:15px"
                  onclick="validerVente()" id="btnValiderVente">
            ✅ Valider la vente
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ===== PAGE : HISTORIQUE ===== -->
<div class="page" id="page-historique">
  <div class="topbar">
    <h1>📋 Historique des ventes</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="date" class="form-control" id="dateDebut" style="width:145px">
      <span style="color:var(--muted)">→</span>
      <input type="date" class="form-control" id="dateFin" style="width:145px">
      <select class="form-control" id="filterModePaiement" style="width:150px">
        <option value="">Tous modes</option>
        <option value="especes">Espèces</option>
        <option value="mobile_money">Mobile Money</option>
        <option value="carte">Carte</option>
        <option value="cheque">Chèque</option>
      </select>
      <button class="btn btn-primary" onclick="loadHistorique()">Filtrer</button>
      <button class="btn btn-outline" onclick="imprimerHistorique()">🖨️ Imprimer</button>
    </div>
  </div>

  <!-- KPIs historique -->
  <div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">💰</div>
      <div class="kpi-label">CA période</div>
      <div class="kpi-value" id="histCa">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">🛒</div>
      <div class="kpi-label">Nb ventes</div>
      <div class="kpi-value" id="histNb">—</div>
      <div class="kpi-sub">transactions</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">📦</div>
      <div class="kpi-label">Panier moyen</div>
      <div class="kpi-value" id="histMoyen">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">🏆</div>
      <div class="kpi-label">Plus grosse vente</div>
      <div class="kpi-value" id="histMax">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <h3>Ventes <span id="histCount" style="color:var(--muted);font-weight:400;font-size:12px"></span></h3>
      <input type="text" class="form-control" style="width:200px" 
             placeholder="🔍 Rechercher facture/client..."
             oninput="filtrerHistorique(this.value)">
    </div>
    <div class="panel-body" style="padding:0">
      <table class="dt">
        <thead>
          <tr>
            <th>N° Facture</th>
            <th>Date</th>
            <th>Client</th>
            <th>Articles</th>
            <th>Total</th>
            <th>Paiement</th>
            <th>Vendeur</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="historiqueBody">
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ===== PAGE : PRODUITS ===== -->
<div class="page" id="page-produits">
  <div class="topbar">
    <h1>🐠 Produits</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="text" class="form-control" style="width:200px"
             placeholder="🔍 Rechercher..." id="searchProduitCat"
             oninput="loadProduits(this.value)">
      <select class="form-control" id="filterCatProduits" style="width:150px"
              onchange="loadProduits()">
        <option value="">Toutes catégories</option>
        <option value="poisson frais">Poisson frais</option>
        <option value="poisson fumés">Poisson fumés</option>
        <option value="poisson congelés">Poisson congelés</option>
        <option value="poisson crustacé">Poisson crustacé</option>
        <option value="Mollusques">Mollusques</option>
        <option value="poisson séchés">Poisson séchés</option>
        <option value="Divers">Divers</option>
      </select>
      <select class="form-control" id="filterStatutProduit" style="width:130px"
              onchange="loadProduits()">
        <option value="">Tous statuts</option>
        <option value="ALERTE">⚠️ Alerte</option>
        <option value="RUPTURE">🔴 Rupture</option>
        <option value="OK">✅ OK</option>
      </select>
      <button class="btn btn-outline btn-sm" onclick="imprimerCatalogueProduits()">🖨️ Catalogue</button>
      <button class="btn btn-primary" onclick="ouvrirModalProduit()">+ Ajouter</button>
    </div>
  </div>

  <!-- KPIs produits -->
  <div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">🐠</div>
      <div class="kpi-label">Total produits</div>
      <div class="kpi-value" id="kpiProdTotal">—</div>
      <div class="kpi-sub">références</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">✅</div>
      <div class="kpi-label">En stock</div>
      <div class="kpi-value" id="kpiProdOk">—</div>
      <div class="kpi-sub">produits</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">⚠️</div>
      <div class="kpi-label">Alertes stock</div>
      <div class="kpi-value" id="kpiProdAlerte">—</div>
      <div class="kpi-sub">à commander</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">🔴</div>
      <div class="kpi-label">Ruptures</div>
      <div class="kpi-value" id="kpiProdRupture">—</div>
      <div class="kpi-sub">produits</div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <h3>Catalogue <span id="produitsCount" style="color:var(--muted);font-weight:400;font-size:12px"></span></h3>
      <div style="display:flex;gap:8px">
        <button class="btn btn-sm btn-outline" id="btnVueGrille" onclick="setProduitVue('grille')" style="background:var(--foam)">⊞ Grille</button>
        <button class="btn btn-sm btn-outline" id="btnVueListe" onclick="setProduitVue('liste')">☰ Liste</button>
      </div>
    </div>

    <!-- Vue liste -->
    <div id="vueListeProduits" class="panel-body" style="padding:0">
      <table class="dt">
        <thead>
          <tr>
            <th>Code</th>
            <th>Produit</th>
            <th>Catégorie</th>
            <th>Prix achat</th>
            <th>Prix vente</th>
            <th>Marge</th>
            <th>Stock</th>
            <th>Seuil</th>
            <th>Statut</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="produitsBody">
          <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>
        </tbody>
      </table>
    </div>

    <!-- Vue grille -->
    <div id="vueGrilleProduits" class="panel-body" style="display:none">
      <div id="produitsGrille" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px"></div>
    </div>
  </div>
</div>

<!-- ===== PAGE : APPROVISIONNEMENTS ===== -->
<div class="page" id="page-approvisionnements">
  <div class="topbar">
    <h1>📦 Approvisionnements</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="date" class="form-control" id="approDateDebut" style="width:145px">
      <span style="color:var(--muted)">→</span>
      <input type="date" class="form-control" id="approDateFin" style="width:145px">
      <button class="btn btn-primary btn-sm" onclick="loadAppros()">Filtrer</button>
      <button class="btn btn-outline btn-sm" onclick="imprimerListeAppros()">🖨️ Imprimer</button>
      <button class="btn btn-primary" onclick="ouvrirModalAppro()">+ Nouvel appro</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">📦</div>
      <div class="kpi-label">Total appros</div>
      <div class="kpi-value" id="kpiApproTotal">—</div>
      <div class="kpi-sub">bons de livraison</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">💰</div>
      <div class="kpi-label">Montant total</div>
      <div class="kpi-value" id="kpiApproMontant">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">🤝</div>
      <div class="kpi-label">Fournisseurs actifs</div>
      <div class="kpi-value" id="kpiApproFourn">—</div>
      <div class="kpi-sub">ce mois</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">📋</div>
      <div class="kpi-label">Panier moyen</div>
      <div class="kpi-value" id="kpiApproMoyen">—</div>
      <div class="kpi-sub">FCFA / bon</div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-header">
      <h3>Bons d'approvisionnement
        <span id="approCount" style="color:var(--muted);font-weight:400;font-size:12px"></span>
      </h3>
      <input type="text" class="form-control" style="width:210px"
             placeholder="🔍 N° bon / fournisseur..."
             oninput="filtrerAppros(this.value)">
    </div>
    <div class="panel-body" style="padding:0">
      <table class="dt">
        <thead>
          <tr>
            <th>N° Bon</th>
            <th>Date</th>
            <th>Fournisseur</th>
            <th>Articles</th>
            <th>Total</th>
            <th>Agent</th>
            <th>Statut</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="approBody">
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>
        </tbody>
      </table>
    </div><!-- ferme panel-body appro -->
  </div><!-- ferme panel appro -->
</div><!-- ferme page-approvisionnements -->

<!-- ===== PAGE : MOUVEMENTS ===== -->
<div class="page" id="page-mouvements">
  <div class="topbar">
    <h1>↕️ Mouvements de stock</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="date" class="form-control" id="mouvDateDebut" style="width:145px">
      <span style="color:var(--muted)">→</span>
      <input type="date" class="form-control" id="mouvDateFin" style="width:145px">
      <select class="form-control" id="filterTypeMouv" style="width:150px"
              onchange="loadMouvements()">
        <option value="">Tous types</option>
        <option value="entree">📥 Entrée</option>
        <option value="sortie">📤 Sortie</option>
        <option value="correction">🔧 Correction</option>
        <option value="retour">↩️ Retour</option>
      </select>
      <button class="btn btn-primary btn-sm" onclick="loadMouvements()">Filtrer</button>
      <button class="btn btn-outline btn-sm"
              onclick="imprimerMouvements()">🖨️ Imprimer</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">↕️</div>
      <div class="kpi-label">Total mouvements</div>
      <div class="kpi-value" id="kpiMouvTotal">—</div>
      <div class="kpi-sub">opérations</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">📥</div>
      <div class="kpi-label">Entrées</div>
      <div class="kpi-value" id="kpiMouvEntrees">—</div>
      <div class="kpi-sub">approvisionnements</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">📤</div>
      <div class="kpi-label">Sorties</div>
      <div class="kpi-value" id="kpiMouvSorties">—</div>
      <div class="kpi-sub">ventes</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">🔧</div>
      <div class="kpi-label">Corrections</div>
      <div class="kpi-value" id="kpiMouvCorrections">—</div>
      <div class="kpi-sub">ajustements</div>
    </div>
  </div>

  <!-- Graphique mini -->
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-header">
      <h3>📊 Activité stock — 30 derniers jours</h3>
      <div style="display:flex;gap:12px;align-items:center;font-size:12px">
        <span style="display:flex;align-items:center;gap:5px">
          <span style="width:12px;height:12px;border-radius:2px;
                       background:#22c55e;display:inline-block"></span> Entrées
        </span>
        <span style="display:flex;align-items:center;gap:5px">
          <span style="width:12px;height:12px;border-radius:2px;
                       background:#ef4444;display:inline-block"></span> Sorties
        </span>
      </div>
    </div>
    <div class="panel-body">
      <canvas id="mouvChart" height="70"></canvas>
    </div>
  </div>

  <!-- Tableau -->
  <div class="panel">
    <div class="panel-header">
      <h3>Journal des mouvements
        <span id="mouvCount"
              style="color:var(--muted);font-weight:400;font-size:12px"></span>
      </h3>
      <div style="display:flex;gap:8px;align-items:center">
        <input type="text" class="form-control" style="width:200px"
               placeholder="🔍 Produit / référence..."
               oninput="filtrerMouvements(this.value)">
        <select class="form-control" style="width:160px"
                id="filterProduitMouv" onchange="filtrerMouvements()">
          <option value="">Tous les produits</option>
        </select>
      </div>
    </div>
    <div class="panel-body" style="padding:0">
      <table class="dt">
        <thead>
          <tr>
            <th>Date</th>
            <th>Produit</th>
            <th>Type</th>
            <th>Quantité</th>
            <th>Stock avant</th>
            <th>Stock après</th>
            <th>Variation</th>
            <th>Référence</th>
            <th>Agent</th>
          </tr>
        </thead>
        <tbody id="mouvementsBody">
          <tr>
            <td colspan="9"
                style="text-align:center;color:var(--muted);padding:20px">
              Chargement...
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  

    <!-- Pagination -->
    <div id="mouvPagination"
         style="display:flex;justify-content:space-between;align-items:center;
                padding:12px 18px;border-top:1px solid var(--border)">
      <span id="mouvPaginationInfo"
            style="font-size:12px;color:var(--muted)"></span>
      <div style="display:flex;gap:6px" id="mouvPaginationBtns"></div>
    </div>
  </div>
</div>


<!-- ===== PAGE : MAGASINS ===== -->
<div class="page" id="page-magasins">
  <div class="topbar">
    <h1>🏪 Magasins</h1>
    <div style="display:flex;gap:8px;align-items:center">
      <input type="text" class="form-control" style="width:220px"
             placeholder="🔍 Rechercher..."
             oninput="filtrerMagasins(this.value)">
      <button class="btn btn-outline btn-sm"
              onclick="imprimerListeMagasins()">🖨️ Imprimer</button>
      <?php if (in_array($_SESSION['role'], ['admin','super_admin'])): ?>
      <button class="btn btn-primary"
              onclick="ouvrirModalMagasin()">+ Nouveau magasin</button>
      <?php endif; ?>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">🏪</div>
      <div class="kpi-label">Total magasins</div>
      <div class="kpi-value" id="kpiMagTotal">—</div>
      <div class="kpi-sub">points de vente</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">✅</div>
      <div class="kpi-label">Actifs</div>
      <div class="kpi-value" id="kpiMagActifs">—</div>
      <div class="kpi-sub">en activité</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">👥</div>
      <div class="kpi-label">Total utilisateurs</div>
      <div class="kpi-value" id="kpiMagUsers">—</div>
      <div class="kpi-sub">tous magasins</div>
    </div>
  </div>

  <!-- Grille magasins -->
  <div id="magasinsGrille"
       style="display:grid;
              grid-template-columns:repeat(auto-fill,minmax(300px,1fr));
              gap:16px;margin-bottom:16px">
  </div>
</div>

<!-- ===== PAGE : RAPPORTS ===== -->
<div class="page" id="page-rapports">
  <div class="topbar">
    <h1>📈 Rapports mensuels</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <select class="form-control" id="rapportMois" style="width:140px">
        <?php
        $moisNoms = ['','Janvier','Février','Mars','Avril','Mai','Juin',
                     'Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
        for($m=1;$m<=12;$m++)
          echo "<option value=\"{$m}\">{$moisNoms[$m]}</option>";
        ?>
      </select>
      <input type="number" class="form-control" id="rapportAnnee"
             value="<?= date('Y') ?>" min="2020" max="2099" style="width:90px">
      <button class="btn btn-primary" onclick="loadRapport()">📊 Générer</button>
      <div class="export-menu-wrap">
        <button class="btn btn-outline btn-sm"
                id="btnExportRapport" style="display:none"
                onclick="toggleExportRapport(event)">⬇️ Exporter ▾</button>
        <div class="export-menu" id="exportRapportMenu">
          <a href="#" onclick="imprimerRapport()">🖨️ Imprimer le rapport</a>
          <a href="#" onclick="exportRapportPdf()">📄 PDF</a>
          <a href="#" onclick="exportRapportExcel()">📊 Excel / CSV</a>
        </div>
      </div>
    </div>
  </div>

  <!-- État vide -->
  <div id="rapportVide"
       style="text-align:center;padding:60px 20px;color:var(--muted)">
    <div style="font-size:48px;margin-bottom:12px">📊</div>
    <div style="font-size:16px;font-weight:600;margin-bottom:6px">
      Aucun rapport généré
    </div>
    <div style="font-size:13px">
      Sélectionnez un mois et une année, puis cliquez sur Générer
    </div>
  </div>

  <!-- Contenu rapport (caché jusqu'à génération) -->
  <div id="rapportContenu" style="display:none">

    <!-- KPIs -->
    <div class="kpi-grid" style="margin-bottom:16px">
      <div class="kpi-card blue">
        <div class="kpi-icon">💰</div>
        <div class="kpi-label">CA du mois</div>
        <div class="kpi-value" id="rCa">—</div>
        <div class="kpi-sub">FCFA</div>
      </div>
      <div class="kpi-card green">
        <div class="kpi-icon">🛒</div>
        <div class="kpi-label">Nb ventes</div>
        <div class="kpi-value" id="rNb">—</div>
        <div class="kpi-sub" id="rNbSub">transactions</div>
      </div>
      <div class="kpi-card amber">
        <div class="kpi-icon">📦</div>
        <div class="kpi-label">Coût approvisionnements</div>
        <div class="kpi-value" id="rCout">—</div>
        <div class="kpi-sub">FCFA</div>
      </div>
      <div class="kpi-card coral">
        <div class="kpi-icon">📈</div>
        <div class="kpi-label">Bénéfice estimé</div>
        <div class="kpi-value" id="rBenef">—</div>
        <div class="kpi-sub" id="rBenefSub">FCFA</div>
      </div>
    </div>

    <!-- Graphiques -->
    <div class="grid-2" style="margin-bottom:16px">
      <div class="panel">
        <div class="panel-header"><h3>📅 CA par jour</h3></div>
        <div class="panel-body">
          <canvas id="rapportChartJour" height="120"></canvas>
        </div>
      </div>
      <div class="panel">
        <div class="panel-header"><h3>💳 Répartition paiements</h3></div>
        <div class="panel-body"
             style="display:flex;align-items:center;justify-content:center">
          <canvas id="rapportChartPaiement"
                  height="160" style="max-width:260px"></canvas>
        </div>
      </div>
    </div>

    <!-- Top produits + Vendeurs -->
    <div class="grid-2" style="margin-bottom:16px">
      <div class="panel">
        <div class="panel-header"><h3>🏆 Top produits</h3></div>
        <div class="panel-body" style="padding:0">
          <table class="dt">
            <thead>
              <tr>
                <th>#</th><th>Produit</th>
                <th>Qté</th><th>CA</th><th>Part</th>
              </tr>
            </thead>
            <tbody id="rapportTopProduits"></tbody>
          </table>
        </div>
      </div>
      <div class="panel">
        <div class="panel-header"><h3>👤 Performance vendeurs</h3></div>
        <div class="panel-body" style="padding:0">
          <table class="dt">
            <thead>
              <tr>
                <th>Vendeur</th><th>Ventes</th>
                <th>CA</th><th>Moy/vente</th>
              </tr>
            </thead>
            <tbody id="rapportVendeurs"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Modes paiement + Comparaison -->
    <div class="grid-2" style="margin-bottom:16px">
      <div class="panel">
        <div class="panel-header"><h3>💳 Détail modes paiement</h3></div>
        <div class="panel-body" id="rapportModesPaiement"></div>
      </div>
      <div class="panel">
        <div class="panel-header"><h3>📊 Indicateurs clés</h3></div>
        <div class="panel-body" id="rapportIndicateurs"></div>
      </div>
    </div>

  </div><!-- /#rapportContenu -->
</div>

<!-- ===== PAGE : FOURNISSEURS ===== -->
<div class="page" id="page-fournisseurs">
  <div class="topbar">
    <h1>🤝 Fournisseurs</h1>
    <div style="display:flex;gap:8px;align-items:center">
      <input type="text" class="form-control" style="width:220px" 
             placeholder="🔍 Rechercher..." id="searchFournisseur"
             oninput="filtrerFournisseurs(this.value)">
      <button class="btn btn-outline btn-sm" onclick="imprimerListeFournisseurs()">🖨️ Imprimer</button>
      <button class="btn btn-primary" onclick="ouvrirModalFournisseur()">+ Nouveau</button>
    </div>
  </div>

  <!-- KPIs fournisseurs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">🤝</div>
      <div class="kpi-label">Total fournisseurs</div>
      <div class="kpi-value" id="kpiFournTotal">—</div>
      <div class="kpi-sub">actifs</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">📦</div>
      <div class="kpi-label">Total commandes</div>
      <div class="kpi-value" id="kpiFournCommandes">—</div>
      <div class="kpi-sub">approvisionnements</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">💰</div>
      <div class="kpi-label">Volume total achats</div>
      <div class="kpi-value" id="kpiFournCa">—</div>
      <div class="kpi-sub">FCFA</div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-body" style="padding:0">
      <table class="dt">
        <thead>
          <tr>
            <th>Fournisseur</th>
            <th>Contact</th>
            <th>Téléphone</th>
            <th>Email</th>
            <th>Commandes</th>
            <th>Volume achats</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="fournisseursBody">
          <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ===== PAGE : UTILISATEURS ===== -->
<div class="page" id="page-utilisateurs">
  <div class="topbar">
    <h1>👥 Utilisateurs</h1>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <input type="text" class="form-control" style="width:200px"
             placeholder="🔍 Nom / email..."
             oninput="filtrerUtilisateurs(this.value)">
      <select class="form-control" id="filterRole" style="width:140px"
              onchange="filtrerUtilisateurs()">
        <option value="">Tous les rôles</option>
        <option value="super_admin">Super Admin</option>
        <option value="admin">Admin</option>
        <option value="gerant">Gérant</option>
        <option value="vendeur">Vendeur</option>
      </select>
      <select class="form-control" id="filterStatutUser" style="width:130px"
              onchange="filtrerUtilisateurs()">
        <option value="">Tous statuts</option>
        <option value="1">✅ Actifs</option>
        <option value="0">🔴 Inactifs</option>
      </select>
      <button class="btn btn-outline btn-sm"
              onclick="imprimerListeUtilisateurs()">🖨️ Imprimer</button>
      <button class="btn btn-primary"
              onclick="ouvrirModalUtilisateur()">+ Nouvel utilisateur</button>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px">
    <div class="kpi-card blue">
      <div class="kpi-icon">👥</div>
      <div class="kpi-label">Total utilisateurs</div>
      <div class="kpi-value" id="kpiUserTotal">—</div>
      <div class="kpi-sub">comptes</div>
    </div>
    <div class="kpi-card green">
      <div class="kpi-icon">✅</div>
      <div class="kpi-label">Actifs</div>
      <div class="kpi-value" id="kpiUserActifs">—</div>
      <div class="kpi-sub">connectés récemment</div>
    </div>
    <div class="kpi-card amber">
      <div class="kpi-icon">🛒</div>
      <div class="kpi-label">Vendeurs</div>
      <div class="kpi-value" id="kpiUserVendeurs">—</div>
      <div class="kpi-sub">agents de vente</div>
    </div>
    <div class="kpi-card coral">
      <div class="kpi-icon">🔴</div>
      <div class="kpi-label">Inactifs</div>
      <div class="kpi-value" id="kpiUserInactifs">—</div>
      <div class="kpi-sub">comptes désactivés</div>
    </div>
  </div>

  <!-- Grille utilisateurs -->
  <div id="userGrille"
       style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));
              gap:14px;margin-bottom:16px">
  </div>

  <!-- Table utilisateurs -->
  <div class="panel">
    <div class="panel-header">
      <h3>Liste des comptes
        <span id="userCount"
              style="color:var(--muted);font-weight:400;font-size:12px"></span>
      </h3>
      <div style="display:flex;gap:8px">
        <button class="btn btn-sm btn-outline" id="btnUserVueGrille"
                onclick="setUserVue('grille')"
                style="background:var(--foam)">⊞ Grille</button>
        <button class="btn btn-sm btn-outline" id="btnUserVueListe"
                onclick="setUserVue('liste')">☰ Liste</button>
      </div>
    </div>
    <div class="panel-body" style="padding:0" id="userListeWrap">
      <table class="dt">
        <thead>
          <tr>
            <th>Utilisateur</th>
            <th>Email</th>
            <th>Rôle</th>
            <th>Statut</th>
            <th>Dernier login</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="utilisateursBody">
          <tr>
            <td colspan="6"
                style="text-align:center;color:var(--muted);padding:20px">
              Chargement...
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

</main><!-- /.main -->

<!-- ================================================================
     TOAST CONTAINER
================================================================ -->
<div id="toastContainer"></div>

<!-- ================================================================
     MODALS
================================================================ -->

<!-- Modal Magasin -->
<div class="modal-overlay" id="modalMagasin">
  <div class="modal-box" style="width:540px">
    <div style="display:flex;justify-content:space-between;
                align-items:center;margin-bottom:20px">
      <div class="modal-title" id="modalMagasinTitle"
           style="margin-bottom:0">Nouveau magasin</div>
      <button onclick="closeModal('modalMagasin')"
              style="background:none;border:none;font-size:20px;
                     cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <form id="formMagasin" novalidate>
      <input type="hidden" id="magasinId" name="id">
      <div class="form-group">
        <label class="form-label">Nom du magasin *</label>
        <input type="text" class="form-control" name="nom"
               id="magasinNom" placeholder="Ex: Poissonnerie du Port" required>
        <div class="field-error" id="errMagasinNom"></div>
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Responsable</label>
          <input type="text" class="form-control" name="responsable"
                 id="magasinResp" placeholder="Nom du gérant">
        </div>
        <div class="form-group">
          <label class="form-label">Téléphone</label>
          <input type="text" class="form-control" name="telephone"
                 id="magasinTel" placeholder="+225 07 00 00 00">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" name="email"
                 id="magasinEmail" placeholder="magasin@email.com">
          <div class="field-error" id="errMagasinEmail"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Ville</label>
          <input type="text" class="form-control" name="ville"
                 id="magasinVille" placeholder="Ex: Abidjan">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Adresse complète</label>
        <textarea class="form-control" name="adresse" id="magasinAdresse"
                  rows="2" style="resize:vertical"
                  placeholder="Quartier, rue..."></textarea>
      </div>
      <div class="form-group" id="magasinActifGroup" style="display:none">
        <label class="form-label">Statut</label>
        <select class="form-control" name="actif" id="magasinActif">
          <option value="1">✅ Actif</option>
          <option value="0">🔴 Inactif</option>
        </select>
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:10px">
        <button type="button" class="btn btn-outline"
                onclick="closeModal('modalMagasin')">Annuler</button>
        <button type="submit" class="btn btn-primary"
                id="btnSaveMagasin">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Approvisionnement -->
<div class="modal-overlay" id="modalAppro">
  <div class="modal-box" style="width:680px;max-height:90vh">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <div class="modal-title" id="modalApproTitle" style="margin-bottom:0">
        Nouvel approvisionnement
      </div>
      <button onclick="closeModal('modalAppro')"
              style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>

    <form id="formAppro" novalidate>
      <input type="hidden" id="approId" name="id">

      <!-- En-tête bon -->
      <div class="form-grid" style="margin-bottom:14px">
        <div class="form-group">
          <label class="form-label">Fournisseur</label>
          <select class="form-control" id="approFournisseur" name="fournisseur_id">
            <option value="">— Sélectionner —</option>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Date de réception</label>
          <input type="date" class="form-control" id="approDate" name="date_appro">
        </div>
        <div class="form-group">
          <label class="form-label">N° Bon fournisseur (optionnel)</label>
          <input type="text" class="form-control" id="approNumBon"
                 name="numero_bon_fournisseur" placeholder="Ex: BL-2024-001">
        </div>
        <div class="form-group">
          <label class="form-label">Notes</label>
          <input type="text" class="form-control" id="approNotes"
                 name="notes" placeholder="Observations...">
        </div>
      </div>

      <!-- Ligne d'ajout produit -->
      <div style="background:var(--foam);border-radius:10px;padding:14px;margin-bottom:14px">
        <div style="font-size:12px;font-weight:600;color:var(--ocean);margin-bottom:10px">
          ➕ Ajouter un produit au bon
        </div>
        <div style="display:grid;grid-template-columns:1fr 110px 130px auto;gap:8px;align-items:end">
          <div>
            <label class="form-label">Produit</label>
            <select class="form-control" id="approProduitSel">
              <option value="">— Choisir un produit —</option>
            </select>
          </div>
          <div>
            <label class="form-label">Quantité</label>
            <input type="number" class="form-control" id="approQty"
                   min="0.001" step="0.001" value="1" placeholder="Qté">
          </div>
          <div>
            <label class="form-label">Prix unitaire (FCFA)</label>
            <input type="number" class="form-control" id="approPrixUnit"
                   min="0" step="1" placeholder="Prix">
          </div>
          <div>
            <button type="button" class="btn btn-primary"
                    onclick="ajouterLigneAppro()" style="white-space:nowrap">
              + Ajouter
            </button>
          </div>
        </div>
      </div>

      <!-- Tableau des lignes -->
      <div style="border:1.5px solid var(--border);border-radius:10px;overflow:hidden;margin-bottom:14px">
        <table class="dt" id="approLignesTable">
          <thead>
            <tr>
              <th>Produit</th>
              <th>Quantité</th>
              <th>Prix unitaire</th>
              <th>Sous-total</th>
              <th></th>
            </tr>
          </thead>
          <tbody id="approLignesBody">
            <tr id="approLignesVide">
              <td colspan="5" style="text-align:center;color:var(--muted);padding:16px;font-size:13px">
                Aucune ligne — ajoutez des produits ci-dessus
              </td>
            </tr>
          </tbody>
        </table>
        <div id="approTotalBar"
             style="display:none;padding:10px 14px;background:#f8fafc;
                    border-top:1.5px solid var(--border);
                    display:flex;justify-content:flex-end;align-items:center;gap:12px">
          <span style="font-size:13px;color:var(--muted)">Total bon :</span>
          <span id="approTotalTxt"
                style="font-size:18px;font-weight:700;font-family:monospace;color:var(--ocean)">
            0 FCFA
          </span>
        </div>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-outline"
                onclick="closeModal('modalAppro')">Annuler</button>
        <button type="submit" class="btn btn-primary" id="btnSaveAppro">
          ✅ Enregistrer le bon
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Détail Approvisionnement -->
<div class="modal-overlay" id="modalApproDetail">
  <div class="modal-box" style="width:620px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px">
      <div class="modal-title" id="modalApproDetailTitle" style="margin-bottom:0">
        Détail approvisionnement
      </div>
      <div style="display:flex;gap:8px">
        <button class="btn btn-outline btn-sm" onclick="imprimerBonAppro()">🖨️ Imprimer</button>
        <button onclick="closeModal('modalApproDetail')"
                style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
      </div>
    </div>
    <div id="modalApproDetailContent"></div>
  </div>
</div>

<!-- Modal Produit -->
<div class="modal-overlay" id="modalProduit">
  <div class="modal-box" style="width:580px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <div class="modal-title" id="modalProduitTitle" style="margin-bottom:0">Nouveau produit</div>
      <button onclick="closeModal('modalProduit')"
              style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <form id="formProduit" novalidate>
      <input type="hidden" name="id" id="produitId">

      <!-- Onglets -->
      <div style="display:flex;gap:4px;margin-bottom:18px;border-bottom:2px solid var(--border);padding-bottom:0">
        <button type="button" class="tab-btn active" onclick="switchTab('tabInfos')">📋 Infos</button>
        <button type="button" class="tab-btn" onclick="switchTab('tabPrix')">💰 Prix & Stock</button>
      </div>

      <!-- Tab Infos -->
      <div id="tabInfos">
        <div class="form-grid">
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Nom du produit *</label>
            <input type="text" class="form-control" name="nom" id="produitNom"
                   placeholder="Ex: Tilapia frais" required>
            <div class="field-error" id="errProduitNom"></div>
          </div>
          <div class="form-group">
            <label class="form-label">Code produit / EAN</label>
            <div style="display:flex;gap:6px">
              <input type="text" class="form-control" name="code_produit" id="produitCode"
                     placeholder="Ex: POIS-001">
              <button type="button" class="btn btn-outline btn-sm"
                      onclick="genererCode()" title="Générer automatiquement">🎲</button>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Unité de vente</label>
            <select class="form-control" name="unite" id="produitUnite">
              <option value="kg">Kilogramme (kg)</option>
              <option value="piece">Pièce</option>
              <option value="g">Gramme (g)</option>
              <option value="lot">Lot</option>
              <option value="litre">Litre</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Catégorie</label>
            <select class="form-control" name="categorie_id" id="selectCat">
              <option value="poisson frais">Poisson frais</option>
              <option value="poisson fumés">Poisson fumés</option>
              <option value="poisson congelés">Poisson congelés</option>
              <option value="poisson crustacé">Poisson crustacé</option>
              <option value="Mollusques">Mollusques</option>
              <option value="poisson séchés">Poisson séchés</option>
              <option value="Divers">Divers</option>
            </select>
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" id="produitDesc"
                      rows="2" style="resize:vertical"
                      placeholder="Description optionnelle..."></textarea>
          </div>
        </div>
      </div>

      <!-- Tab Prix & Stock -->
      <div id="tabPrix" style="display:none">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Prix d'achat (FCFA)</label>
            <input type="number" class="form-control" name="prix_achat" id="produitPrixAchat"
                   min="0" value="0" oninput="calcMarge()">
          </div>
          <div class="form-group">
            <label class="form-label">Prix de vente * (FCFA)</label>
            <input type="number" class="form-control" name="prix_vente" id="produitPrixVente"
                   min="0" required oninput="calcMarge()">
            <div class="field-error" id="errProduitPrix"></div>
          </div>
        </div>

        <!-- Affichage marge calculée -->
        <div id="margeInfo" style="background:var(--foam);border-radius:8px;padding:10px 14px;
             margin-bottom:14px;display:none;font-size:13px">
          <span id="margeTxt"></span>
        </div>

        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Stock actuel</label>
            <input type="number" class="form-control" name="stock_actuel" id="produitStock"
                   min="0" value="0" step="0.001">
          </div>
          <div class="form-group">
            <label class="form-label">Seuil d'alerte</label>
            <input type="number" class="form-control" name="stock_minimum" id="produitSeuil"
                   min="0" value="0" step="0.001">
            <div style="font-size:11px;color:var(--muted);margin-top:4px">
              Alerte déclenchée en dessous de ce seuil
            </div>
          </div>
        </div>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:10px">
        <button type="button" class="btn btn-outline" onclick="closeModal('modalProduit')">Annuler</button>
        <button type="submit" class="btn btn-primary" id="btnSaveProduit">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Correction Stock -->
<div class="modal-overlay" id="modalStock">
  <div class="modal-box" style="width:420px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px">
      <div class="modal-title" style="margin-bottom:0">🔧 Corriger le stock</div>
      <button onclick="closeModal('modalStock')"
              style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <div id="stockProduitNom"
         style="font-size:13px;color:var(--muted);margin-bottom:16px;
                background:var(--foam);padding:10px;border-radius:8px"></div>
    <form id="formStock">
      <input type="hidden" id="stockProduitId" name="produit_id">
      <div class="form-group">
        <label class="form-label">Nouveau stock réel</label>
        <input type="number" class="form-control" id="nouvelleQty"
               name="nouvelle_quantite" min="0" step="0.001" required>
      </div>
      <div class="form-group">
        <label class="form-label">Motif de la correction</label>
        <select class="form-control" id="motifSelect" onchange="toggleMotifAutre()">
          <option value="Inventaire physique">📋 Inventaire physique</option>
          <option value="Perte / casse">💔 Perte / casse</option>
          <option value="Vol">🚨 Vol</option>
          <option value="Erreur saisie">✏️ Erreur de saisie</option>
          <option value="autre">✍️ Autre...</option>
        </select>
      </div>
      <div class="form-group" id="motifAutreGroup" style="display:none">
        <label class="form-label">Précisez le motif</label>
        <input type="text" class="form-control" id="motifAutre" placeholder="Décrivez...">
      </div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-outline" onclick="closeModal('modalStock')">Annuler</button>
        <button type="submit" class="btn btn-primary">✅ Corriger</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Correction Stock -->
<div class="modal-overlay" id="modalStock">
  <div class="modal-box" style="width:400px">
    <div class="modal-title">🔧 Corriger le stock</div>
    <p id="stockProduitNom" style="font-size:13px;color:var(--muted);margin-bottom:16px"></p>
    <form id="formStock">
      <input type="hidden" id="stockProduitId" name="produit_id">
      <div class="form-group"><label class="form-label">Nouveau stock réel</label><input type="number" class="form-control" id="nouvelleQty" name="nouvelle_quantite" min="0" step="0.001" required></div>
      <div class="form-group"><label class="form-label">Motif</label><input type="text" class="form-control" name="motif" placeholder="Inventaire, casse..."></div>
      <div style="display:flex;gap:10px;justify-content:flex-end">
        <button type="button" class="btn btn-outline" onclick="closeModal('modalStock')">Annuler</button>
        <button type="submit" class="btn btn-primary">Corriger</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Fournisseur -->
<div class="modal-overlay" id="modalFournisseur">
  <div class="modal-box" style="width:520px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px">
      <div class="modal-title" id="modalFournisseurTitle" style="margin-bottom:0">Nouveau fournisseur</div>
      <button onclick="closeModal('modalFournisseur')" 
              style="background:none;border:none;font-size:20px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <form id="formFournisseur" novalidate>
      <input type="hidden" id="fournisseurId" name="id">

      <div class="form-group">
        <label class="form-label">Nom du fournisseur *</label>
        <input type="text" class="form-control" name="nom" id="fournNom" 
               placeholder="Ex: Marché Central Poisson" required>
        <div class="field-error" id="errFournNom"></div>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label class="form-label">Personne contact</label>
          <input type="text" class="form-control" name="contact" id="fournContact"
                 placeholder="Ex: Mamadou Koné">
        </div>
        <div class="form-group">
          <label class="form-label">Téléphone</label>
          <input type="text" class="form-control" name="telephone" id="fournTel"
                 placeholder="Ex: +225 07 00 00 00">
        </div>
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" name="email" id="fournEmail"
                 placeholder="fournisseur@email.com">
          <div class="field-error" id="errFournEmail"></div>
        </div>
        <div class="form-group">
          <label class="form-label">Ville</label>
          <input type="text" class="form-control" name="ville" id="fournVille"
                 placeholder="Ex: Abidjan">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Adresse complète</label>
        <textarea class="form-control" name="adresse" id="fournAdresse" 
                  rows="2" style="resize:vertical"
                  placeholder="Quartier, rue, description..."></textarea>
      </div>

      <div class="form-group">
        <label class="form-label">Notes internes</label>
        <textarea class="form-control" name="notes" id="fournNotes" 
                  rows="2" style="resize:vertical"
                  placeholder="Délais, conditions particulières..."></textarea>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:6px">
        <button type="button" class="btn btn-outline" onclick="closeModal('modalFournisseur')">Annuler</button>
        <button type="button" class="btn btn-outline" id="btnFicheImpression" 
                style="display:none" onclick="imprimerFicheFournisseur()">🖨️ Fiche</button>
        <button type="submit" class="btn btn-primary" id="btnSaveFournisseur">
          <span id="btnSaveFournisseurTxt">Enregistrer</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Confirmation Suppression -->
<div class="modal-overlay" id="modalConfirmDelete">
  <div class="modal-box" style="width:400px;text-align:center">
    <div style="font-size:48px;margin-bottom:12px">⚠️</div>
    <div class="modal-title" style="text-align:center">Confirmer la suppression</div>
    <p id="confirmDeleteMsg" style="color:var(--muted);font-size:14px;margin-bottom:24px"></p>
    <div style="background:#fee2e2;border-radius:8px;padding:10px;margin-bottom:20px;font-size:12px;color:#991b1b">
      Cette action est irréversible. Les approvisionnements liés seront conservés.
    </div>
    <div style="display:flex;gap:10px;justify-content:center">
      <button class="btn btn-outline" onclick="closeModal('modalConfirmDelete')">Annuler</button>
      <button class="btn btn-primary" id="btnConfirmDelete" 
              style="background:var(--red)"
              onclick="confirmerSuppression()">🗑️ Supprimer</button>
    </div>
  </div>
</div>

<!-- Modal Utilisateur -->
<div class="modal-overlay" id="modalUtilisateur">
  <div class="modal-box" style="width:560px">
    <div style="display:flex;justify-content:space-between;
                align-items:center;margin-bottom:20px">
      <div class="modal-title" id="modalUtilisateurTitle"
           style="margin-bottom:0">Nouvel utilisateur</div>
      <button onclick="closeModal('modalUtilisateur')"
              style="background:none;border:none;font-size:20px;
                     cursor:pointer;color:var(--muted)">✕</button>
    </div>

    <form id="formUtilisateur" novalidate>
      <input type="hidden" id="utilisateurId" name="id">

      <!-- Onglets -->
      <div style="display:flex;gap:4px;margin-bottom:18px;
                  border-bottom:2px solid var(--border);padding-bottom:0">
        <button type="button" class="tab-btn active"
                onclick="switchTabUser('tabUserInfos')">👤 Infos</button>
        <button type="button" class="tab-btn"
                onclick="switchTabUser('tabUserAcces')">🔐 Accès</button>
      </div>

      <!-- Tab Infos -->
      <div id="tabUserInfos">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Nom *</label>
            <input type="text" class="form-control" name="nom"
                   id="userNom" placeholder="Ex: Koné" required>
            <div class="field-error" id="errUserNom"></div>
          </div>
          <div class="form-group">
            <label class="form-label">Prénom</label>
            <input type="text" class="form-control" name="prenom"
                   id="userPrenom" placeholder="Ex: Amadou">
          </div>
          <div class="form-group" style="grid-column:1/-1">
            <label class="form-label">Email *</label>
            <input type="email" class="form-control" name="email"
                   id="userEmail" placeholder="utilisateur@email.com" required>
            <div class="field-error" id="errUserEmail"></div>
          </div>
          <div class="form-group">
            <label class="form-label">Téléphone</label>
            <input type="text" class="form-control" name="telephone"
                   id="userTel" placeholder="+225 07 00 00 00">
          </div>
          <div class="form-group">
            <label class="form-label">Poste / Fonction</label>
            <input type="text" class="form-control" name="poste"
                   id="userPoste" placeholder="Ex: Caissier principal">
          </div>
        </div>
      </div>

      <!-- Tab Accès -->
      <div id="tabUserAcces" style="display:none">
        <div class="form-grid">
          <div class="form-group">
            <label class="form-label">Rôle *</label>
            <select class="form-control" name="role" id="userRole">
              <option value="super_admin">⚙️ Super Admin</option>
              <option value="vendeur">🛒 Vendeur</option>
              <option value="gerant">📋 Gérant</option>
              <option value="Caissier">📋 Caissier</option>
              <option value="admin">⚙️ Administrateur</option>
            </select>
          </div>
          <div class="form-group" id="actifGroup" style="display:none">
            <label class="form-label">Statut du compte</label>
            <select class="form-control" name="actif" id="userActif">
              <option value="1">✅ Actif</option>
              <option value="0">🔴 Désactivé</option>
            </select>
          </div>
        </div>

        <!-- Carte rôle explication -->
        <div id="roleExplication"
             style="background:var(--foam);border-radius:10px;
                    padding:14px;margin-bottom:14px;font-size:13px">
        </div>

        <div class="form-group">
          <label class="form-label" id="mdpLabel">
            Mot de passe * <span style="font-weight:400;color:var(--muted)">(minimum 6 caractères)</span>
          </label>
          <div style="position:relative">
            <input type="password" class="form-control" id="mdpField"
                   name="mot_de_passe" minlength="6"
                   placeholder="••••••••"
                   style="padding-right:40px"
                   oninput="evaluerMdp(this.value)">
            <button type="button"
                    onclick="toggleMdpVisibilite()"
                    style="position:absolute;right:10px;top:50%;
                           transform:translateY(-50%);background:none;
                           border:none;cursor:pointer;font-size:16px"
                    id="btnToggleMdp">👁️</button>
          </div>
          <div class="field-error" id="errUserMdp"></div>
          <!-- Barre force mot de passe -->
          <div id="mdpForceWrap"
               style="margin-top:6px;display:none">
            <div style="height:4px;background:#e2e8f0;border-radius:2px;overflow:hidden">
              <div id="mdpForceBarre"
                   style="height:100%;width:0;transition:all 0.3s;border-radius:2px"></div>
            </div>
            <div id="mdpForceTxt"
                 style="font-size:11px;margin-top:3px;color:var(--muted)"></div>
          </div>
        </div>

        <div class="form-group" id="mdpConfirmGroup">
          <label class="form-label">Confirmer le mot de passe</label>
          <input type="password" class="form-control" id="mdpConfirm"
                 placeholder="••••••••">
          <div class="field-error" id="errUserMdpConfirm"></div>
        </div>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:10px">
        <button type="button" class="btn btn-outline"
                onclick="closeModal('modalUtilisateur')">Annuler</button>
        <button type="submit" class="btn btn-primary"
                id="btnSaveUser">Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Fiche Utilisateur (lecture) -->
<div class="modal-overlay" id="modalUserFiche">
  <div class="modal-box" style="width:480px">
    <div style="display:flex;justify-content:space-between;
                align-items:center;margin-bottom:18px">
      <div class="modal-title" style="margin-bottom:0">Fiche utilisateur</div>
      <div style="display:flex;gap:8px">
        <button class="btn btn-outline btn-sm"
                onclick="imprimerFicheUser()">🖨️ Imprimer</button>
        <button onclick="closeModal('modalUserFiche')"
                style="background:none;border:none;font-size:20px;
                       cursor:pointer;color:var(--muted)">✕</button>
      </div>
    </div>
    <div id="modalUserFicheContent"></div>
  </div>
</div>

<!-- Modal Code-barres -->
<div class="modal-overlay" id="modalBarcode">
  <div class="modal-box" style="width:420px">
    <div class="modal-title">📷 Lecteur code-barres</div>
    <p style="font-size:13px;color:var(--muted);margin-bottom:16px">Scannez ou saisissez le code du produit</p>
    <div style="border:2px dashed var(--wave);border-radius:10px;padding:18px;text-align:center;background:var(--foam)">
      <div style="font-size:32px;margin-bottom:10px">📦</div>
      <input type="text" id="barcodeInput" class="form-control"
             placeholder="Code produit / EAN"
             style="text-align:center;font-size:16px;letter-spacing:2px;font-family:'Space Mono',monospace"
             oninput="searchBarcode(this.value)" autofocus>
      <p style="font-size:11px;color:var(--muted);margin-top:8px">Appuyez sur Entrée pour ajouter au panier</p>
    </div>
    <div id="barcodeResult" style="margin-top:14px"></div>
    <div style="display:flex;justify-content:flex-end;margin-top:16px">
      <button class="btn btn-outline" onclick="closeModal('modalBarcode')">Fermer</button>
    </div>
  </div>
</div>

<!-- ================================================================
     JAVASCRIPT UNIFIÉ
================================================================ -->
<script>
// ================================================================
//  VARIABLES GLOBALES — source unique de vérité
// ================================================================
const API        = '<?= APP_URL ?>/api';
const CSHARP_API = 'http://localhost:5000/api';

// Avant
//const HUB_URL = 'http://localhost:5000/hubs/poissonnerie';

// Après
const HUB_URL = null; // Mettre l'URL quand l'API C# sera disponible

// Charts
let caChart             = null;
let rapportChartJour    = null;
let rapportChartPaiement= null;
let mouvChart           = null;

// Données
let cart              = [];
let allProduits       = [];
let allProduitsData   = [];
let allFournisseurs   = [];
let fournisseurASupprimer = null;
let venteHistorique   = [];
let ventesData        = [];
let approsData        = [];
let approLignes       = [];
let approDetailCourant= null;
let approASupprimer   = null;
let utilisateursData  = [];
let userVue           = 'grille';
let userCourant       = null;
let rapportData       = null;
let mouvementsData    = [];
let mouvFiltres       = [];
let mouvPage          = 1;
let produitVue        = 'liste';
let produitASupprimer = null;
let venteAnnulerId    = null;
let selectedModePaiement = 'especes';
let hubConnection     = null;
let deferredPrompt    = null;
let barcodeBuffer     = '';
let barcodeTimer      = null;

const MOUV_PAR_PAGE = 25;

// ================================================================
//  NAVIGATION
// ================================================================
function showPage(name, el) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('nav a').forEach(a => a.classList.remove('active'));
  document.getElementById('page-' + name)?.classList.add('active');
  if (el) el.classList.add('active');
  const loaders = {
    dashboard: loadDashboard, 
    ventes: loadProduitsVente,
    historique: loadHistorique, 
    produits: loadProduits,
    approvisionnements: loadAppros, 
    mouvements: loadMouvements,
    rapports: () => {}, 
    fournisseurs: loadFournisseurs,
    utilisateurs: loadUtilisateurs,
    magasins         : loadMagasins,  // ✅ Ajout
  };
  loaders[name]?.();
}

function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
async function logout() { await fetch(`${API}/auth/logout.php`); location.href='<?= APP_URL ?>/views/login.php'; }

// ================================================================
//  DASHBOARD
// ================================================================

  async function loadDashboard() {
  try {
    const res  = await fetch(`${API}/dashboard/stats.php`);
    const data = await res.json();

    if (!data.success) return;

    const d = data.data;

    document.getElementById('kpiCaJour').textContent   = fmt(d.ca_jour   || 0);
    document.getElementById('kpiCaMois').textContent   = fmt(d.ca_mois   || 0);
    document.getElementById('kpiNbVentes').textContent = d.nb_ventes_jour || 0;
    document.getElementById('kpiAlertes').textContent  = (d.alertes_stock || []).length;

    // ── Graphique CA — FIX destroy() ──────────────────────────
    const canvas = document.getElementById('caChart');
    // Détruire proprement l'instance Chart.js existante
    const existingChart = Chart.getChart(canvas);
    if (existingChart) existingChart.destroy();

    const labels = (d.ca_30_jours || []).map(r => r.jour.substring(5));
    const vals   = (d.ca_30_jours || []).map(r => parseFloat(r.ca));
    caChart = new Chart(canvas.getContext('2d'), {
      type: 'line',
      data: {
        labels,
        datasets: [{
          data           : vals,
          borderColor    : '#0ea5e9',
          backgroundColor: 'rgba(14,165,233,0.07)',
          borderWidth    : 2,
          fill           : true,
          tension        : 0.4,
          pointRadius    : 2,
        }]
      },
      options: {
        plugins: { legend: { display: false } },
        scales : {
          x: { grid: { display: false }, ticks: { font: { size: 10 } } },
          y: { grid: { color: '#f1f5f9' },
               ticks: { font: { size: 10 }, callback: v => fmt(v) } }
        }
      }
    });
    

    // ── Alertes stock ─────────────────────────────────────────
    const ap = document.getElementById('alertesPanel');
    ap.innerHTML = (d.alertes_stock || []).length === 0
      ? '<p style="color:var(--green);text-align:center;font-size:13px;padding:16px">✅ Tous les stocks suffisants</p>'
      : (d.alertes_stock || []).map(p => {
          const pct = Math.min(100, p.stock_minimum > 0
            ? (p.stock_actuel / p.stock_minimum * 100) : 0);
          return `<div class="stock-alert-item">
            <div>
              <div style="font-size:13px;font-weight:600">${p.nom}</div>
              <div style="font-size:11px;color:var(--muted)">
                ${p.stock_actuel} ${p.unite} / min ${p.stock_minimum}
              </div>
            </div>
            <div class="stock-bar-wrap">
              <div class="stock-bar" style="width:${pct}%"></div>
            </div>
          </div>`;
        }).join('');

    // ── Top 5 ─────────────────────────────────────────────────
    document.getElementById('top5Panel').innerHTML = `
      <table class="dt">
        <thead><tr><th>#</th><th>Produit</th><th>Qté</th><th>CA</th></tr></thead>
        <tbody>
          ${(d.top5_produits || []).map((p, i) => `
            <tr>
              <td>${i + 1}</td>
              <td><strong>${p.nom}</strong></td>
              <td>${parseFloat(p.qte_totale).toFixed(2)}</td>
              <td style="font-weight:700;color:var(--ocean)">
                ${fmt(p.ca_total)} FCFA
              </td>
            </tr>`).join('') ||
            '<tr><td colspan="4" style="text-align:center;color:var(--muted);padding:16px">Aucune vente ce mois</td></tr>'}
        </tbody>
      </table>`;

    // ── Dernières ventes ──────────────────────────────────────
    document.getElementById('dernieresVentesPanel').innerHTML = `
      <table class="dt">
        <thead><tr><th>Facture</th><th>Total</th><th>Mode</th><th>Vendeur</th></tr></thead>
        <tbody>
          ${(d.dernieres_ventes || []).map(v => `
            <tr>
              <td style="font-family:monospace;font-size:11px">${v.numero_facture}</td>
              <td style="font-weight:700">${fmt(v.total_ttc)}</td>
              <td><span class="badge info">
                ${v.mode_paiement.replace('_', ' ')}
              </span></td>
              <td>${v.vendeur}</td>
            </tr>`).join('') ||
            '<tr><td colspan="4" style="text-align:center;color:var(--muted);padding:16px">Aucune vente aujourd\'hui</td></tr>'}
        </tbody>
      </table>`;

  } catch(e) {
    console.error('loadDashboard error:', e);
    showToast('error', '❌ Erreur chargement dashboard');
  }
}
  

// ================================================================
//  VENTES — CRUD COMPLET
// ================================================================
//let allProduits = [], cart = [], venteHistorique = [];
//let selectedModePaiement = 'especes';

// ── Chargement produits ───────────────────────────────────────
async function loadProduitsVente() {
  try {
    const res  = await fetch(`${API}/produits/index.php`);
    const data = await res.json();
    allProduits = data.data?.produits || [];

    // Remplir filtre catégories
    const cats = [...new Map(
      allProduits.filter(p => p.categorie_nom)
                 .map(p => [p.categorie_id, p.categorie_nom])
    ).entries()];
    const sel = document.getElementById('filterCategorie');
    sel.innerHTML = '<option value="">Toutes catégories</option>' +
      cats.map(([id, nom]) => `<option value="${id}">${nom}</option>`).join('');

    renderProduits(allProduits);

  } catch(e) {
    showToast('error', '❌ Erreur chargement produits');
  }
}

function filtrerProduits() {
  const q   = document.getElementById('searchProduit').value.toLowerCase();
  const cat = document.getElementById('filterCategorie').value;
  const filtered = allProduits.filter(p => {
    const matchQ   = !q   || p.nom.toLowerCase().includes(q);
    const matchCat = !cat || p.categorie_id == cat;
    return matchQ && matchCat;
  });
  renderProduits(filtered);
}

function renderProduits(list) {
  if (!list.length) {
    document.getElementById('produitsList').innerHTML =
      '<p style="text-align:center;color:var(--muted);padding:30px">Aucun produit trouvé</p>';
    return;
  }
  document.getElementById('produitsList').innerHTML = list.map(p => {
    const rupture = parseFloat(p.stock_actuel) <= 0;
    const alerte  = !rupture && parseFloat(p.stock_actuel) <= parseFloat(p.stock_minimum);
    return `
      <div style="display:flex;align-items:center;justify-content:space-between;
                  padding:10px 0;border-bottom:1px solid #f1f5f9;
                  ${rupture ? 'opacity:0.45;pointer-events:none' : ''}">
        <div>
          <div style="font-weight:600;font-size:13px">
            ${p.nom}
            ${alerte  ? '<span style="font-size:10px;background:#fef3c7;color:#92400e;padding:1px 6px;border-radius:10px;margin-left:4px">⚠️ Stock faible</span>' : ''}
            ${rupture ? '<span style="font-size:10px;background:#fee2e2;color:#991b1b;padding:1px 6px;border-radius:10px;margin-left:4px">Rupture</span>' : ''}
          </div>
          <div style="font-size:11px;color:var(--muted)">
            <span style="font-family:monospace;font-weight:600;color:var(--ocean)">${fmt(p.prix_vente)} FCFA</span>
            / ${p.unite} · Stock : <strong>${p.stock_actuel}</strong>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:6px">
          <input type="number" id="qty_${p.id}" min="0.01" step="0.01"
                 max="${p.stock_actuel}" value="1"
                 style="width:62px;padding:5px;border:1.5px solid var(--border);
                        border-radius:6px;font-family:inherit;font-size:13px;text-align:center"
                 onclick="e=>e.stopPropagation()">
          <button class="btn btn-sm btn-primary" onclick="addToCart(${p.id})">+ Ajouter</button>
        </div>
      </div>`;
  }).join('');
}

// ── Panier ────────────────────────────────────────────────────
function addToCart(pid) {
  const p   = allProduits.find(x => x.id == pid);
  const qty = parseFloat(document.getElementById('qty_' + pid)?.value || 1);
  if (!p || qty <= 0) return;
  if (qty > parseFloat(p.stock_actuel)) {
    showToast('warning', `⚠️ Stock insuffisant (${p.stock_actuel} ${p.unite} disponibles)`);
    return;
  }
  const ex = cart.find(c => c.produit_id == pid);
  if (ex) {
    const newQty = ex.quantite + qty;
    if (newQty > parseFloat(p.stock_actuel)) {
      showToast('warning', `⚠️ Stock insuffisant`); return;
    }
    ex.quantite = newQty;
  } else {
    cart.push({ produit_id: p.id, nom: p.nom, prix_unitaire: parseFloat(p.prix_vente), quantite: qty, unite: p.unite });
  }
  renderCart();
  showToast('success', `+ ${p.nom} (×${qty})`);
}

function removeFromCart(i) { cart.splice(i, 1); renderCart(); }

function clearCart() {
  cart = [];
  renderCart();
  document.getElementById('montantRecu').value = '';
  document.getElementById('monnaieInfo').textContent = '';
}

function renderCart() {
  const count = cart.reduce((s, c) => s + c.quantite, 0);
  document.getElementById('cartCount').textContent = cart.length;
  document.getElementById('btnViderPanier').style.display = cart.length ? 'inline-flex' : 'none';

  if (!cart.length) {
    document.getElementById('cartItems').innerHTML =
      '<p style="color:var(--muted);font-size:13px;text-align:center;padding:20px 0">Aucun article</p>';
    updateCartTotal();
    return;
  }

  document.getElementById('cartItems').innerHTML = cart.map((c, i) => `
    <div class="cart-item">
      <div style="flex:1">
        <div style="font-weight:600;font-size:13px">${c.nom}</div>
        <div style="display:flex;align-items:center;gap:6px;margin-top:3px">
          <input type="number" value="${c.quantite}" min="0.01" step="0.01"
                 style="width:58px;padding:3px 5px;border:1.5px solid var(--border);
                        border-radius:5px;font-size:12px;text-align:center"
                 onchange="updateQtyCart(${i}, this.value)">
          <span style="font-size:11px;color:var(--muted)">${c.unite} × ${fmt(c.prix_unitaire)} FCFA</span>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:8px">
        <span style="font-weight:700;font-family:monospace;font-size:13px">
          ${fmt(c.quantite * c.prix_unitaire)}
        </span>
        <button onclick="removeFromCart(${i})"
                style="background:none;border:none;cursor:pointer;color:var(--red);font-size:16px;padding:2px">✕</button>
      </div>
    </div>
  `).join('');

  updateCartTotal();
}

function updateQtyCart(i, val) {
  const qty = parseFloat(val);
  if (qty <= 0 || isNaN(qty)) { removeFromCart(i); return; }
  cart[i].quantite = qty;
  updateCartTotal();
}

function updateCartTotal() {
  const remise = parseFloat(document.getElementById('remisePct').value) || 0;
  const st     = cart.reduce((s, c) => s + c.quantite * c.prix_unitaire, 0);
  const total  = st * (1 - remise / 100);

  document.getElementById('cartTotal').textContent = `Total : ${fmt(total)} FCFA`;

  const ri = document.getElementById('cartRemiseInfo');
  if (remise > 0) {
    ri.style.display = 'block';
    ri.textContent   = `Remise ${remise}% : -${fmt(st - total)} FCFA (avant : ${fmt(st)} FCFA)`;
  } else {
    ri.style.display = 'none';
  }
  calcMonnaie();
}

function syncRemise(val) {
  document.getElementById('remisePct').value  = val;
  document.getElementById('remiseRange').value = val;
  updateCartTotal();
}

function calcMonnaie() {
  const recu  = parseFloat(document.getElementById('montantRecu').value) || 0;
  const remise= parseFloat(document.getElementById('remisePct').value) || 0;
  const total = cart.reduce((s,c) => s + c.quantite * c.prix_unitaire, 0) * (1 - remise / 100);
  const info  = document.getElementById('monnaieInfo');
  if (recu > 0 && total > 0) {
    const monnaie = recu - total;
    info.textContent = monnaie >= 0
      ? `✅ Monnaie à rendre : ${fmt(monnaie)} FCFA`
      : `❌ Montant insuffisant : manque ${fmt(-monnaie)} FCFA`;
    info.style.color = monnaie >= 0 ? 'var(--green)' : 'var(--red)';
  } else {
    info.textContent = '';
  }
}

// Modes paiement
document.getElementById('modesPaiement').addEventListener('click', e => {
  const btn = e.target.closest('.mode-btn');
  if (!btn) return;
  document.querySelectorAll('.mode-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  selectedModePaiement = btn.dataset.mode;
  document.getElementById('modePaiement').value = selectedModePaiement;
  document.getElementById('montantRecuGroup').style.display =
    selectedModePaiement === 'especes' ? 'block' : 'none';
});

// ── Valider vente ─────────────────────────────────────────────
async function validerVente() {
  if (!cart.length) { showToast('warning', '⚠️ Ajoutez des articles au panier'); return; }

  const remise = parseFloat(document.getElementById('remisePct').value) || 0;
  const total  = cart.reduce((s,c) => s + c.quantite * c.prix_unitaire, 0) * (1 - remise / 100);

  // Vérif montant reçu si espèces
  if (selectedModePaiement === 'especes') {
    const recu = parseFloat(document.getElementById('montantRecu').value) || 0;
    if (recu > 0 && recu < total) {
      showToast('warning', '⚠️ Montant reçu insuffisant');
      document.getElementById('montantRecu').focus();
      return;
    }
  }

  const btn = document.getElementById('btnValiderVente');
  btn.disabled = true;
  btn.textContent = '⏳ Enregistrement...';

  const body = {
    articles       : cart,
    client_nom     : document.getElementById('clientNom').value.trim(),
    mode_paiement  : selectedModePaiement,
    remise         : remise,
    montant_recu   : parseFloat(document.getElementById('montantRecu').value) || 0
  };

  try {
    const res  = await fetch(`${API}/ventes/index.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      const vid = data.data.vente_id;
      showToast('success', `✅ Vente ${data.data.numero_facture} enregistrée — ${fmt(data.data.total_ttc)} FCFA`);
      clearCart();
      document.getElementById('clientNom').value = '';
      syncRemise(0);
      document.getElementById('montantRecu').value = '';
      document.getElementById('monnaieInfo').textContent = '';
      loadProduitsVente();

      // Proposer impression
      setTimeout(() => {
        if (confirm(`Vente enregistrée !\nFacture : ${data.data.numero_facture}\nTotal : ${fmt(data.data.total_ttc)} FCFA\n\nImprimer la facture ?`))
          window.open(`${API}/ventes/facture.php?id=${vid}`, '_blank');
      }, 300);
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(e) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.textContent = '✅ Valider la vente';
  }
}

// ================================================================
//  MAGASINS — CRUD COMPLET
// ================================================================
let magasinsData = [];

async function loadMagasins() {
  try {
    const res  = await fetch(`${API}/magasins/index.php`);
    const data = await res.json();
    if (!data.success) { showToast('error', data.message); return; }

    magasinsData = data.data?.magasins || [];

    const actifs   = magasinsData.filter(m => m.actif).length;
    const totalUsers = magasinsData.reduce(
      (s, m) => s + parseInt(m.nb_utilisateurs || 0), 0);

    document.getElementById('kpiMagTotal').textContent  = magasinsData.length;
    document.getElementById('kpiMagActifs').textContent = actifs;
    document.getElementById('kpiMagUsers').textContent  = totalUsers;

    renderMagasins(magasinsData);

  } catch(e) {
    showToast('error', '❌ Erreur chargement magasins');
  }
}

function filtrerMagasins(q) {
  if (!q) { renderMagasins(magasinsData); return; }
  const ql = q.toLowerCase();
  renderMagasins(magasinsData.filter(m =>
    m.nom.toLowerCase().includes(ql) ||
    (m.ville       || '').toLowerCase().includes(ql) ||
    (m.responsable || '').toLowerCase().includes(ql)
  ));
}

function renderMagasins(list) {
  if (!list.length) {
    document.getElementById('magasinsGrille').innerHTML =
      '<p style="color:var(--muted);text-align:center;padding:40px;grid-column:1/-1">Aucun magasin</p>';
    return;
  }

  
  const MAGASIN_ACTIF = <?= $_SESSION['magasin_id'] ?? 0 ?>;
  const magasinActif = MAGASIN_ACTIF;
  document.getElementById('magasinsGrille').innerHTML = list.map(m => {
    const isCurrent = m.id == magasinActif;
    return `
      <div class="panel" style="border:${isCurrent
        ? '2px solid var(--wave)' : '1.5px solid var(--border)'}">
        <div class="panel-body">

          <!-- En-tête -->
          <div style="display:flex;justify-content:space-between;
                      align-items:flex-start;margin-bottom:14px">
            <div>
              <div style="font-size:16px;font-weight:700">
                🏪 ${m.nom}
                ${isCurrent
                  ? '<span style="font-size:10px;background:var(--foam);color:var(--ocean);padding:2px 8px;border-radius:10px;margin-left:6px;font-weight:600">Actif</span>'
                  : ''}
              </div>
              <div style="font-family:monospace;font-size:11px;
                          color:var(--wave);margin-top:3px">
                ${m.code_magasin || '—'}
              </div>
            </div>
            <span class="badge ${m.actif ? 'success' : 'danger'}">
              ${m.actif ? '✅ Actif' : '🔴 Inactif'}
            </span>
          </div>

          <!-- Infos -->
          <div style="display:grid;grid-template-columns:1fr 1fr;
                      gap:8px;margin-bottom:14px;font-size:13px">
            <div>
              <div style="font-size:10px;font-weight:700;color:var(--muted);
                          text-transform:uppercase;letter-spacing:0.6px">
                Responsable
              </div>
              <div style="margin-top:2px">${m.responsable || '—'}</div>
            </div>
            <div>
              <div style="font-size:10px;font-weight:700;color:var(--muted);
                          text-transform:uppercase;letter-spacing:0.6px">
                Ville
              </div>
              <div style="margin-top:2px">📍 ${m.ville || '—'}</div>
            </div>
            <div>
              <div style="font-size:10px;font-weight:700;color:var(--muted);
                          text-transform:uppercase;letter-spacing:0.6px">
                Téléphone
              </div>
              <div style="margin-top:2px">
                ${m.telephone
                  ? `<a href="tel:${m.telephone}"
                        style="color:var(--ocean);text-decoration:none">
                       📞 ${m.telephone}
                     </a>`
                  : '—'}
              </div>
            </div>
            <div>
              <div style="font-size:10px;font-weight:700;color:var(--muted);
                          text-transform:uppercase;letter-spacing:0.6px">
                Email
              </div>
              <div style="margin-top:2px;font-size:12px">
                ${m.email || '—'}
              </div>
            </div>
          </div>

          <!-- Stats -->
          <div style="display:flex;gap:8px;margin-bottom:14px">
            <div style="flex:1;background:var(--foam);border-radius:8px;
                        padding:8px;text-align:center">
              <div style="font-size:16px;font-weight:700;color:var(--ocean)">
                ${m.nb_utilisateurs || 0}
              </div>
              <div style="font-size:10px;color:var(--muted)">Utilisateurs</div>
            </div>
            <div style="flex:1;background:var(--foam);border-radius:8px;
                        padding:8px;text-align:center">
              <div style="font-size:16px;font-weight:700;color:var(--ocean)">
                ${m.nb_produits || 0}
              </div>
              <div style="font-size:10px;color:var(--muted)">Produits</div>
            </div>
          </div>

          <!-- Actions -->
          <div style="display:flex;gap:6px">
            <button class="btn btn-sm btn-outline" style="flex:1"
                    onclick='editMagasin(${JSON.stringify(m).replace(/'/g,"&#39;")})'>
              ✏️ Modifier
            </button>
            <button class="btn btn-sm btn-outline"
                    onclick='imprimerFicheMagasin(${JSON.stringify(m).replace(/'/g,"&#39;")})'>
              🖨️
            </button>
            ${!isCurrent && m.actif
              ? `<button class="btn btn-sm btn-danger"
                         onclick="demanderDesactivationMagasin(${m.id},'${m.nom.replace(/'/g,"\\'")}')">
                   🔴
                 </button>`
              : ''}
          </div>
        </div>
      </div>`;
  }).join('');
}

// ── Ouvrir modal nouveau ──────────────────────────────────────
function ouvrirModalMagasin() {
  document.getElementById('modalMagasinTitle').textContent = 'Nouveau magasin';
  document.getElementById('magasinId').value = '';
  document.getElementById('formMagasin').reset();
  document.getElementById('magasinActifGroup').style.display = 'none';
  document.getElementById('errMagasinNom').textContent   = '';
  document.getElementById('errMagasinEmail').textContent = '';
  openModal('modalMagasin');
  setTimeout(() => document.getElementById('magasinNom').focus(), 100);
}

// ── Édition ───────────────────────────────────────────────────
function editMagasin(m) {
  document.getElementById('modalMagasinTitle').textContent = 'Modifier le magasin';
  document.getElementById('magasinId').value      = m.id;
  document.getElementById('magasinNom').value     = m.nom          || '';
  document.getElementById('magasinResp').value    = m.responsable  || '';
  document.getElementById('magasinTel').value     = m.telephone    || '';
  document.getElementById('magasinEmail').value   = m.email        || '';
  document.getElementById('magasinVille').value   = m.ville        || '';
  document.getElementById('magasinAdresse').value = m.adresse      || '';
  document.getElementById('magasinActif').value   = m.actif ? '1' : '0';
  document.getElementById('magasinActifGroup').style.display = 'block';
  document.getElementById('errMagasinNom').textContent   = '';
  document.getElementById('errMagasinEmail').textContent = '';
  openModal('modalMagasin');
}

// ── Sauvegarde ────────────────────────────────────────────────
document.getElementById('formMagasin').addEventListener('submit', async e => {
  e.preventDefault();

  const nom   = document.getElementById('magasinNom').value.trim();
  const email = document.getElementById('magasinEmail').value.trim();
  document.getElementById('errMagasinNom').textContent   = '';
  document.getElementById('errMagasinEmail').textContent = '';

  if (!nom) {
    document.getElementById('errMagasinNom').textContent = 'Le nom est obligatoire';
    document.getElementById('magasinNom').classList.add('invalid');
    return;
  }
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    document.getElementById('errMagasinEmail').textContent = 'Email invalide';
    document.getElementById('magasinEmail').classList.add('invalid');
    return;
  }

  const btn    = document.getElementById('btnSaveMagasin');
  btn.disabled = true; btn.textContent = 'Enregistrement...';

  const fd     = new FormData(e.target);
  const body   = Object.fromEntries(fd.entries());
  const isEdit = !!body.id;

  ['responsable','telephone','email','ville','adresse'].forEach(k => {
    if (!body[k]) delete body[k];
  });
  if (isEdit) body.actif = parseInt(body.actif);

  try {
    const res  = await fetch(`${API}/magasins/index.php`, {
      method : isEdit ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body   : JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      closeModal('modalMagasin');
      e.target.reset();
      document.getElementById('magasinId').value = '';
      loadMagasins();
      showToast('success', isEdit
        ? '✅ Magasin mis à jour'
        : `✅ Magasin créé — Code : ${data.data?.code || ''}`);
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Enregistrer';
  }
});

// ── Désactivation ─────────────────────────────────────────────
function demanderDesactivationMagasin(id, nom) {
  document.getElementById('confirmDeleteMsg').textContent =
    `Désactiver le magasin "${nom}" ? Les utilisateurs liés ne pourront plus se connecter.`;
  document.getElementById('btnConfirmDelete').onclick = async () => {
    const btn = document.getElementById('btnConfirmDelete');
    btn.disabled = true; btn.textContent = 'Désactivation...';
    try {
      const res  = await fetch(`${API}/magasins/index.php`, {
        method : 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body   : JSON.stringify({ id })
      });
      const data = await res.json();
      closeModal('modalConfirmDelete');
      if (data.success) {
        showToast('success', '🔴 Magasin désactivé');
        loadMagasins();
      } else {
        showToast('error', '❌ ' + data.message);
      }
    } catch(err) {
      showToast('error', '❌ Erreur réseau');
    } finally {
      btn.disabled = false;
      btn.textContent = '🗑️ Supprimer';
      btn.onclick = confirmerSuppression;
    }
  };
  openModal('modalConfirmDelete');
}

// ── Impression fiche magasin ──────────────────────────────────
function imprimerFicheMagasin(m) {
  const win = window.open('', '_blank', 'width:680,height:520');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Fiche magasin — ${m.nom}</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:28px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:14px; margin-bottom:20px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    h1      { font-size:20px; color:#0c4a6e; margin:0 0 4px; }
    .code   { font-family:monospace; font-size:13px; color:#0ea5e9; margin-bottom:16px; }
    .grid   { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .field  { background:#f0f9ff; border-radius:8px; padding:10px; }
    .lbl    { font-size:10px; font-weight:700; color:#64748b;
              text-transform:uppercase; letter-spacing:0.8px; margin-bottom:3px; }
    .val    { font-size:14px; font-weight:500; }
    .stats  { display:flex; gap:12px; margin-top:16px; }
    .stat   { flex:1; background:#0c4a6e; color:#fff; border-radius:8px;
              padding:12px; text-align:center; }
    .stat .n { font-size:22px; font-weight:700; font-family:monospace; }
    .stat .l { font-size:10px; opacity:0.7; margin-top:3px; }
    footer  { margin-top:24px; font-size:10px; color:#94a3b8;
              text-align:center; border-top:1px solid #e2e8f0; padding-top:10px; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div class="logo">🐟 Poissonnerie Pro <span style="font-size:13px;font-weight:400;color:#64748b">— Fiche magasin</span></div>
    <div style="font-size:12px;color:#64748b">
      ${new Date().toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}
    </div>
  </div>
  <h1>🏪 ${m.nom}</h1>
  <div class="code">${m.code_magasin || '—'}</div>
  <div class="grid">
    <div class="field"><div class="lbl">Responsable</div><div class="val">${m.responsable||'—'}</div></div>
    <div class="field"><div class="lbl">Ville</div><div class="val">📍 ${m.ville||'—'}</div></div>
    <div class="field"><div class="lbl">Téléphone</div><div class="val">${m.telephone||'—'}</div></div>
    <div class="field"><div class="lbl">Email</div><div class="val">${m.email||'—'}</div></div>
    <div class="field" style="grid-column:1/-1"><div class="lbl">Adresse</div><div class="val">${m.adresse||'—'}</div></div>
  </div>
  <div class="stats">
    <div class="stat"><div class="n">${m.nb_utilisateurs||0}</div><div class="l">Utilisateurs actifs</div></div>
    <div class="stat"><div class="n">${m.nb_produits||0}</div><div class="l">Produits référencés</div></div>
    <div class="stat" style="background:${m.actif?'#166534':'#991b1b'}">
      <div class="n">${m.actif?'✅':'🔴'}</div>
      <div class="l">${m.actif?'Actif':'Inactif'}</div>
    </div>
  </div>
  <footer>Document généré par Poissonnerie Pro</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Impression liste ──────────────────────────────────────────
function imprimerListeMagasins() {
  if (!magasinsData.length) { showToast('warning', 'Aucun magasin'); return; }
  const win = window.open('', '_blank', 'width:800,height:600');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Liste magasins</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:24px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:12px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px;
              font-size:10px; text-transform:uppercase; text-align:left; }
    td      { padding:8px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f0f9ff; }
    footer  { margin-top:18px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro — Magasins</div>
      <div style="font-size:12px;color:#64748b">
        ${magasinsData.length} magasin${magasinsData.length>1?'s':''}
      </div>
    </div>
    <div style="font-size:12px;color:#64748b">${new Date().toLocaleDateString('fr-FR')}</div>
  </div>
  <table>
    <thead><tr>
      <th>Nom</th><th>Code</th><th>Responsable</th>
      <th>Ville</th><th>Tél</th><th>Utilisateurs</th><th>Statut</th>
    </tr></thead>
    <tbody>
      ${magasinsData.map(m => `<tr>
        <td><strong>${m.nom}</strong></td>
        <td style="font-family:monospace">${m.code_magasin||'—'}</td>
        <td>${m.responsable||'—'}</td>
        <td>${m.ville||'—'}</td>
        <td>${m.telephone||'—'}</td>
        <td style="text-align:center">${m.nb_utilisateurs||0}</td>
        <td>${m.actif?'✅ Actif':'🔴 Inactif'}</td>
      </tr>`).join('')}
    </tbody>
  </table>
  <footer>Généré par Poissonnerie Pro · ${new Date().toLocaleDateString('fr-FR')}</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ================================================================
//  HISTORIQUE — CRUD COMPLET
// ================================================================
//let ventesData = [];

async function loadHistorique() {
  const d1   = document.getElementById('dateDebut').value  || new Date().toISOString().substring(0,7) + '-01';
  const d2   = document.getElementById('dateFin').value    || new Date().toISOString().substring(0,10);
  const mode = document.getElementById('filterModePaiement').value;

  document.getElementById('historiqueBody').innerHTML =
    '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>';

  try {
    const res  = await fetch(`${API}/ventes/index.php?debut=${d1}&fin=${d2}&limit=500`);
    const data = await res.json();
    let ventes = data.data?.ventes || [];

    // Filtre mode paiement côté client
    if (mode) ventes = ventes.filter(v => v.mode_paiement === mode);

    ventesData = ventes;
    updateHistoriqueKpis(ventes);
    renderHistorique(ventes);

  } catch(e) {
    showToast('error', '❌ Erreur chargement historique');
  }
}

function filtrerHistorique(q) {
  if (!q) { renderHistorique(ventesData); return; }
  const ql = q.toLowerCase();
  renderHistorique(ventesData.filter(v =>
    v.numero_facture.toLowerCase().includes(ql) ||
    (v.client_nom || '').toLowerCase().includes(ql) ||
    (v.vendeur_nom|| '').toLowerCase().includes(ql)
  ));
}

function updateHistoriqueKpis(ventes) {
  const ca    = ventes.reduce((s, v) => s + parseFloat(v.total_ttc), 0);
  const max   = ventes.length ? Math.max(...ventes.map(v => parseFloat(v.total_ttc))) : 0;
  const moy   = ventes.length ? ca / ventes.length : 0;
  document.getElementById('histCa').textContent    = fmt(ca);
  document.getElementById('histNb').textContent    = ventes.length;
  document.getElementById('histMoyen').textContent = fmt(moy);
  document.getElementById('histMax').textContent   = fmt(max);
  document.getElementById('histCount').textContent = `— ${ventes.length} vente${ventes.length > 1 ? 's' : ''}`;
}

function renderHistorique(ventes) {
  if (!ventes.length) {
    document.getElementById('historiqueBody').innerHTML =
      '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:30px">Aucune vente sur cette période</td></tr>';
    return;
  }

  const modeLabels = { especes:'💵 Espèces', mobile_money:'📱 Mobile Money', carte:'💳 Carte', cheque:'📄 Chèque' };

  document.getElementById('historiqueBody').innerHTML = ventes.map(v => `
    <tr>
      <td style="font-family:monospace;font-size:11px;font-weight:600">${v.numero_facture}</td>
      <td style="font-size:12px">${new Date(v.date_vente).toLocaleString('fr-FR',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'})}</td>
      <td>${v.client_nom || '<span style="color:var(--muted)">—</span>'}</td>
      <td style="text-align:center">${v.nb_articles}</td>
      <td style="font-weight:700;font-family:monospace">${fmt(v.total_ttc)} <span style="font-weight:400;color:var(--muted);font-size:11px">FCFA</span></td>
      <td><span class="badge info">${modeLabels[v.mode_paiement] || v.mode_paiement}</span></td>
      <td style="font-size:12px">${v.vendeur_nom}</td>
      <td>
        <div class="action-btns">
          <button class="btn btn-sm btn-outline" title="Imprimer facture"
                  onclick="window.open('${API}/ventes/facture.php?id=${v.id}','_blank')">🧾</button>
          <button class="btn btn-sm btn-outline" title="Imprimer reçu thermique"
                  onclick="imprimerRecuThermique(${v.id},'${v.numero_facture}',${v.total_ttc},'${v.mode_paiement}','${v.client_nom||''}')">🖨️</button>
          <button class="btn btn-sm btn-danger" title="Annuler la vente"
                  onclick="demanderAnnulationVente(${v.id},'${v.numero_facture}',${v.total_ttc})">✕</button>
        </div>
      </td>
    </tr>
  `).join('');
}

// ── Annulation vente avec confirmation ────────────────────────
//let venteAnnulerId = null;

function demanderAnnulationVente(id, num, total) {
  venteAnnulerId = id;
  document.getElementById('confirmDeleteMsg').textContent =
    `Annuler la vente ${num} (${fmt(total)} FCFA) ? Le stock sera remis à jour.`;
  document.getElementById('btnConfirmDelete').onclick = confirmerAnnulationVente;
  openModal('modalConfirmDelete');
}

async function confirmerAnnulationVente() {
  if (!venteAnnulerId) return;
  const btn = document.getElementById('btnConfirmDelete');
  btn.disabled = true; btn.textContent = 'Annulation...';

  try {
    const res  = await fetch(`${API}/ventes/index.php`, {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: venteAnnulerId })
    });
    const data = await res.json();
    closeModal('modalConfirmDelete');
    if (data.success) {
      showToast('success', '✅ Vente annulée — stock restauré');
      loadHistorique();
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(e) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    venteAnnulerId = null;
    btn.disabled = false;
    btn.textContent = '🗑️ Supprimer';
    btn.onclick = confirmerSuppression;
  }
}

// ── Reçu thermique (impression format caisse) ─────────────────
function imprimerRecuThermique(id, num, total, mode, client) {
  const modeLabel = { especes:'Espèces', mobile_money:'Mobile Money', carte:'Carte', cheque:'Chèque' };
  const win = window.open('', '_blank', 'width=380,height=600');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8">
  <title>Reçu ${num}</title>
  <style>
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Courier New',monospace; font-size:12px;
           width:302px; margin:0 auto; padding:12px; }
    .center { text-align:center; }
    .bold   { font-weight:700; }
    .sep    { border-top:1px dashed #000; margin:8px 0; }
    .row    { display:flex; justify-content:space-between; padding:2px 0; }
    .logo   { font-size:16px; font-weight:700; margin-bottom:2px; }
    .total-row { font-size:15px; font-weight:700; border-top:2px solid #000;
                 padding-top:6px; margin-top:4px; }
    @media print { @page { margin:0; width:80mm; } }
  </style>
</head><body>
  <div class="center">
    <div class="logo">🐟 POISSONNERIE PRO</div>
    <div style="font-size:10px;margin-bottom:4px">${new Date().toLocaleString('fr-FR')}</div>
    <div class="sep"></div>
    <div class="bold" style="font-size:11px">FACTURE N° ${num}</div>
    ${client ? `<div style="font-size:10px">Client : ${client}</div>` : ''}
    <div class="sep"></div>
  </div>
  <div class="row total-row">
    <span>TOTAL</span>
    <span>${fmt(total)} FCFA</span>
  </div>
  <div class="row" style="font-size:11px;margin-top:4px">
    <span>Paiement</span>
    <span>${modeLabel[mode] || mode}</span>
  </div>
  <div class="sep"></div>
  <div class="center" style="font-size:10px;margin-top:6px">
    Merci pour votre achat !<br>À bientôt 🐟
  </div>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Impression liste historique ───────────────────────────────
function imprimerHistorique() {
  if (!ventesData.length) { showToast('warning', 'Aucune vente à imprimer'); return; }
  const d1  = document.getElementById('dateDebut').value;
  const d2  = document.getElementById('dateFin').value;
  const ca  = ventesData.reduce((s,v) => s + parseFloat(v.total_ttc), 0);
  const win = window.open('', '_blank', 'width:900,height:700');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Historique ventes</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:24px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:12px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px; text-align:left;
              font-size:10px; text-transform:uppercase; }
    td      { padding:7px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f0f9ff; }
    .total  { margin-top:14px; text-align:right; font-size:13px; font-weight:700; }
    footer  { margin-top:20px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro — Historique des ventes</div>
      <div style="font-size:12px;color:#64748b">Période : ${d1} → ${d2}</div>
    </div>
    <div style="font-size:12px;color:#64748b">${new Date().toLocaleDateString('fr-FR')}</div>
  </div>
  <table>
    <thead><tr>
      <th>Facture</th><th>Date</th><th>Client</th>
      <th>Articles</th><th>Total</th><th>Paiement</th><th>Vendeur</th>
    </tr></thead>
    <tbody>
      ${ventesData.map(v=>`<tr>
        <td style="font-family:monospace">${v.numero_facture}</td>
        <td>${new Date(v.date_vente).toLocaleDateString('fr-FR')}</td>
        <td>${v.client_nom||'—'}</td>
        <td style="text-align:center">${v.nb_articles}</td>
        <td style="font-family:monospace;font-weight:700;text-align:right">${fmt(v.total_ttc)} FCFA</td>
        <td>${v.mode_paiement.replace('_',' ')}</td>
        <td>${v.vendeur_nom}</td>
      </tr>`).join('')}
    </tbody>
  </table>
  <div class="total">
    ${ventesData.length} vente${ventesData.length>1?'s':''} · CA total :
    ${Math.round(ca).toLocaleString('fr-FR')} FCFA
  </div>
  <footer>Généré par Poissonnerie Pro</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ================================================================
//  PRODUITS — CRUD COMPLET
// ================================================================
//let allProduitsData = [], produitVue = 'liste';

async function loadProduits(q = '') {
  const search  = q || document.getElementById('searchProduitCat')?.value || '';
  const catId   = document.getElementById('filterCatProduits')?.value   || '';
  const statut  = document.getElementById('filterStatutProduit')?.value || '';

  try {
    const res  = await fetch(`${API}/produits/index.php?q=${encodeURIComponent(search)}`);
    const data = await res.json();
    let produits = data.data?.produits || [];

    // Charger catégories dans les filtres
    const cats = [...new Map(
      produits.filter(p => p.categorie_nom)
              .map(p => [p.categorie_id, { nom: p.categorie_nom, couleur: p.couleur }])
    ).entries()];

    const selFilter = document.getElementById('filterCatProduits');
    const selModal  = document.getElementById('selectCat');
    if (selFilter && selFilter.options.length <= 1) {
      cats.forEach(([id, c]) => {
        selFilter.innerHTML += `<option value="${id}">${c.nom}</option>`;
        selModal.innerHTML  += `<option value="${id}">${c.nom}</option>`;
      });
    }

    // Calcul statut
    const withStatut = produits.map(p => {
      const pct = p.stock_minimum > 0 ? p.stock_actuel / p.stock_minimum : 1;
      p._statut = pct <= 0 ? 'RUPTURE' : pct <= 1 ? 'ALERTE' : 'OK';
      return p;
    });

    // KPIs
    const nbOk      = withStatut.filter(p => p._statut === 'OK').length;
    const nbAlerte  = withStatut.filter(p => p._statut === 'ALERTE').length;
    const nbRupture = withStatut.filter(p => p._statut === 'RUPTURE').length;
    document.getElementById('kpiProdTotal').textContent   = withStatut.length;
    document.getElementById('kpiProdOk').textContent      = nbOk;
    document.getElementById('kpiProdAlerte').textContent  = nbAlerte;
    document.getElementById('kpiProdRupture').textContent = nbRupture;

    // Filtres côté client
    let filtered = withStatut;
    if (catId)  filtered = filtered.filter(p => p.categorie_id == catId);
    if (statut) filtered = filtered.filter(p => p._statut === statut);

    allProduitsData = filtered;
    document.getElementById('produitsCount').textContent =
      `— ${filtered.length} produit${filtered.length > 1 ? 's' : ''}`;

    produitVue === 'liste' ? renderProduitsListe(filtered) : renderProduitsGrille(filtered);

  } catch(e) {
    showToast('error', '❌ Erreur chargement produits');
  }
}

// ── Vue liste ─────────────────────────────────────────────────
function renderProduitsListe(list) {
  const badgeClass = s => s === 'RUPTURE' ? 'danger' : s === 'ALERTE' ? 'warning' : 'success';

  document.getElementById('produitsBody').innerHTML = list.length === 0
    ? '<tr><td colspan="10" style="text-align:center;color:var(--muted);padding:30px">Aucun produit</td></tr>'
    : list.map(p => {
        const marge    = p.prix_achat > 0
          ? Math.round((p.prix_vente - p.prix_achat) / p.prix_achat * 100) : null;
        const margeTxt = marge !== null
          ? `<span style="color:${marge>=0?'var(--green)':'var(--red)'};font-weight:600">${marge >= 0 ? '+' : ''}${marge}%</span>`
          : '<span style="color:var(--muted)">—</span>';

        return `<tr>
          <td style="font-family:monospace;font-size:11px">${p.code_produit || '—'}</td>
          <td><strong>${p.nom}</strong>${p.description ? `<div style="font-size:10px;color:var(--muted)">${p.description}</div>` : ''}</td>
          <td>${p.categorie_nom
            ? `<span class="badge" style="background:${p.couleur}22;color:${p.couleur}">${p.categorie_nom}</span>`
            : '—'}</td>
          <td style="font-family:monospace">${p.prix_achat > 0 ? fmt(p.prix_achat) + ' FCFA' : '—'}</td>
          <td style="font-family:monospace;font-weight:600">${fmt(p.prix_vente)} FCFA</td>
          <td>${margeTxt}</td>
          <td style="font-family:monospace">
            <span style="font-weight:600">${p.stock_actuel}</span> ${p.unite}
          </td>
          <td style="font-family:monospace;color:var(--muted)">${p.stock_minimum} ${p.unite}</td>
          <td><span class="badge ${badgeClass(p._statut)}">${p._statut}</span></td>
          <td>
            <div class="action-btns">
              <button class="btn btn-sm btn-outline" title="Modifier"
                      onclick='editProduit(${JSON.stringify(p).replace(/'/g,"&#39;")})'>✏️</button>
              <button class="btn btn-sm btn-outline" title="Corriger stock"
                      onclick="ouvrirCorrectionStock(${p.id},'${p.nom.replace(/'/g,"\\'")}',${p.stock_actuel})">🔧</button>
              <button class="btn btn-sm btn-outline" title="Imprimer fiche"
                      onclick='imprimerFicheProduit(${JSON.stringify(p).replace(/'/g,"&#39;")})'>🖨️</button>
              <button class="btn btn-sm btn-danger" title="Supprimer"
                      onclick="demanderSuppressionProduit(${p.id},'${p.nom.replace(/'/g,"\\'")}')">🗑️</button>
            </div>
          </td>
        </tr>`;
      }).join('');
}

// ── Vue grille ────────────────────────────────────────────────
function renderProduitsGrille(list) {
  const badgeColor = s => s==='RUPTURE'?'var(--red)':s==='ALERTE'?'var(--amber)':'var(--green)';
  document.getElementById('produitsGrille').innerHTML = list.length === 0
    ? '<p style="color:var(--muted);text-align:center;padding:30px;grid-column:1/-1">Aucun produit</p>'
    : list.map(p => `
        <div class="produit-card" onclick='editProduit(${JSON.stringify(p).replace(/'/g,"&#39;")})'>
          <div class="stat-badge" style="background:${badgeColor(p._statut)}22;color:${badgeColor(p._statut)}">
            ${p._statut}
          </div>
          <div style="font-size:11px;color:var(--muted);font-family:monospace;margin-bottom:4px">
            ${p.code_produit || '—'}
          </div>
          <div style="font-weight:700;font-size:14px;margin-bottom:8px">${p.nom}</div>
          <div style="font-size:18px;font-weight:700;font-family:monospace;color:var(--ocean);margin-bottom:4px">
            ${fmt(p.prix_vente)} <span style="font-size:11px;font-weight:400;color:var(--muted)">FCFA</span>
          </div>
          <div style="font-size:12px;color:var(--muted)">
            Stock : <strong style="color:${p._statut!=='OK'?'var(--red)':'var(--text)'}">${p.stock_actuel}</strong> ${p.unite}
          </div>
          <div style="display:flex;gap:5px;margin-top:10px" onclick="event.stopPropagation()">
            <button class="btn btn-sm btn-outline" style="flex:1"
                    onclick="ouvrirCorrectionStock(${p.id},'${p.nom.replace(/'/g,"\\'")}',${p.stock_actuel})">🔧 Stock</button>
            <button class="btn btn-sm btn-danger"
                    onclick="demanderSuppressionProduit(${p.id},'${p.nom.replace(/'/g,"\\'")}')">🗑️</button>
          </div>
        </div>`
      ).join('');
}

// ── Switcher vue ──────────────────────────────────────────────
function setProduitVue(vue) {
  produitVue = vue;
  document.getElementById('vueListeProduits').style.display  = vue === 'liste'  ? 'block' : 'none';
  document.getElementById('vueGrilleProduits').style.display = vue === 'grille' ? 'block' : 'none';
  document.getElementById('btnVueListe').style.background  = vue === 'liste'  ? 'var(--foam)' : '';
  document.getElementById('btnVueGrille').style.background = vue === 'grille' ? 'var(--foam)' : '';
  renderProduitsListe(allProduitsData);
  renderProduitsGrille(allProduitsData);
}

// ── Onglets modal ─────────────────────────────────────────────
function switchTab(tab) {
  ['tabInfos','tabPrix'].forEach(t => {
    document.getElementById(t).style.display = t === tab ? 'block' : 'none';
  });
  document.querySelectorAll('.tab-btn').forEach((b, i) => {
    b.classList.toggle('active', (i === 0 && tab === 'tabInfos') || (i === 1 && tab === 'tabPrix'));
  });
}

// ── Ouvrir modal nouveau ──────────────────────────────────────
function ouvrirModalProduit() {
  document.getElementById('modalProduitTitle').textContent = 'Nouveau produit';
  document.getElementById('produitId').value = '';
  document.getElementById('formProduit').reset();
  document.getElementById('margeInfo').style.display = 'none';
  clearProduitErrors();
  switchTab('tabInfos');
  openModal('modalProduit');
  setTimeout(() => document.getElementById('produitNom').focus(), 100);
}

// ── Édition ───────────────────────────────────────────────────
function editProduit(p) {
  document.getElementById('modalProduitTitle').textContent = 'Modifier le produit';
  document.getElementById('produitId').value        = p.id;
  document.getElementById('produitNom').value       = p.nom           || '';
  document.getElementById('produitCode').value      = p.code_produit  || '';
  document.getElementById('produitUnite').value     = p.unite         || 'kg';
  document.getElementById('produitDesc').value      = p.description   || '';
  document.getElementById('produitPrixAchat').value = p.prix_achat    || 0;
  document.getElementById('produitPrixVente').value = p.prix_vente    || 0;
  document.getElementById('produitStock').value     = p.stock_actuel  || 0;
  document.getElementById('produitSeuil').value     = p.stock_minimum || 0;
  if (p.categorie_id) document.getElementById('selectCat').value = p.categorie_id;
  clearProduitErrors();
  calcMarge();
  switchTab('tabInfos');
  openModal('modalProduit');
}

// ── Générateur de code ────────────────────────────────────────
function genererCode() {
  const prefix = 'POIS';
  const rand   = Math.random().toString(36).substring(2,6).toUpperCase();
  document.getElementById('produitCode').value = `${prefix}-${rand}`;
}

// ── Calcul marge ──────────────────────────────────────────────
function calcMarge() {
  const achat  = parseFloat(document.getElementById('produitPrixAchat').value) || 0;
  const vente  = parseFloat(document.getElementById('produitPrixVente').value) || 0;
  const info   = document.getElementById('margeInfo');
  if (achat > 0 && vente > 0) {
    const marge    = vente - achat;
    const pct      = Math.round(marge / achat * 100);
    info.style.display = 'block';
    document.getElementById('margeTxt').innerHTML =
      `Marge : <strong style="color:${marge>=0?'var(--green)':'var(--red)'}">${fmt(marge)} FCFA (${pct >= 0 ? '+' : ''}${pct}%)</strong>
       &nbsp;·&nbsp; Prix revient : <strong>${fmt(achat)} FCFA</strong>`;
  } else {
    info.style.display = 'none';
  }
}

// ── Motif correction stock ────────────────────────────────────
function toggleMotifAutre() {
  const val = document.getElementById('motifSelect').value;
  document.getElementById('motifAutreGroup').style.display = val === 'autre' ? 'block' : 'none';
}

// ── Validation ────────────────────────────────────────────────
function clearProduitErrors() {
  document.querySelectorAll('#formProduit .field-error').forEach(el => el.textContent = '');
  document.querySelectorAll('#formProduit .form-control').forEach(el => el.classList.remove('invalid','valid'));
}

function validerProduit() {
  let ok = true;
  const nom   = document.getElementById('produitNom').value.trim();
  const prix  = parseFloat(document.getElementById('produitPrixVente').value);

  if (!nom) {
    document.getElementById('errProduitNom').textContent = 'Le nom est obligatoire';
    document.getElementById('produitNom').classList.add('invalid');
    switchTab('tabInfos');
    ok = false;
  }
  if (!prix || prix <= 0) {
    document.getElementById('errProduitPrix').textContent = 'Le prix de vente est obligatoire';
    document.getElementById('produitPrixVente').classList.add('invalid');
    if (ok) switchTab('tabPrix'); // aller sur l'onglet Prix si pas d'erreur sur nom
    ok = false;
  }
  return ok;
}

// ── Sauvegarde ────────────────────────────────────────────────
document.getElementById('formProduit').addEventListener('submit', async e => {
  e.preventDefault();
  clearProduitErrors();
  if (!validerProduit()) return;

  const btn = document.getElementById('btnSaveProduit');
  btn.disabled = true; btn.textContent = 'Enregistrement...';

  const fd     = new FormData(e.target);
  const body   = Object.fromEntries(fd.entries());
  const isEdit = !!body.id;

  try {
    const res  = await fetch(`${API}/produits/index.php`, {
      method: isEdit ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      closeModal('modalProduit');
      e.target.reset();
      document.getElementById('produitId').value = '';
      document.getElementById('modalProduitTitle').textContent = 'Nouveau produit';
      loadProduits();
      showToast('success', isEdit ? '✅ Produit mis à jour' : '✅ Produit créé');
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Enregistrer';
  }
});

// ── Correction stock ──────────────────────────────────────────
function ouvrirCorrectionStock(id, nom, stock) {
  document.getElementById('stockProduitId').value = id;
  document.getElementById('stockProduitNom').innerHTML =
    `<strong>${nom}</strong><br>Stock actuel : <strong style="color:var(--ocean)">${stock}</strong>`;
  document.getElementById('nouvelleQty').value = stock;
  document.getElementById('motifSelect').value = 'Inventaire physique';
  document.getElementById('motifAutreGroup').style.display = 'none';
  openModal('modalStock');
  setTimeout(() => document.getElementById('nouvelleQty').focus(), 100);
}

document.getElementById('formStock').addEventListener('submit', async e => {
  e.preventDefault();
  const motifSel = document.getElementById('motifSelect').value;
  const motif    = motifSel === 'autre'
    ? document.getElementById('motifAutre').value.trim() || 'Correction manuelle'
    : motifSel;

  const body = {
    produit_id        : parseInt(document.getElementById('stockProduitId').value),
    nouvelle_quantite : parseFloat(document.getElementById('nouvelleQty').value),
    motif
  };

  try {
    const res  = await fetch(`${API}/stock/correction.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();
    if (data.success) {
      closeModal('modalStock');
      loadProduits();
      showToast('success', '✅ ' + data.message);
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  }
});

// ── Suppression produit ───────────────────────────────────────
//let produitASupprimer = null;

function demanderSuppressionProduit(id, nom) {
  produitASupprimer = id;
  document.getElementById('confirmDeleteMsg').textContent =
    `Supprimer le produit "${nom}" ? Les ventes et mouvements liés seront conservés.`;
  document.getElementById('btnConfirmDelete').onclick = confirmerSuppressionProduit;
  openModal('modalConfirmDelete');
}

async function confirmerSuppressionProduit() {
  if (!produitASupprimer) return;
  const btn = document.getElementById('btnConfirmDelete');
  btn.disabled = true; btn.textContent = 'Suppression...';

  try {
    const res  = await fetch(`${API}/produits/index.php`, {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: produitASupprimer })
    });
    const data = await res.json();
    closeModal('modalConfirmDelete');
    if (data.success) {
      showToast('success', '🗑️ Produit supprimé');
      loadProduits();
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    produitASupprimer = null;
    btn.disabled = false;
    btn.textContent = '🗑️ Supprimer';
    btn.onclick = confirmerSuppression;
  }
}

// ── Impression fiche produit ──────────────────────────────────
function imprimerFicheProduit(p) {
  const marge = p.prix_achat > 0
    ? Math.round((p.prix_vente - p.prix_achat) / p.prix_achat * 100) : null;
  const win = window.open('', '_blank', 'width=700,height=550');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Fiche produit — ${p.nom}</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:28px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:14px; margin-bottom:20px; }
    .logo   { font-size:20px; font-weight:700; color:#0c4a6e; }
    h1      { font-size:20px; color:#0c4a6e; margin:0 0 4px; }
    .grid   { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:16px; }
    .field  { margin-bottom:12px; }
    .lbl    { font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.8px; margin-bottom:3px; }
    .val    { font-size:14px; padding:8px 10px; background:#f0f9ff; border-radius:6px; border:1px solid #e2e8f0; }
    .badge  { display:inline-block; padding:3px 12px; border-radius:20px; font-size:12px; font-weight:700; }
    .ok      { background:#dcfce7; color:#166534; }
    .alerte  { background:#fef3c7; color:#92400e; }
    .rupture { background:#fee2e2; color:#991b1b; }
    footer  { margin-top:24px; font-size:10px; color:#94a3b8; text-align:center; border-top:1px solid #e2e8f0; padding-top:10px; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro <span style="font-size:13px;font-weight:400;color:#64748b">— Fiche produit</span></div>
    </div>
    <div style="text-align:right;font-size:12px;color:#64748b">
      ${new Date().toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}
    </div>
  </div>

  <div style="display:flex;justify-content:space-between;align-items:flex-start">
    <div>
      <h1>${p.nom}</h1>
      <div style="font-size:12px;color:#64748b;font-family:monospace">${p.code_produit || 'Sans code'}</div>
    </div>
    <span class="badge ${p._statut === 'OK' ? 'ok' : p._statut === 'ALERTE' ? 'alerte' : 'rupture'}">${p._statut}</span>
  </div>

  <div class="grid">
    <div>
      <div class="field"><div class="lbl">Prix d'achat</div>
        <div class="val">${p.prix_achat > 0 ? fmt(p.prix_achat) + ' FCFA' : '—'}</div></div>
      <div class="field"><div class="lbl">Prix de vente</div>
        <div class="val" style="font-weight:700;font-size:16px">${fmt(p.prix_vente)} FCFA</div></div>
      ${marge !== null ? `<div class="field"><div class="lbl">Marge</div>
        <div class="val" style="color:${marge>=0?'#166534':'#991b1b'};font-weight:700">
          ${marge >= 0 ? '+' : ''}${marge}%
        </div></div>` : ''}
    </div>
    <div>
      <div class="field"><div class="lbl">Stock actuel</div>
        <div class="val" style="font-weight:700">${p.stock_actuel} ${p.unite}</div></div>
      <div class="field"><div class="lbl">Seuil d'alerte</div>
        <div class="val">${p.stock_minimum} ${p.unite}</div></div>
      <div class="field"><div class="lbl">Catégorie</div>
        <div class="val">${p.categorie_nom || '—'}</div></div>
    </div>
  </div>

  ${p.description ? `<div class="field" style="margin-top:16px"><div class="lbl">Description</div>
    <div class="val">${p.description}</div></div>` : ''}

  <footer>Document généré par Poissonnerie Pro</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Catalogue complet ─────────────────────────────────────────
function imprimerCatalogueProduits() {
  const list = allProduitsData;
  if (!list.length) { showToast('warning', 'Aucun produit à imprimer'); return; }

  const win = window.open('', '_blank', 'width=950,height=700');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Catalogue produits</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:24px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:12px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px; text-align:left;
              font-size:10px; text-transform:uppercase; letter-spacing:0.5px; }
    td      { padding:7px 10px; border-bottom:1px solid #e2e8f0; vertical-align:middle; }
    tr:nth-child(even) td { background:#f0f9ff; }
    .badge  { padding:2px 8px; border-radius:10px; font-size:10px; font-weight:700; }
    .ok      { background:#dcfce7; color:#166534; }
    .alerte  { background:#fef3c7; color:#92400e; }
    .rupture { background:#fee2e2; color:#991b1b; }
    footer  { margin-top:18px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro — Catalogue produits</div>
      <div style="font-size:12px;color:#64748b">${list.length} produit${list.length>1?'s':''}</div>
    </div>
    <div style="font-size:12px;color:#64748b">${new Date().toLocaleDateString('fr-FR')}</div>
  </div>
  <table>
    <thead><tr>
      <th>Code</th><th>Produit</th><th>Catégorie</th>
      <th>Prix achat</th><th>Prix vente</th><th>Marge</th>
      <th>Stock</th><th>Seuil</th><th>Statut</th>
    </tr></thead>
    <tbody>
      ${list.map(p => {
        const marge = p.prix_achat > 0
          ? Math.round((p.prix_vente - p.prix_achat) / p.prix_achat * 100) : null;
        return `<tr>
          <td style="font-family:monospace;font-size:11px">${p.code_produit||'—'}</td>
          <td><strong>${p.nom}</strong></td>
          <td>${p.categorie_nom||'—'}</td>
          <td style="font-family:monospace;text-align:right">
            ${p.prix_achat > 0 ? fmt(p.prix_achat) + ' FCFA' : '—'}</td>
          <td style="font-family:monospace;font-weight:700;text-align:right">${fmt(p.prix_vente)} FCFA</td>
          <td style="text-align:center;font-weight:700;color:${marge!==null&&marge>=0?'#166534':'#991b1b'}">
            ${marge !== null ? (marge >= 0 ? '+' : '') + marge + '%' : '—'}</td>
          <td style="font-family:monospace;text-align:center">${p.stock_actuel} ${p.unite}</td>
          <td style="font-family:monospace;text-align:center;color:#64748b">${p.stock_minimum} ${p.unite}</td>
          <td><span class="badge ${p._statut==='OK'?'ok':p._statut==='ALERTE'?'alerte':'rupture'}">${p._statut}</span></td>
        </tr>`;
      }).join('')}
    </tbody>
  </table>
  <footer>Catalogue généré par Poissonnerie Pro · ${new Date().toLocaleDateString('fr-FR')}</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ================================================================
//  APPROVISIONNEMENTS — CRUD COMPLET
// ================================================================
//let approsData = [], approLignes = [], approDetailCourant = null;

// ── Chargement liste ──────────────────────────────────────────
async function loadAppros() {
  const d1 = document.getElementById('approDateDebut').value
    || new Date().toISOString().substring(0,7) + '-01';
  const d2 = document.getElementById('approDateFin').value
    || new Date().toISOString().substring(0,10);

  document.getElementById('approBody').innerHTML =
    '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:20px">Chargement...</td></tr>';

  try {
    const res  = await fetch(`${API}/approvisionnements/index.php?debut=${d1}&fin=${d2}`);
    const data = await res.json();
    approsData = data.data?.approvisionnements || [];

    // KPIs
    const total   = approsData.reduce((s,a) => s + parseFloat(a.total||0), 0);
    const fourns  = new Set(approsData.map(a => a.fournisseur_id).filter(Boolean)).size;
    const moyen   = approsData.length ? total / approsData.length : 0;
    document.getElementById('kpiApproTotal').textContent   = approsData.length;
    document.getElementById('kpiApproMontant').textContent = fmt(total);
    document.getElementById('kpiApproFourn').textContent   = fourns;
    document.getElementById('kpiApproMoyen').textContent   = fmt(moyen);
    document.getElementById('approCount').textContent =
      `— ${approsData.length} bon${approsData.length > 1 ? 's' : ''}`;

    renderAppros(approsData);

  } catch(e) {
    showToast('error', '❌ Erreur chargement approvisionnements');
  }
}

function filtrerAppros(q) {
  if (!q) { renderAppros(approsData); return; }
  const ql = q.toLowerCase();
  renderAppros(approsData.filter(a =>
    a.numero_bon.toLowerCase().includes(ql) ||
    (a.fournisseur_nom || '').toLowerCase().includes(ql) ||
    (a.agent_nom || '').toLowerCase().includes(ql)
  ));
}

function renderAppros(list) {
  if (!list.length) {
    document.getElementById('approBody').innerHTML =
      '<tr><td colspan="8" style="text-align:center;color:var(--muted);padding:30px">Aucun approvisionnement trouvé</td></tr>';
    return;
  }
  document.getElementById('approBody').innerHTML = list.map(a => `
    <tr>
      <td style="font-family:monospace;font-size:11px;font-weight:600">${a.numero_bon}</td>
      <td style="font-size:12px">
        ${new Date(a.date_appro).toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit',year:'numeric'})}
      </td>
      <td>
        ${a.fournisseur_nom
          ? `<strong>${a.fournisseur_nom}</strong>`
          : '<span style="color:var(--muted)">—</span>'}
      </td>
      <td style="text-align:center">
        <span class="badge info">${a.nb_articles} article${a.nb_articles>1?'s':''}</span>
      </td>
      <td style="font-family:monospace;font-weight:700">
        ${fmt(a.total)} <span style="font-weight:400;color:var(--muted);font-size:11px">FCFA</span>
      </td>
      <td style="font-size:12px">${a.agent_nom || '—'}</td>
      <td><span class="badge success">✅ Reçu</span></td>
      <td>
        <div class="action-btns">
          <button class="btn btn-sm btn-outline" title="Voir le détail"
                  onclick="voirDetailAppro(${a.id})">👁️</button>
          <button class="btn btn-sm btn-outline" title="Imprimer le bon"
                  onclick="imprimerBonApproId(${a.id})">🖨️</button>
          <button class="btn btn-sm btn-danger" title="Supprimer"
                  onclick="demanderSuppressionAppro(${a.id},'${a.numero_bon}',${a.total})">🗑️</button>
        </div>
      </td>
    </tr>
  `).join('');
}

// ── Ouvrir modal nouveau ──────────────────────────────────────
async function ouvrirModalAppro() {
  document.getElementById('modalApproTitle').textContent = 'Nouvel approvisionnement';
  document.getElementById('approId').value = '';
  document.getElementById('formAppro').reset();
  document.getElementById('approDate').value = new Date().toISOString().substring(0,10);
  approLignes = [];
  renderApproLignes();

  // Charger fournisseurs et produits dans les selects
  await Promise.all([chargerFournisseursAppro(), chargerProduitsAppro()]);
  openModal('modalAppro');
}

async function chargerFournisseursAppro() {
  const res  = await fetch(`${API}/fournisseurs/index.php`);
  const data = await res.json();
  const sel  = document.getElementById('approFournisseur');
  sel.innerHTML = '<option value="">— Aucun fournisseur —</option>' +
    (data.data?.fournisseurs || []).map(f =>
      `<option value="${f.id}">${f.nom}</option>`
    ).join('');
}

async function chargerProduitsAppro() {
  const res  = await fetch(`${API}/produits/index.php`);
  const data = await res.json();
  const sel  = document.getElementById('approProduitSel');
  sel.innerHTML = '<option value="">— Choisir un produit —</option>' +
    (data.data?.produits || []).map(p =>
      `<option value="${p.id}" data-unite="${p.unite}" data-prix="${p.prix_achat||0}">
        ${p.nom} (stock: ${p.stock_actuel} ${p.unite})
      </option>`
    ).join('');

  // Pré-remplir le prix achat quand on choisit un produit
  sel.onchange = () => {
    const opt = sel.options[sel.selectedIndex];
    const px  = parseFloat(opt.dataset.prix) || 0;
    if (px > 0) document.getElementById('approPrixUnit').value = px;
  };
}

// ── Gestion des lignes ────────────────────────────────────────
function ajouterLigneAppro() {
  const sel   = document.getElementById('approProduitSel');
  const pid   = parseInt(sel.value);
  const qty   = parseFloat(document.getElementById('approQty').value);
  const prix  = parseFloat(document.getElementById('approPrixUnit').value);
  const opt   = sel.options[sel.selectedIndex];
  const nom   = opt?.text?.split(' (')[0] || '';
  const unite = opt?.dataset?.unite || '';

  if (!pid)  { showToast('warning', '⚠️ Sélectionnez un produit');   return; }
  if (!qty || qty <= 0) { showToast('warning', '⚠️ Quantité invalide'); return; }
  if (!prix || prix < 0){ showToast('warning', '⚠️ Prix invalide');     return; }

  // Fusionner si produit déjà présent
  const ex = approLignes.find(l => l.produit_id === pid);
  if (ex) {
    ex.quantite   += qty;
    ex.prix_unitaire = prix; // mettre à jour le prix
  } else {
    approLignes.push({ produit_id: pid, nom, unite, quantite: qty, prix_unitaire: prix });
  }

  // Reset champs ajout
  sel.value = '';
  document.getElementById('approQty').value = 1;
  document.getElementById('approPrixUnit').value = '';

  renderApproLignes();
  showToast('success', `+ ${nom} ajouté au bon`);
}

function supprimerLigneAppro(i) {
  approLignes.splice(i, 1);
  renderApproLignes();
}

function updateLigneAppro(i, champ, val) {
  approLignes[i][champ] = parseFloat(val) || 0;
  renderApproLignes();
}

function renderApproLignes() {
  const tbody   = document.getElementById('approLignesBody');
  const totalBar= document.getElementById('approTotalBar');

  if (!approLignes.length) {
    tbody.innerHTML = `
      <tr id="approLignesVide">
        <td colspan="5" style="text-align:center;color:var(--muted);padding:16px;font-size:13px">
          Aucune ligne — ajoutez des produits ci-dessus
        </td>
      </tr>`;
    totalBar.style.display = 'none';
    return;
  }

  const total = approLignes.reduce((s,l) => s + l.quantite * l.prix_unitaire, 0);

  tbody.innerHTML = approLignes.map((l, i) => `
    <tr class="appro-ligne-row">
      <td><strong>${l.nom}</strong></td>
      <td>
        <input type="number" value="${l.quantite}" min="0.001" step="0.001"
               style="width:80px;padding:4px 6px;border:1.5px solid var(--border);
                      border-radius:6px;font-size:12px;text-align:center"
               onchange="updateLigneAppro(${i},'quantite',this.value)">
        <span style="font-size:11px;color:var(--muted);margin-left:4px">${l.unite}</span>
      </td>
      <td>
        <input type="number" value="${l.prix_unitaire}" min="0" step="1"
               style="width:100px;padding:4px 6px;border:1.5px solid var(--border);
                      border-radius:6px;font-size:12px;text-align:right"
               onchange="updateLigneAppro(${i},'prix_unitaire',this.value)">
        <span style="font-size:11px;color:var(--muted);margin-left:2px">FCFA</span>
      </td>
      <td style="font-family:monospace;font-weight:700;color:var(--ocean)">
        ${fmt(l.quantite * l.prix_unitaire)} FCFA
      </td>
      <td>
        <button onclick="supprimerLigneAppro(${i})"
                style="background:none;border:none;cursor:pointer;color:var(--red);font-size:16px">✕</button>
      </td>
    </tr>
  `).join('');

  totalBar.style.display = 'flex';
  document.getElementById('approTotalTxt').textContent = `${fmt(total)} FCFA`;
}

// ── Sauvegarde ────────────────────────────────────────────────
document.getElementById('formAppro').addEventListener('submit', async e => {
  e.preventDefault();

  if (!approLignes.length) {
    showToast('warning', '⚠️ Ajoutez au moins un produit au bon');
    return;
  }

  const btn = document.getElementById('btnSaveAppro');
  btn.disabled = true; btn.textContent = '⏳ Enregistrement...';

  const body = {
    fournisseur_id         : parseInt(document.getElementById('approFournisseur').value) || null,
    date_appro             : document.getElementById('approDate').value,
    numero_bon_fournisseur : document.getElementById('approNumBon').value.trim(),
    notes                  : document.getElementById('approNotes').value.trim(),
    articles               : approLignes.map(l => ({
      produit_id    : l.produit_id,
      quantite      : l.quantite,
      prix_unitaire : l.prix_unitaire
    }))
  };

  try {
    const res  = await fetch(`${API}/approvisionnements/index.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      closeModal('modalAppro');
      approLignes = [];
      loadAppros();
      showToast('success', `✅ Bon ${data.data?.numero_bon || ''} enregistré — stock mis à jour`);

      // Proposer impression
      setTimeout(() => {
        if (data.data?.id && confirm('Bon enregistré ! Imprimer le bon de réception ?'))
          imprimerBonApproId(data.data.id);
      }, 300);
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.textContent = '✅ Enregistrer le bon';
  }
});

// ── Suppression ───────────────────────────────────────────────
//let approASupprimer = null;

function demanderSuppressionAppro(id, num, total) {
  approASupprimer = id;
  document.getElementById('confirmDeleteMsg').textContent =
    `Supprimer le bon "${num}" (${fmt(total)} FCFA) ? Le stock sera retiré.`;
  document.getElementById('btnConfirmDelete').onclick = confirmerSuppressionAppro;
  openModal('modalConfirmDelete');
}

async function confirmerSuppressionAppro() {
  if (!approASupprimer) return;
  const btn = document.getElementById('btnConfirmDelete');
  btn.disabled = true; btn.textContent = 'Suppression...';

  try {
    const res  = await fetch(`${API}/approvisionnements/index.php`, {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: approASupprimer })
    });
    const data = await res.json();
    closeModal('modalConfirmDelete');
    if (data.success) {
      showToast('success', '🗑️ Bon supprimé — stock retiré');
      loadAppros();
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    approASupprimer = null;
    btn.disabled = false;
    btn.textContent = '🗑️ Supprimer';
    btn.onclick = confirmerSuppression;
  }
}

// ── Détail approvisionnement ──────────────────────────────────
async function voirDetailAppro(id) {
  document.getElementById('modalApproDetailContent').innerHTML =
    '<div class="shimmer"></div><div class="shimmer" style="width:70%"></div>';
  openModal('modalApproDetail');

  try {
    const res  = await fetch(`${API}/approvisionnements/index.php?id=${id}`);
    const data = await res.json();
    const a    = data.data?.approvisionnement;
    if (!a) { showToast('error', 'Bon introuvable'); closeModal('modalApproDetail'); return; }

    approDetailCourant = a;
    document.getElementById('modalApproDetailTitle').textContent = `Bon ${a.numero_bon}`;

    const lignes = a.lignes || [];
    const total  = lignes.reduce((s,l) => s + parseFloat(l.quantite) * parseFloat(l.prix_unitaire), 0);

    document.getElementById('modalApproDetailContent').innerHTML = `
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px">
        <div>
          <div style="font-size:10px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px">Fournisseur</div>
          <div style="font-size:14px;font-weight:600">${a.fournisseur_nom || '—'}</div>
        </div>
        <div>
          <div style="font-size:10px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px">Date réception</div>
          <div style="font-size:14px">${new Date(a.date_appro).toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}</div>
        </div>
        <div>
          <div style="font-size:10px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px">Agent réceptionnaire</div>
          <div style="font-size:14px">${a.agent_nom || '—'}</div>
        </div>
        <div>
          <div style="font-size:10px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px">N° bon fournisseur</div>
          <div style="font-size:14px;font-family:monospace">${a.numero_bon_fournisseur || '—'}</div>
        </div>
      </div>

      <table class="dt" style="margin-bottom:12px">
        <thead>
          <tr><th>Produit</th><th>Quantité</th><th>Prix unit.</th><th>Sous-total</th></tr>
        </thead>
        <tbody>
          ${lignes.map(l => `
            <tr>
              <td><strong>${l.produit_nom}</strong></td>
              <td style="font-family:monospace">${l.quantite} ${l.unite}</td>
              <td style="font-family:monospace">${fmt(l.prix_unitaire)} FCFA</td>
              <td style="font-family:monospace;font-weight:700;color:var(--ocean)">
                ${fmt(parseFloat(l.quantite) * parseFloat(l.prix_unitaire))} FCFA
              </td>
            </tr>`).join('')}
        </tbody>
      </table>

      <div style="text-align:right;padding:12px 14px;background:var(--foam);
                  border-radius:8px;font-size:16px;font-weight:700;color:var(--ocean)">
        Total : ${fmt(total)} FCFA
      </div>
      ${a.notes ? `<div style="margin-top:12px;font-size:13px;color:var(--muted)">
        📝 Notes : ${a.notes}</div>` : ''}
    `;
  } catch(err) {
    showToast('error', '❌ Erreur chargement détail');
    closeModal('modalApproDetail');
  }
}

// ── Impression bon de réception ───────────────────────────────
async function imprimerBonApproId(id) {
  try {
    const res  = await fetch(`${API}/approvisionnements/index.php?id=${id}`);
    const data = await res.json();
    const a    = data.data?.approvisionnement;
    if (a) _printBonAppro(a);
  } catch(e) {
    showToast('error', '❌ Impossible de charger le bon');
  }
}

function imprimerBonAppro() {
  if (approDetailCourant) _printBonAppro(approDetailCourant);
}

function _printBonAppro(a) {
  const lignes = a.lignes || [];
  const total  = lignes.reduce((s,l) => s + parseFloat(l.quantite) * parseFloat(l.prix_unitaire), 0);
  const win    = window.open('', '_blank', 'width=760,height=650');

  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Bon réception ${a.numero_bon}</title>
  <style>
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Segoe UI',Arial,sans-serif; padding:28px; color:#0f172a; font-size:13px; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:16px; margin-bottom:20px; }
    .logo   { font-size:20px; font-weight:700; color:#0c4a6e; }
    .logo span { font-size:12px; font-weight:400; color:#64748b; display:block; }
    .bon-title { font-size:18px; font-weight:700; color:#0c4a6e; }
    .meta-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:20px; }
    .meta-item .lbl { font-size:10px; font-weight:700; color:#64748b;
                      text-transform:uppercase; letter-spacing:0.8px; margin-bottom:3px; }
    .meta-item .val { font-size:14px; padding:6px 10px; background:#f0f9ff;
                      border-radius:6px; border:1px solid #e2e8f0; }
    table  { width:100%; border-collapse:collapse; margin-bottom:14px; }
    th     { background:#0c4a6e; color:#fff; padding:9px 12px; text-align:left;
             font-size:11px; text-transform:uppercase; letter-spacing:0.5px; }
    td     { padding:9px 12px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f8fafc; }
    .total-row { background:#0c4a6e !important; }
    .total-row td { color:#fff; font-weight:700; font-size:15px; border:none; }
    .signature { display:grid; grid-template-columns:1fr 1fr; gap:40px; margin-top:32px; }
    .sig-box   { border-top:2px solid #e2e8f0; padding-top:8px;
                 font-size:11px; color:#64748b; text-align:center; }
    footer { margin-top:24px; font-size:10px; color:#94a3b8; text-align:center;
             border-top:1px solid #e2e8f0; padding-top:10px; }
    @media print { @page { margin:15mm; } button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro <span>Bon de réception</span></div>
    </div>
    <div style="text-align:right">
      <div class="bon-title">${a.numero_bon}</div>
      <div style="font-size:12px;color:#64748b;margin-top:4px">
        ${new Date(a.date_appro).toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}
      </div>
    </div>
  </div>

  <div class="meta-grid">
    <div class="meta-item">
      <div class="lbl">Fournisseur</div>
      <div class="val">${a.fournisseur_nom || '—'}</div>
    </div>
    <div class="meta-item">
      <div class="lbl">N° bon fournisseur</div>
      <div class="val" style="font-family:monospace">${a.numero_bon_fournisseur || '—'}</div>
    </div>
    <div class="meta-item">
      <div class="lbl">Agent réceptionnaire</div>
      <div class="val">${a.agent_nom || '—'}</div>
    </div>
    <div class="meta-item">
      <div class="lbl">Statut</div>
      <div class="val" style="color:#166534;font-weight:700">✅ Reçu et enregistré</div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Produit</th>
        <th style="text-align:center">Quantité</th>
        <th style="text-align:right">Prix unitaire</th>
        <th style="text-align:right">Sous-total</th>
      </tr>
    </thead>
    <tbody>
      ${lignes.map((l,i) => `
        <tr>
          <td style="color:#64748b">${i+1}</td>
          <td><strong>${l.produit_nom}</strong></td>
          <td style="font-family:monospace;text-align:center">${l.quantite} ${l.unite}</td>
          <td style="font-family:monospace;text-align:right">${fmt(l.prix_unitaire)} FCFA</td>
          <td style="font-family:monospace;font-weight:700;text-align:right">
            ${fmt(parseFloat(l.quantite)*parseFloat(l.prix_unitaire))} FCFA
          </td>
        </tr>`).join('')}
      <tr class="total-row">
        <td colspan="4" style="text-align:right">TOTAL</td>
        <td style="text-align:right;font-family:monospace">${fmt(total)} FCFA</td>
      </tr>
    </tbody>
  </table>

  ${a.notes ? `<div style="background:#fef3c7;border-radius:8px;padding:12px;
    border:1px solid #fde68a;font-size:13px;margin-bottom:16px">
    <strong>📝 Notes :</strong> ${a.notes}
  </div>` : ''}

  <div class="signature">
    <div class="sig-box">Signature réceptionnaire<br><br><br></div>
    <div class="sig-box">Cachet fournisseur<br><br><br></div>
  </div>

  <footer>
    Document généré par Poissonnerie Pro ·
    Imprimé le ${new Date().toLocaleString('fr-FR')}
  </footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Impression liste appros ───────────────────────────────────
function imprimerListeAppros() {
  if (!approsData.length) { showToast('warning', 'Aucun bon à imprimer'); return; }
  const d1    = document.getElementById('approDateDebut').value;
  const d2    = document.getElementById('approDateFin').value;
  const total = approsData.reduce((s,a) => s + parseFloat(a.total||0), 0);
  const win   = window.open('', '_blank', 'width:900,height:700');

  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Liste approvisionnements</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:24px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:12px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px; text-align:left;
              font-size:10px; text-transform:uppercase; }
    td      { padding:7px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f0f9ff; }
    .total  { margin-top:14px; text-align:right; font-size:14px; font-weight:700; }
    footer  { margin-top:20px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro — Approvisionnements</div>
      <div style="font-size:12px;color:#64748b">Période : ${d1} → ${d2}</div>
    </div>
    <div style="font-size:12px;color:#64748b">${new Date().toLocaleDateString('fr-FR')}</div>
  </div>
  <table>
    <thead><tr>
      <th>N° Bon</th><th>Date</th><th>Fournisseur</th>
      <th>Articles</th><th>Total</th><th>Agent</th>
    </tr></thead>
    <tbody>
      ${approsData.map(a => `<tr>
        <td style="font-family:monospace;font-weight:600">${a.numero_bon}</td>
        <td>${new Date(a.date_appro).toLocaleDateString('fr-FR')}</td>
        <td>${a.fournisseur_nom||'—'}</td>
        <td style="text-align:center">${a.nb_articles}</td>
        <td style="font-family:monospace;font-weight:700;text-align:right">${fmt(a.total)} FCFA</td>
        <td>${a.agent_nom||'—'}</td>
      </tr>`).join('')}
    </tbody>
  </table>
  <div class="total">
    ${approsData.length} bon${approsData.length>1?'s':''} ·
    Total achats : ${Math.round(total).toLocaleString('fr-FR')} FCFA
  </div>
  <footer>Généré par Poissonnerie Pro · ${new Date().toLocaleDateString('fr-FR')}</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ================================================================
//  MOUVEMENTS DE STOCK — COMPLET
// ================================================================
//let mouvementsData = [], mouvFiltres = [], mouvChart, mouvPage = 1;
//const MOUV_PAR_PAGE = 25;

// ── Chargement ────────────────────────────────────────────────
async function loadMouvements() {
  const d1   = document.getElementById('mouvDateDebut').value
    || new Date().toISOString().substring(0,7) + '-01';
  const d2   = document.getElementById('mouvDateFin').value
    || new Date().toISOString().substring(0,10);
  const type = document.getElementById('filterTypeMouv').value;

  document.getElementById('mouvementsBody').innerHTML =
    `<tr><td colspan="9"
       style="text-align:center;color:var(--muted);padding:24px">
       ⏳ Chargement...
     </td></tr>`;

  try {
    const params = new URLSearchParams({ debut: d1, fin: d2, limit: 1000 });
    if (type) params.append('type', type);

    const res  = await fetch(`${API}/stock/mouvements.php?${params}`);
    if (!res.ok) throw new Error('Erreur serveur');
    const data = await res.json();
    mouvementsData = data.data?.mouvements || [];

    // KPIs
    const entrees    = mouvementsData.filter(m => m.type_mouvement === 'entree').length;
    const sorties    = mouvementsData.filter(m => m.type_mouvement === 'sortie').length;
    const corrections= mouvementsData.filter(m => m.type_mouvement === 'correction').length;
    document.getElementById('kpiMouvTotal').textContent      = mouvementsData.length;
    document.getElementById('kpiMouvEntrees').textContent    = entrees;
    document.getElementById('kpiMouvSorties').textContent    = sorties;
    document.getElementById('kpiMouvCorrections').textContent= corrections;
    document.getElementById('mouvCount').textContent =
      `— ${mouvementsData.length} mouvement${mouvementsData.length > 1 ? 's' : ''}`;

    // Remplir filtre produits
    const produits = [...new Map(
      mouvementsData.map(m => [m.produit_id, m.produit_nom])
    ).entries()];
    const selProd = document.getElementById('filterProduitMouv');
    selProd.innerHTML = '<option value="">Tous les produits</option>' +
      produits.map(([id, nom]) =>
        `<option value="${id}">${nom}</option>`
      ).join('');

    renderMouvChart(mouvementsData, d1, d2);
    mouvFiltres = [...mouvementsData];
    mouvPage    = 1;
    renderMouvements();

  } catch(e) {
    showToast('error', '❌ Erreur chargement mouvements');
    document.getElementById('mouvementsBody').innerHTML =
      `<tr><td colspan="9"
         style="text-align:center;color:var(--red);padding:24px">
         ❌ Impossible de charger les mouvements
       </td></tr>`;
  }
}

// ── Filtres côté client ───────────────────────────────────────
function filtrerMouvements(q = '') {
  const search  = q || document.querySelector(
    '#page-mouvements input[placeholder*="Produit"]'
  )?.value || '';
  const produit = document.getElementById('filterProduitMouv').value;

  mouvFiltres = mouvementsData.filter(m => {
    const matchQ = !search ||
      m.produit_nom.toLowerCase().includes(search.toLowerCase()) ||
      (m.reference_type || '').toLowerCase().includes(search.toLowerCase()) ||
      String(m.reference_id || '').includes(search);
    const matchP = !produit || m.produit_id == produit;
    return matchQ && matchP;
  });

  mouvPage = 1;
  renderMouvements();
}

// ── Render tableau paginé ─────────────────────────────────────
function renderMouvements() {
  const total  = mouvFiltres.length;
  const pages  = Math.ceil(total / MOUV_PAR_PAGE) || 1;
  const debut  = (mouvPage - 1) * MOUV_PAR_PAGE;
  const slice  = mouvFiltres.slice(debut, debut + MOUV_PAR_PAGE);

  const typeConfig = {
    entree     : { label:'📥 Entrée',      cls:'mouv-entree'     },
    sortie     : { label:'📤 Sortie',      cls:'mouv-sortie'     },
    correction : { label:'🔧 Correction',  cls:'mouv-correction' },
    retour     : { label:'↩️ Retour',      cls:'mouv-retour'     },
  };

  if (!slice.length) {
    document.getElementById('mouvementsBody').innerHTML =
      `<tr><td colspan="9"
         style="text-align:center;color:var(--muted);padding:30px">
         Aucun mouvement trouvé
       </td></tr>`;
    document.getElementById('mouvPaginationInfo').textContent = '';
    document.getElementById('mouvPaginationBtns').innerHTML  = '';
    return;
  }

  document.getElementById('mouvementsBody').innerHTML = slice.map(m => {
    const tc  = typeConfig[m.type_mouvement] || { label: m.type_mouvement, cls:'mouv-correction' };
    const qte = parseFloat(m.quantite);
    const av  = m.stock_avant  != null ? parseFloat(m.stock_avant)  : null;
    const ap  = m.stock_apres  != null ? parseFloat(m.stock_apres)  : null;
    const diff= (av != null && ap != null) ? ap - av : null;

    const varTxt = diff !== null
      ? `<span class="${diff >= 0 ? 'var-up' : 'var-down'}">
           ${diff >= 0 ? '+' : ''}${diff.toFixed(3).replace(/\.?0+$/, '')}
         </span>`
      : '<span style="color:var(--muted)">—</span>';

    const refTxt = m.reference_type
      ? `<span style="font-family:monospace;font-size:10px;
                      background:#f1f5f9;padding:2px 6px;border-radius:4px">
           ${m.reference_type} #${m.reference_id || '?'}
         </span>`
      : '<span style="color:var(--muted)">—</span>';

    return `<tr>
      <td style="font-size:11px;white-space:nowrap">
        ${new Date(m.date_mouvement).toLocaleString('fr-FR',{
          day:'2-digit',month:'2-digit',year:'numeric',
          hour:'2-digit',minute:'2-digit'
        })}
      </td>
      <td><strong>${m.produit_nom}</strong></td>
      <td>
        <span class="mouv-badge ${tc.cls}">${tc.label}</span>
      </td>
      <td style="font-family:monospace;font-weight:600;text-align:center">
        ${qte.toFixed(3).replace(/\.?0+$/, '')}
      </td>
      <td style="font-family:monospace;text-align:center;color:var(--muted)">
        ${av != null ? av.toFixed(3).replace(/\.?0+$/, '') : '—'}
      </td>
      <td style="font-family:monospace;text-align:center;font-weight:600">
        ${ap != null ? ap.toFixed(3).replace(/\.?0+$/, '') : '—'}
      </td>
      <td style="text-align:center">${varTxt}</td>
      <td>${refTxt}</td>
      <td style="font-size:11px;color:var(--muted)">
        ${m.agent_nom || m.utilisateur_nom || '—'}
      </td>
    </tr>`;
  }).join('');

  // Pagination info
  document.getElementById('mouvPaginationInfo').textContent =
    `${debut + 1}–${Math.min(debut + MOUV_PAR_PAGE, total)} sur ${total}`;

  // Boutons pagination
  const btns = document.getElementById('mouvPaginationBtns');
  btns.innerHTML = '';

  // Précédent
  const prev = document.createElement('button');
  prev.className   = 'page-btn';
  prev.textContent = '← Préc.';
  prev.disabled    = mouvPage === 1;
  prev.onclick     = () => { mouvPage--; renderMouvements(); };
  btns.appendChild(prev);

  // Pages numérotées (max 5 visibles)
  const startPage = Math.max(1, mouvPage - 2);
  const endPage   = Math.min(pages, startPage + 4);
  for (let p = startPage; p <= endPage; p++) {
    const btn = document.createElement('button');
    btn.className   = `page-btn${p === mouvPage ? ' current' : ''}`;
    btn.textContent = p;
    btn.onclick     = () => { mouvPage = p; renderMouvements(); };
    btns.appendChild(btn);
  }

  // Suivant
  const next = document.createElement('button');
  next.className   = 'page-btn';
  next.textContent = 'Suiv. →';
  next.disabled    = mouvPage === pages;
  next.onclick     = () => { mouvPage++; renderMouvements(); };
  btns.appendChild(next);
}

// ── Graphique activité ────────────────────────────────────────
function renderMouvChart(mouvements, d1, d2) {
  const canvas = document.getElementById('mouvChart');
  const existing = Chart.getChart(canvas);
  if (existing) existing.destroy();

  // Générer tous les jours de la période
  const jours = [];
  const cur   = new Date(d1);
  const fin   = new Date(d2);
  while (cur <= fin) {
    jours.push(cur.toISOString().substring(0,10));
    cur.setDate(cur.getDate() + 1);
  }
  // Limiter à 30 jours pour lisibilité
  const joursAff = jours.slice(-30);

  const entreesByJour = {};
  const sortiesByJour = {};
  joursAff.forEach(j => { entreesByJour[j] = 0; sortiesByJour[j] = 0; });

  mouvements.forEach(m => {
    const jour = m.date_mouvement.substring(0,10);
    if (!joursAff.includes(jour)) return;
    if (m.type_mouvement === 'entree') entreesByJour[jour]++;
    if (m.type_mouvement === 'sortie') sortiesByJour[jour]++;
  });

  const labels  = joursAff.map(j => j.substring(5)); // MM-DD
  const entrees = joursAff.map(j => entreesByJour[j]);
  const sorties = joursAff.map(j => sortiesByJour[j]);

  mouvChart = new Chart(
    document.getElementById('mouvChart').getContext('2d'), {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          label      : 'Entrées',
          data       : entrees,
          backgroundColor: 'rgba(34,197,94,0.7)',
          borderRadius: 3,
        },
        {
          label      : 'Sorties',
          data       : sorties,
          backgroundColor: 'rgba(239,68,68,0.7)',
          borderRadius: 3,
        }
      ]
    },
    options: {
      plugins : { legend: { display: false } },
      scales  : {
        x: {
          grid   : { display: false },
          ticks  : { font: { size: 9 }, maxRotation: 0 },
          stacked: false,
        },
        y: {
          grid    : { color: '#f1f5f9' },
          ticks   : { font: { size: 10 }, stepSize: 1 },
          beginAtZero: true,
        }
      },
      interaction: { mode: 'index' },
    }
  });
}

// ── Impression mouvements ─────────────────────────────────────
function imprimerMouvements() {
  if (!mouvFiltres.length) {
    showToast('warning', 'Aucun mouvement à imprimer');
    return;
  }

  const d1   = document.getElementById('mouvDateDebut').value;
  const d2   = document.getElementById('mouvDateFin').value;
  const type = document.getElementById('filterTypeMouv').value;

  const typeLabels = {
    entree:'Entrée', sortie:'Sortie',
    correction:'Correction', retour:'Retour'
  };
  const typeColors = {
    entree:'#166534', sortie:'#991b1b',
    correction:'#92400e', retour:'#0c4a6e'
  };
  const typeBg = {
    entree:'#dcfce7', sortie:'#fee2e2',
    correction:'#fef3c7', retour:'#e0f2fe'
  };

  // Stats pour impression
  const entrees    = mouvFiltres.filter(m => m.type_mouvement === 'entree').length;
  const sorties    = mouvFiltres.filter(m => m.type_mouvement === 'sortie').length;
  const corrections= mouvFiltres.filter(m => m.type_mouvement === 'correction').length;

  const win = window.open('', '_blank', 'width:1050,height:800');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8">
  <title>Mouvements de stock</title>
  <style>
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Segoe UI',Arial,sans-serif; padding:24px;
           color:#0f172a; font-size:12px; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:14px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    .logo small { font-size:11px; font-weight:400; color:#64748b; display:block; }
    .stats  { display:grid; grid-template-columns:repeat(4,1fr);
              gap:10px; margin-bottom:16px; }
    .stat   { background:#f0f9ff; border-radius:7px; padding:10px;
              border-left:3px solid #0ea5e9; text-align:center; }
    .stat .n { font-size:20px; font-weight:700; color:#0c4a6e; font-family:monospace; }
    .stat .l { font-size:10px; color:#64748b; text-transform:uppercase;
               letter-spacing:0.5px; margin-top:2px; }
    table   { width:100%; border-collapse:collapse; }
    th      { background:#0c4a6e; color:#fff; padding:7px 9px; text-align:left;
              font-size:10px; text-transform:uppercase; letter-spacing:0.4px; }
    td      { padding:6px 9px; border-bottom:1px solid #e2e8f0;
              vertical-align:middle; }
    tr:nth-child(even) td { background:#f8fafc; }
    .badge  { display:inline-block; padding:2px 7px; border-radius:10px;
              font-size:10px; font-weight:700; }
    .var-up   { color:#166534; font-weight:700; font-family:monospace; }
    .var-down { color:#991b1b; font-weight:700; font-family:monospace; }
    footer  { margin-top:18px; font-size:10px; color:#94a3b8;
              text-align:center; border-top:1px solid #e2e8f0; padding-top:10px; }
    @media print {
      @page { margin:10mm; size:A4 landscape; }
      button { display:none; }
    }
  </style>
</head><body>

  <div class="header">
    <div>
      <div class="logo">
        🐟 Poissonnerie Pro
        <small>
          Journal des mouvements de stock
          ${type ? ' — ' + typeLabels[type] : ''}
        </small>
      </div>
      <div style="font-size:11px;color:#64748b;margin-top:4px">
        Période : ${d1 || '—'} → ${d2 || '—'}
      </div>
    </div>
    <div style="text-align:right;font-size:11px;color:#64748b">
      Imprimé le
      ${new Date().toLocaleDateString('fr-FR',
        {day:'numeric',month:'long',year:'numeric'})}<br>
      à ${new Date().toLocaleTimeString('fr-FR',
        {hour:'2-digit',minute:'2-digit'})}
    </div>
  </div>

  <!-- Stats résumé -->
  <div class="stats">
    <div class="stat">
      <div class="n">${mouvFiltres.length}</div>
      <div class="l">Total mouvements</div>
    </div>
    <div class="stat" style="border-left-color:#22c55e">
      <div class="n" style="color:#166534">${entrees}</div>
      <div class="l">Entrées</div>
    </div>
    <div class="stat" style="border-left-color:#ef4444">
      <div class="n" style="color:#991b1b">${sorties}</div>
      <div class="l">Sorties</div>
    </div>
    <div class="stat" style="border-left-color:#f59e0b">
      <div class="n" style="color:#92400e">${corrections}</div>
      <div class="l">Corrections</div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Date & heure</th>
        <th>Produit</th>
        <th>Type</th>
        <th style="text-align:center">Quantité</th>
        <th style="text-align:center">Avant</th>
        <th style="text-align:center">Après</th>
        <th style="text-align:center">Variation</th>
        <th>Référence</th>
        <th>Agent</th>
      </tr>
    </thead>
    <tbody>
      ${mouvFiltres.map(m => {
        const av   = m.stock_avant != null ? parseFloat(m.stock_avant)  : null;
        const ap   = m.stock_apres != null ? parseFloat(m.stock_apres)  : null;
        const diff = (av != null && ap != null) ? ap - av : null;
        const tc   = typeLabels[m.type_mouvement]   || m.type_mouvement;
        const col  = typeColors[m.type_mouvement]   || '#0c4a6e';
        const bg   = typeBg[m.type_mouvement]       || '#e0f2fe';
        const varTxt = diff !== null
          ? `<span class="${diff>=0?'var-up':'var-down'}">
               ${diff>=0?'+':''}${diff.toFixed(3).replace(/\.?0+$/,'')}
             </span>`
          : '—';

        return `<tr>
          <td style="white-space:nowrap;font-size:11px">
            ${new Date(m.date_mouvement).toLocaleString('fr-FR',{
              day:'2-digit',month:'2-digit',year:'numeric',
              hour:'2-digit',minute:'2-digit'
            })}
          </td>
          <td><strong>${m.produit_nom}</strong></td>
          <td>
            <span class="badge"
                  style="background:${bg};color:${col}">
              ${tc}
            </span>
          </td>
          <td style="font-family:monospace;text-align:center;font-weight:700">
            ${parseFloat(m.quantite).toFixed(3).replace(/\.?0+$/,'')}
          </td>
          <td style="font-family:monospace;text-align:center;color:#64748b">
            ${av!=null ? av.toFixed(3).replace(/\.?0+$/,'') : '—'}
          </td>
          <td style="font-family:monospace;text-align:center;font-weight:600">
            ${ap!=null ? ap.toFixed(3).replace(/\.?0+$/,'') : '—'}
          </td>
          <td style="text-align:center">${varTxt}</td>
          <td style="font-size:10px">
            ${m.reference_type
              ? `${m.reference_type} #${m.reference_id||'?'}`
              : '—'}
          </td>
          <td style="font-size:11px;color:#64748b">
            ${m.agent_nom || m.utilisateur_nom || '—'}
          </td>
        </tr>`;
      }).join('')}
    </tbody>
  </table>

  <footer>
    Journal des mouvements · Poissonnerie Pro ·
    Généré le ${new Date().toLocaleString('fr-FR')}
  </footer>

  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Init dates par défaut mouvements ─────────────────────────
function initDatesMouvements() {
  const now = new Date();
  document.getElementById('mouvDateDebut').value =
    now.toISOString().substring(0,7) + '-01';
  document.getElementById('mouvDateFin').value =
    now.toISOString().substring(0,10);
}

// ================================================================
//  RAPPORTS + EXPORTS — COMPLET
// ================================================================
//let rapportData = null, rapportChartJour, rapportChartPaiement;

// ── Génération rapport ────────────────────────────────────────
async function loadRapport() {
  const mois  = document.getElementById('rapportMois').value;
  const annee = document.getElementById('rapportAnnee').value;

  // Feedback visuel
  document.getElementById('rapportVide').innerHTML = `
    <div style="font-size:40px;margin-bottom:12px">⏳</div>
    <div style="font-size:15px;font-weight:600">Génération en cours...</div>`;
  document.getElementById('rapportContenu').style.display = 'none';

  try {
    const res  = await fetch(
      `${API}/rapports/mensuel.php?annee=${annee}&mois=${mois}&format=json`
    );
    const data = await res.json();

    if (!data.success) {
      showToast('error', '❌ Erreur : ' + data.message);
      document.getElementById('rapportVide').innerHTML = `
        <div style="font-size:48px;margin-bottom:12px">⚠️</div>
        <div style="font-size:15px;color:var(--red)">Erreur lors de la génération</div>`;
      return;
    }

    rapportData = data.data;
    document.getElementById('rapportVide').style.display    = 'none';
    document.getElementById('rapportContenu').style.display = 'block';
    document.getElementById('btnExportRapport').style.display = 'inline-flex';

    renderRapportKpis(rapportData);
    renderRapportChartJour(rapportData);
    renderRapportChartPaiement(rapportData);
    renderRapportTopProduits(rapportData);
    renderRapportVendeurs(rapportData);
    renderRapportModesPaiement(rapportData);
    renderRapportIndicateurs(rapportData, mois, annee);

    showToast('success', `✅ Rapport ${_nomMois(mois)} ${annee} généré`);

  } catch(e) {
    showToast('error', '❌ Erreur réseau');
    document.getElementById('rapportVide').innerHTML = `
      <div style="font-size:48px;margin-bottom:12px">🔌</div>
      <div style="font-size:15px;color:var(--red)">Impossible de contacter le serveur</div>`;
  }
}

// ── KPIs ──────────────────────────────────────────────────────
function renderRapportKpis(d) {
  const marge = d.ca_total > 0
    ? Math.round((d.benefice_estime / d.ca_total) * 100) : 0;
  const moy   = d.nb_ventes > 0
    ? Math.round(d.ca_total / d.nb_ventes) : 0;

  document.getElementById('rCa').textContent    = fmt(d.ca_total);
  document.getElementById('rNb').textContent    = d.nb_ventes;
  document.getElementById('rNbSub').textContent =
    `panier moyen : ${fmt(moy)} FCFA`;
  document.getElementById('rCout').textContent  = fmt(d.cout_appros);
  document.getElementById('rBenef').textContent = fmt(d.benefice_estime);
  document.getElementById('rBenefSub').textContent =
    `FCFA (marge ${marge}%)`;
}

// ── Graphique CA par jour ─────────────────────────────────────
function renderRapportChartJour(d) {
  // FIX : utiliser Chart.getChart() au lieu de .destroy() direct
  const canvas = document.getElementById('rapportChartJour');
  const existing = Chart.getChart(canvas);
  if (existing) existing.destroy();

  const jours = d.ca_par_jour || [];
  const labels= jours.map(j => j.jour.substring(8));      // juste le numéro du jour
  const vals  = jours.map(j => parseFloat(j.ca));
  const max   = Math.max(...vals, 1);

  rapportChartJour = new Chart(
    document.getElementById('rapportChartJour').getContext('2d'), {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        data: vals,
        backgroundColor: vals.map(v =>
          v === max ? 'rgba(14,165,233,0.9)' : 'rgba(14,165,233,0.35)'
        ),
        borderRadius: 4,
      }]
    },
    options: {
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { font: { size: 10 } } },
        y: { grid: { color: '#f1f5f9' },
             ticks: { font: { size: 10 }, callback: v => fmt(v) } }
      }
    }
  });
}

// ── Graphique Paiements (Donut) ───────────────────────────────
function renderRapportChartPaiement(d) {
  const canvas = document.getElementById('rapportChartPaiement');
  const existing = Chart.getChart(canvas);
  if (existing) existing.destroy();

  const modes  = d.par_mode_paiement || [];
  if (!modes.length) return;

  const labels = modes.map(m => m.mode_paiement.replace('_',' '));
  const vals   = modes.map(m => parseFloat(m.ca));
  const colors = ['#0ea5e9','#22c55e','#f59e0b','#f97316'];

  rapportChartPaiement = new Chart(
    document.getElementById('rapportChartPaiement').getContext('2d'), {
    type: 'doughnut',
    data: {
      labels,
      datasets: [{
        data: vals,
        backgroundColor: colors,
        borderWidth: 2,
        borderColor: '#fff',
      }]
    },
    options: {
      plugins: {
        legend: {
          position: 'bottom',
          labels: { font: { size: 11 }, padding: 12 }
        }
      },
      cutout: '65%',
    }
  });
}

// ── Top produits ──────────────────────────────────────────────
function renderRapportTopProduits(d) {
  const list  = d.top_produits || [];
  const maxCa = Math.max(...list.map(p => parseFloat(p.ca_total)), 1);

  document.getElementById('rapportTopProduits').innerHTML = list.length === 0
    ? '<tr><td colspan="5" style="text-align:center;color:var(--muted);padding:20px">Aucune vente</td></tr>'
    : list.map((p, i) => {
        const pct = Math.round(parseFloat(p.ca_total) / maxCa * 100);
        return `<tr>
          <td style="font-weight:700;color:var(--muted);font-size:12px">${i+1}</td>
          <td><strong>${p.nom}</strong></td>
          <td style="font-family:monospace;font-size:12px">
            ${parseFloat(p.qte_totale).toFixed(2)} ${p.unite}
          </td>
          <td style="font-family:monospace;font-weight:700;color:var(--ocean)">
            ${fmt(p.ca_total)}
          </td>
          <td style="width:80px">
            <div class="rapport-bar-wrap">
              <div class="rapport-bar" style="width:${pct}%"></div>
            </div>
            <div style="font-size:10px;color:var(--muted);margin-top:2px">${pct}%</div>
          </td>
        </tr>`;
      }).join('');
}

// ── Performance vendeurs ──────────────────────────────────────
function renderRapportVendeurs(d) {
  const list = d.par_vendeur || [];
  const maxCa= Math.max(...list.map(v => parseFloat(v.ca_total)), 1);

  document.getElementById('rapportVendeurs').innerHTML = list.length === 0
    ? '<tr><td colspan="4" style="text-align:center;color:var(--muted);padding:20px">Aucune donnée</td></tr>'
    : list.map(v => {
        const moy = v.nb_ventes > 0
          ? Math.round(parseFloat(v.ca_total) / v.nb_ventes) : 0;
        const pct = Math.round(parseFloat(v.ca_total) / maxCa * 100);
        return `<tr>
          <td>
            <div style="font-weight:600">${v.vendeur}</div>
            <div class="rapport-bar-wrap">
              <div class="rapport-bar"
                   style="width:${pct}%;background:var(--green)"></div>
            </div>
          </td>
          <td style="text-align:center">${v.nb_ventes}</td>
          <td style="font-family:monospace;font-weight:700">
            ${fmt(v.ca_total)}
          </td>
          <td style="font-family:monospace;font-size:12px;color:var(--muted)">
            ${fmt(moy)}
          </td>
        </tr>`;
      }).join('');
}

// ── Modes paiement détail ─────────────────────────────────────
function renderRapportModesPaiement(d) {
  const list  = d.par_mode_paiement || [];
  const total = list.reduce((s, m) => s + parseFloat(m.ca), 0);
  const emoji = { especes:'💵', mobile_money:'📱', carte:'💳', cheque:'📄' };

  document.getElementById('rapportModesPaiement').innerHTML = list.length === 0
    ? '<p style="color:var(--muted);text-align:center;padding:20px">Aucune donnée</p>'
    : list.map(m => {
        const pct = total > 0
          ? Math.round(parseFloat(m.ca) / total * 100) : 0;
        return `
          <div style="margin-bottom:14px">
            <div style="display:flex;justify-content:space-between;
                        align-items:center;margin-bottom:5px">
              <div style="font-size:13px;font-weight:600">
                ${emoji[m.mode_paiement] || '💳'}
                ${m.mode_paiement.replace('_',' ')}
              </div>
              <div style="font-family:monospace;font-size:13px;font-weight:700;color:var(--ocean)">
                ${fmt(m.ca)} FCFA
              </div>
            </div>
            <div style="display:flex;align-items:center;gap:8px">
              <div class="rapport-bar-wrap" style="flex:1">
                <div class="rapport-bar"
                     style="width:${pct}%;background:var(--amber)"></div>
              </div>
              <span style="font-size:11px;color:var(--muted);
                           width:32px;text-align:right">${pct}%</span>
            </div>
            <div style="font-size:11px;color:var(--muted);margin-top:3px">
              ${m.nb} transaction${m.nb > 1 ? 's' : ''}
            </div>
          </div>`;
      }).join('');
}

// ── Indicateurs clés ──────────────────────────────────────────
function renderRapportIndicateurs(d, mois, annee) {
  const moy      = d.nb_ventes > 0
    ? Math.round(d.ca_total / d.nb_ventes) : 0;
  const tauxMarge= d.ca_total > 0
    ? Math.round(d.benefice_estime / d.ca_total * 100) : 0;
  const couverture = d.cout_appros > 0
    ? Math.round(d.ca_total / d.cout_appros * 100) : 0;

  const indicateurs = [
    {
      label : 'Panier moyen',
      valeur: `${fmt(moy)} FCFA`,
      desc  : 'Montant moyen par transaction',
      icon  : '🛒',
      color : 'var(--ocean)',
    },
    {
      label : 'Taux de marge',
      valeur: `${tauxMarge}%`,
      desc  : 'Bénéfice / CA total',
      icon  : '📈',
      color : tauxMarge >= 20 ? 'var(--green)' : tauxMarge >= 10 ? 'var(--amber)' : 'var(--red)',
    },
    {
      label : 'Couverture achats',
      valeur: `${couverture}%`,
      desc  : 'CA / Coût approvisionnements',
      icon  : '📦',
      color : couverture >= 150 ? 'var(--green)' : couverture >= 100 ? 'var(--amber)' : 'var(--red)',
    },
    {
      label : 'Jours actifs',
      valeur: `${(d.ca_par_jour||[]).filter(j=>parseFloat(j.ca)>0).length} j`,
      desc  : 'Jours avec au moins une vente',
      icon  : '📅',
      color : 'var(--ocean)',
    },
  ];

  document.getElementById('rapportIndicateurs').innerHTML = indicateurs.map(ind => `
    <div style="display:flex;align-items:center;gap:12px;
                padding:10px 0;border-bottom:1px solid #f1f5f9">
      <span style="font-size:22px">${ind.icon}</span>
      <div style="flex:1">
        <div style="font-size:11px;color:var(--muted);font-weight:600;
                    text-transform:uppercase;letter-spacing:0.5px">
          ${ind.label}
        </div>
        <div style="font-size:13px;color:var(--muted);margin-top:1px">${ind.desc}</div>
      </div>
      <div style="font-size:18px;font-weight:700;font-family:monospace;
                  color:${ind.color}">
        ${ind.valeur}
      </div>
    </div>
  `).join('');
}

// ── Menu export rapport ───────────────────────────────────────
function toggleExportRapport(e) {
  e.stopPropagation();
  const m = document.getElementById('exportRapportMenu');
  m.style.display = m.style.display === 'none' ? 'block' : 'none';
}
document.addEventListener('click', () => {
  const m = document.getElementById('exportRapportMenu');
  if (m) m.style.display = 'none';
});

// ── Impression rapport ────────────────────────────────────────
function imprimerRapport() {
  if (!rapportData) { showToast('warning', '⚠️ Générez d\'abord un rapport'); return; }

  const mois  = document.getElementById('rapportMois').value;
  const annee = document.getElementById('rapportAnnee').value;
  const d     = rapportData;
  const moy   = d.nb_ventes > 0 ? Math.round(d.ca_total / d.nb_ventes) : 0;
  const taux  = d.ca_total  > 0 ? Math.round(d.benefice_estime / d.ca_total * 100) : 0;
  const emoji = { especes:'Espèces', mobile_money:'Mobile Money', carte:'Carte', cheque:'Chèque' };

  const win = window.open('', '_blank', 'width:950,height:800');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8">
  <title>Rapport ${_nomMois(mois)} ${annee}</title>
  <style>
    * { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Segoe UI',Arial,sans-serif; padding:28px;
           color:#0f172a; font-size:13px; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:16px; margin-bottom:22px; }
    .logo   { font-size:20px; font-weight:700; color:#0c4a6e; }
    .logo small { font-size:12px; font-weight:400; color:#64748b; display:block; }
    h2      { font-size:15px; font-weight:700; color:#0c4a6e;
              margin:20px 0 10px; border-bottom:1px solid #e2e8f0; padding-bottom:6px; }
    .kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:20px; }
    .kpi    { background:#f0f9ff; border-radius:8px; padding:12px;
              border-left:3px solid #0ea5e9; }
    .kpi .l { font-size:10px; font-weight:700; color:#64748b;
              text-transform:uppercase; letter-spacing:0.6px; }
    .kpi .v { font-size:18px; font-weight:700; color:#0c4a6e;
              font-family:monospace; margin:4px 0 2px; }
    .kpi .s { font-size:11px; color:#64748b; }
    table   { width:100%; border-collapse:collapse; font-size:12px; margin-bottom:16px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px; text-align:left;
              font-size:10px; text-transform:uppercase; letter-spacing:0.5px; }
    td      { padding:8px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f8fafc; }
    .bar-wrap { height:5px; background:#e2e8f0; border-radius:3px; overflow:hidden; }
    .bar    { height:100%; background:#0ea5e9; border-radius:3px; }
    .grid2  { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
    footer  { margin-top:24px; padding-top:12px; border-top:1px solid #e2e8f0;
              font-size:10px; color:#94a3b8; text-align:center; }
    @media print { @page { margin:12mm; } button { display:none; } }
  </style>
</head><body>

  <div class="header">
    <div>
      <div class="logo">
        🐟 Poissonnerie Pro
        <small>Rapport mensuel — ${_nomMois(mois)} ${annee}</small>
      </div>
    </div>
    <div style="text-align:right;font-size:12px;color:#64748b">
      Généré le ${new Date().toLocaleDateString('fr-FR',
        {day:'numeric',month:'long',year:'numeric'})}<br>
      à ${new Date().toLocaleTimeString('fr-FR',{hour:'2-digit',minute:'2-digit'})}
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="kpi">
      <div class="l">CA du mois</div>
      <div class="v">${fmt(d.ca_total)}</div>
      <div class="s">FCFA</div>
    </div>
    <div class="kpi">
      <div class="l">Nb ventes</div>
      <div class="v">${d.nb_ventes}</div>
      <div class="s">Panier moyen : ${fmt(moy)} FCFA</div>
    </div>
    <div class="kpi">
      <div class="l">Coût approvisionnements</div>
      <div class="v">${fmt(d.cout_appros)}</div>
      <div class="s">FCFA</div>
    </div>
    <div class="kpi" style="border-left-color:#22c55e">
      <div class="l">Bénéfice estimé</div>
      <div class="v" style="color:#166534">${fmt(d.benefice_estime)}</div>
      <div class="s">Marge : ${taux}%</div>
    </div>
  </div>

  <div class="grid2">

    <!-- Top produits -->
    <div>
      <h2>🏆 Top produits</h2>
      <table>
        <thead><tr><th>#</th><th>Produit</th><th>Qté</th><th>CA</th><th>Part</th></tr></thead>
        <tbody>
          ${(d.top_produits||[]).map((p,i) => {
            const maxCa = Math.max(...d.top_produits.map(x=>parseFloat(x.ca_total)),1);
            const pct   = Math.round(parseFloat(p.ca_total)/maxCa*100);
            return `<tr>
              <td style="font-weight:700;color:#64748b">${i+1}</td>
              <td><strong>${p.nom}</strong></td>
              <td style="font-family:monospace">
                ${parseFloat(p.qte_totale).toFixed(2)} ${p.unite}
              </td>
              <td style="font-family:monospace;font-weight:700">
                ${fmt(p.ca_total)} FCFA
              </td>
              <td style="width:70px">
                <div class="bar-wrap">
                  <div class="bar" style="width:${pct}%"></div>
                </div>
                <small style="color:#64748b">${pct}%</small>
              </td>
            </tr>`;
          }).join('')||'<tr><td colspan="5" style="text-align:center;color:#64748b;padding:14px">Aucune vente</td></tr>'}
        </tbody>
      </table>
    </div>

    <!-- Vendeurs -->
    <div>
      <h2>👤 Performance vendeurs</h2>
      <table>
        <thead><tr><th>Vendeur</th><th>Ventes</th><th>CA</th><th>Moy</th></tr></thead>
        <tbody>
          ${(d.par_vendeur||[]).map(v => {
            const moy2 = v.nb_ventes>0
              ? Math.round(parseFloat(v.ca_total)/v.nb_ventes):0;
            return `<tr>
              <td><strong>${v.vendeur}</strong></td>
              <td style="text-align:center">${v.nb_ventes}</td>
              <td style="font-family:monospace;font-weight:700">
                ${fmt(v.ca_total)} FCFA
              </td>
              <td style="font-family:monospace;color:#64748b">
                ${fmt(moy2)}
              </td>
            </tr>`;
          }).join('')||'<tr><td colspan="4" style="text-align:center;color:#64748b;padding:14px">Aucune donnée</td></tr>'}
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modes paiement -->
  <h2>💳 Modes de paiement</h2>
  <table>
    <thead><tr><th>Mode</th><th>Transactions</th><th>CA</th><th>Part</th></tr></thead>
    <tbody>
      ${(d.par_mode_paiement||[]).map(m => {
        const total2 = (d.par_mode_paiement||[]).reduce((s,x)=>s+parseFloat(x.ca),0);
        const pct    = total2>0 ? Math.round(parseFloat(m.ca)/total2*100):0;
        return `<tr>
          <td><strong>${emoji[m.mode_paiement]||m.mode_paiement}</strong></td>
          <td style="text-align:center">${m.nb}</td>
          <td style="font-family:monospace;font-weight:700">${fmt(m.ca)} FCFA</td>
          <td>
            <div class="bar-wrap" style="width:100px;display:inline-block">
              <div class="bar" style="width:${pct}%;background:#f59e0b"></div>
            </div>
            ${pct}%
          </td>
        </tr>`;
      }).join('')||'<tr><td colspan="4" style="text-align:center;color:#64748b;padding:14px">Aucune donnée</td></tr>'}
    </tbody>
  </table>

  <footer>
    Rapport généré automatiquement par Poissonnerie Pro ·
    ${new Date().toLocaleString('fr-FR')}
  </footer>

  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Export Excel / CSV rapport ────────────────────────────────
function exportRapportExcel() {
  if (!rapportData) { showToast('warning', '⚠️ Générez d\'abord un rapport'); return; }
  const mois  = document.getElementById('rapportMois').value;
  const annee = document.getElementById('rapportAnnee').value;
  location.href =
    `${API}/exports/excel.php?type=rapport&annee=${annee}&mois=${mois}`;
}

// ── Export PDF rapport (via API serveur) ──────────────────────
function exportRapportPdf() {
  if (!rapportData) { showToast('warning', '⚠️ Générez d\'abord un rapport'); return; }
  const mois  = document.getElementById('rapportMois').value;
  const annee = document.getElementById('rapportAnnee').value;
  window.open(
    `${API}/rapports/mensuel.php?annee=${annee}&mois=${mois}&format=html`,
    '_blank'
  );
}

// ================================================================
//  EXPORTS GÉNÉRAUX (Dashboard)
// ================================================================
function toggleExport(e) {
  e.stopPropagation();
  const m = document.getElementById('exportMenu');
  m.style.display = m.style.display === 'none' ? 'block' : 'none';
}

function exportVentes() {
  const d1 = new Date(); d1.setDate(1);
  const d2 = new Date();
  const f  = d => d.toISOString().substring(0,10);
  location.href = `${API}/exports/excel.php?type=ventes&debut=${f(d1)}&fin=${f(d2)}`;
  showToast('info', '📊 Export ventes en cours...');
}

function exportComplet() {
  const d1 = new Date(); d1.setMonth(d1.getMonth()-1);
  const d2 = new Date();
  const f  = d => d.toISOString().substring(0,10);
  location.href = `${API}/exports/excel.php?type=complet&debut=${f(d1)}&fin=${f(d2)}`;
  showToast('info', '📊 Export complet en cours...');
}

async function lancerSauvegarde() {
  showToast('info', '💾 Sauvegarde en cours...');
  try {
    const res  = await fetch(`${API}/backup/create.php?action=create`);
    const data = await res.json();
    if (data.success) {
      showToast('success', '✅ Sauvegarde créée : ' + (data.fichier || ''));
      if (data.url) window.open(data.url, '_blank');
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(e) {
    showToast('error', '❌ Erreur lors de la sauvegarde');
  }
}

// ── Utilitaire nom de mois ────────────────────────────────────
function _nomMois(m) {
  return ['','Janvier','Février','Mars','Avril','Mai','Juin',
          'Juillet','Août','Septembre','Octobre','Novembre','Décembre'][parseInt(m)] || '';
}

// ================================================================
//  FOURNISSEURS — CRUD COMPLET
// ================================================================
//let allFournisseurs = [], fournisseurASupprimer = null;

async function loadFournisseurs() {
  try {
    const res  = await fetch(`${API}/fournisseurs/index.php`);
    const data = await res.json();

    if (!data.success) { showToast('error', data.message); return; }

    allFournisseurs = data.data?.fournisseurs || [];

    // KPIs
    const totalCommandes = allFournisseurs.reduce((s, f) => s + parseInt(f.nb_commandes || 0), 0);
    const totalCa        = allFournisseurs.reduce((s, f) => s + parseFloat(f.ca_total || 0), 0);
    document.getElementById('kpiFournTotal').textContent     = allFournisseurs.length;
    document.getElementById('kpiFournCommandes').textContent = totalCommandes;
    document.getElementById('kpiFournCa').textContent        = fmt(totalCa);

    renderFournisseurs(allFournisseurs);

  } catch(e) {
    showToast('error', '❌ Erreur chargement fournisseurs');
  }
}

function filtrerFournisseurs(q) {
  const filtered = q
    ? allFournisseurs.filter(f =>
        f.nom.toLowerCase().includes(q.toLowerCase()) ||
        (f.contact  || '').toLowerCase().includes(q.toLowerCase()) ||
        (f.telephone|| '').includes(q))
    : allFournisseurs;
  renderFournisseurs(filtered);
}

function renderFournisseurs(list) {
  if (!list.length) {
    document.getElementById('fournisseursBody').innerHTML =
      '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:30px">Aucun fournisseur trouvé</td></tr>';
    return;
  }

  document.getElementById('fournisseursBody').innerHTML = list.map(f => `
    <tr>
      <td>
        <div style="font-weight:600">${f.nom}</div>
        ${f.ville ? `<div style="font-size:11px;color:var(--muted)">📍 ${f.ville}</div>` : ''}
      </td>
      <td>${f.contact || '—'}</td>
      <td>${f.telephone
            ? `<a href="tel:${f.telephone}" style="color:var(--ocean);text-decoration:none">📞 ${f.telephone}</a>`
            : '—'}</td>
      <td>${f.email
            ? `<a href="mailto:${f.email}" style="color:var(--ocean);text-decoration:none">✉️ ${f.email}</a>`
            : '—'}</td>
      <td>
        <span class="badge info">${f.nb_commandes} commande${f.nb_commandes > 1 ? 's' : ''}</span>
      </td>
      <td style="font-family:monospace;font-weight:600">
        ${fmt(f.ca_total)} <span style="font-weight:400;color:var(--muted)">FCFA</span>
      </td>
      <td>
        <div class="action-btns">
          <button class="btn btn-sm btn-outline" title="Voir la fiche"
                  onclick="voirFicheFournisseur(${f.id})">👁️</button>
          <button class="btn btn-sm btn-outline" title="Modifier"
                  onclick='editFournisseur(${JSON.stringify(f).replace(/'/g,"&#39;")})'>✏️</button>
          <button class="btn btn-sm btn-outline" title="Imprimer fiche"
                  onclick="imprimerFicheFournisseurId(${f.id})">🖨️</button>
          <button class="btn btn-sm btn-danger" title="Supprimer"
                  onclick="demanderSuppression(${f.id}, '${f.nom.replace(/'/g,"\\'")}')">🗑️</button>
        </div>
      </td>
    </tr>
  `).join('');
}

// ── Ouvrir modal nouveau ──────────────────────────────────────
function ouvrirModalFournisseur() {
  document.getElementById('modalFournisseurTitle').textContent = 'Nouveau fournisseur';
  document.getElementById('fournisseurId').value = '';
  document.getElementById('formFournisseur').reset();
  document.getElementById('btnFicheImpression').style.display = 'none';
  document.getElementById('btnSaveFournisseurTxt').textContent = 'Enregistrer';
  clearFournisseurErrors();
  openModal('modalFournisseur');
  setTimeout(() => document.getElementById('fournNom').focus(), 100);
}

// ── Ouvrir modal édition ──────────────────────────────────────
function editFournisseur(f) {
  document.getElementById('modalFournisseurTitle').textContent = 'Modifier le fournisseur';
  document.getElementById('fournisseurId').value = f.id;
  document.getElementById('fournNom').value     = f.nom      || '';
  document.getElementById('fournContact').value = f.contact  || '';
  document.getElementById('fournTel').value     = f.telephone|| '';
  document.getElementById('fournEmail').value   = f.email    || '';
  document.getElementById('fournVille').value   = f.ville    || '';
  document.getElementById('fournAdresse').value = f.adresse  || '';
  document.getElementById('fournNotes').value   = f.notes    || '';
  document.getElementById('btnFicheImpression').style.display = 'inline-flex';
  document.getElementById('btnSaveFournisseurTxt').textContent = 'Mettre à jour';
  clearFournisseurErrors();
  openModal('modalFournisseur');
}

// ── Validation ────────────────────────────────────────────────
function clearFournisseurErrors() {
  document.querySelectorAll('#formFournisseur .field-error').forEach(el => el.textContent = '');
  document.querySelectorAll('#formFournisseur .form-control').forEach(el => {
    el.classList.remove('invalid', 'valid');
  });
}

function validerFournisseur() {
  let ok = true;
  const nom   = document.getElementById('fournNom').value.trim();
  const email = document.getElementById('fournEmail').value.trim();

  if (!nom) {
    document.getElementById('errFournNom').textContent = 'Le nom est obligatoire';
    document.getElementById('fournNom').classList.add('invalid');
    ok = false;
  } else {
    document.getElementById('fournNom').classList.add('valid');
  }

  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    document.getElementById('errFournEmail').textContent = 'Email invalide';
    document.getElementById('fournEmail').classList.add('invalid');
    ok = false;
  } else if (email) {
    document.getElementById('fournEmail').classList.add('valid');
  }

  return ok;
}

// ── Sauvegarde (création + modification) ─────────────────────
document.getElementById('formFournisseur').addEventListener('submit', async e => {
  e.preventDefault();
  clearFournisseurErrors();

  if (!validerFournisseur()) return;

  const btn = document.getElementById('btnSaveFournisseur');
  btn.disabled = true;
  btn.innerHTML = '<span style="opacity:0.6">Enregistrement...</span>';

  const fd     = new FormData(e.target);
  const body   = Object.fromEntries(fd.entries());
  const isEdit = !!body.id;

  // Nettoyer les champs vides optionnels
  ['contact','telephone','email','ville','adresse','notes'].forEach(k => {
    if (!body[k]) delete body[k];
  });

  try {
    const res  = await fetch(`${API}/fournisseurs/index.php`, {
      method: isEdit ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      closeModal('modalFournisseur');
      e.target.reset();
      document.getElementById('fournisseurId').value = '';
      loadFournisseurs();
      showToast('success', isEdit ? '✅ Fournisseur mis à jour' : '✅ Fournisseur créé');
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.innerHTML = `<span id="btnSaveFournisseurTxt">${document.getElementById('fournisseurId').value ? 'Mettre à jour' : 'Enregistrer'}</span>`;
  }
});

// ── Suppression avec confirmation modale ─────────────────────
function demanderSuppression(id, nom) {
  fournisseurASupprimer = id;
  document.getElementById('confirmDeleteMsg').textContent =
    `Voulez-vous supprimer le fournisseur "${nom}" ?`;
  openModal('modalConfirmDelete');
}

async function confirmerSuppression() {
  if (!fournisseurASupprimer) return;

  const btn = document.getElementById('btnConfirmDelete');
  btn.disabled = true;
  btn.textContent = 'Suppression...';

  try {
    const res  = await fetch(`${API}/fournisseurs/index.php`, {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id: fournisseurASupprimer })
    });
    const data = await res.json();

    closeModal('modalConfirmDelete');

    if (data.success) {
      showToast('success', '🗑️ Fournisseur supprimé');
      loadFournisseurs();
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    fournisseurASupprimer = null;
    btn.disabled = false;
    btn.textContent = '🗑️ Supprimer';
  }
}

// ── Impression fiche fournisseur ──────────────────────────────
function voirFicheFournisseur(id) {
  const f = allFournisseurs.find(x => x.id == id);
  if (!f) return;
  editFournisseur(f); // ouvre le modal en lecture
}

function imprimerFicheFournisseurId(id) {
  const f = allFournisseurs.find(x => x.id == id);
  if (!f) return;
  _printFiche(f);
}

function imprimerFicheFournisseur() {
  const id = document.getElementById('fournisseurId').value;
  const f  = allFournisseurs.find(x => x.id == id);
  if (!f) return;
  _printFiche(f);
}

function _printFiche(f) {
  const win = window.open('', '_blank', 'width=700,height=600');
  win.document.write(`<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Fiche fournisseur — ${f.nom}</title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; margin: 0; padding: 32px; color: #0f172a; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom: 3px solid #0c4a6e; padding-bottom: 16px; margin-bottom: 24px; }
    .logo   { font-size:22px; font-weight:700; color:#0c4a6e; }
    .logo span { font-size:13px; font-weight:400; color:#64748b; display:block; }
    h1      { font-size:18px; color:#0c4a6e; margin:0 0 4px; }
    .grid   { display:grid; grid-template-columns:1fr 1fr; gap:20px; }
    .field  { margin-bottom:14px; }
    .lbl    { font-size:10px; font-weight:700; color:#64748b; text-transform:uppercase;
              letter-spacing:0.8px; margin-bottom:3px; }
    .val    { font-size:14px; padding:8px 10px; background:#f0f9ff;
              border-radius:6px; border:1px solid #e2e8f0; }
    .stat-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:12px; margin-top:20px; }
    .stat   { background:#0c4a6e; color:#fff; border-radius:8px; padding:14px;
              text-align:center; }
    .stat .n { font-size:22px; font-weight:700; font-family:monospace; }
    .stat .l { font-size:10px; opacity:0.7; margin-top:4px; }
    .notes  { background:#fef3c7; border-radius:8px; padding:14px;
              margin-top:20px; border:1px solid #fde68a; }
    footer  { margin-top:32px; padding-top:12px; border-top:1px solid #e2e8f0;
              font-size:11px; color:#94a3b8; text-align:center; }
    @media print {
      body { padding: 16px; }
      button { display:none; }
    }
  </style>
</head>
<body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro <span>Fiche Fournisseur</span></div>
    </div>
    <div style="text-align:right;font-size:12px;color:#64748b">
      Imprimé le ${new Date().toLocaleDateString('fr-FR', {day:'numeric',month:'long',year:'numeric'})}<br>
      à ${new Date().toLocaleTimeString('fr-FR', {hour:'2-digit',minute:'2-digit'})}
    </div>
  </div>

  <h1>${f.nom}</h1>

  <div class="grid">
    <div>
      <div class="field">
        <div class="lbl">Personne contact</div>
        <div class="val">${f.contact || '—'}</div>
      </div>
      <div class="field">
        <div class="lbl">Téléphone</div>
        <div class="val">${f.telephone || '—'}</div>
      </div>
      <div class="field">
        <div class="lbl">Email</div>
        <div class="val">${f.email || '—'}</div>
      </div>
    </div>
    <div>
      <div class="field">
        <div class="lbl">Ville</div>
        <div class="val">${f.ville || '—'}</div>
      </div>
      <div class="field">
        <div class="lbl">Adresse</div>
        <div class="val">${f.adresse || '—'}</div>
      </div>
    </div>
  </div>

  <div class="stat-grid">
    <div class="stat">
      <div class="n">${f.nb_commandes}</div>
      <div class="l">Commandes passées</div>
    </div>
    <div class="stat">
      <div class="n">${Math.round(f.ca_total).toLocaleString('fr-FR')} FCFA</div>
      <div class="l">Volume total achats</div>
    </div>
  </div>

  ${f.notes ? `<div class="notes"><strong>📝 Notes :</strong> ${f.notes}</div>` : ''}

  <footer>
    Document généré automatiquement par Poissonnerie Pro
  </footer>

  <script>window.onload = () => { window.print(); }<\/script>
</body>
</html>`);
  win.document.close();
}

function imprimerListeFournisseurs() {
  const liste = allFournisseurs;
  if (!liste.length) { showToast('warning', 'Aucun fournisseur à imprimer'); return; }

  const win = window.open('', '_blank', 'width=900,height=700');
  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8">
  <title>Liste des fournisseurs</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:28px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:14px; margin-bottom:20px; }
    .logo   { font-size:20px; font-weight:700; color:#0c4a6e; }
    h2      { font-size:15px; color:#64748b; margin:0; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px; text-align:left;
              font-size:10px; text-transform:uppercase; letter-spacing:0.5px; }
    td      { padding:8px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f0f9ff; }
    .total  { margin-top:16px; text-align:right; font-size:13px; color:#64748b; }
    footer  { margin-top:24px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro</div>
      <h2>Liste des fournisseurs</h2>
    </div>
    <div style="font-size:12px;color:#64748b">
      ${new Date().toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}
    </div>
  </div>
  <table>
    <thead>
      <tr>
        <th>#</th><th>Fournisseur</th><th>Contact</th>
        <th>Téléphone</th><th>Commandes</th><th>Volume achats</th>
      </tr>
    </thead>
    <tbody>
      ${liste.map((f, i) => `
        <tr>
          <td>${i + 1}</td>
          <td><strong>${f.nom}</strong>${f.ville ? `<br><small style="color:#64748b">📍 ${f.ville}</small>` : ''}</td>
          <td>${f.contact || '—'}</td>
          <td>${f.telephone || '—'}</td>
          <td style="text-align:center">${f.nb_commandes}</td>
          <td style="font-family:monospace;font-weight:600;text-align:right">
            ${Math.round(f.ca_total).toLocaleString('fr-FR')} FCFA
          </td>
        </tr>
      `).join('')}
    </tbody>
  </table>
  <div class="total">
    <strong>${liste.length} fournisseur${liste.length > 1 ? 's' : ''}</strong> —
    Volume total :
    <strong>${Math.round(liste.reduce((s,f)=>s+parseFloat(f.ca_total||0),0)).toLocaleString('fr-FR')} FCFA</strong>
  </div>
  <footer>Document généré par Poissonnerie Pro</footer>
  <script>window.onload = () => { window.print(); }<\/script>
</body></html>`);
  win.document.close();
}

// ================================================================
//  UTILISATEURS — CRUD COMPLET
// ================================================================
//let utilisateursData = [], userVue = 'grille', userCourant = null;

const ROLES_INFO = {
  super_admin : { label:'Super Admin', emoji:'👑', color:'var(--coral)',
    desc:'Accès total à toutes les fonctionnalités et tous les magasins.' },
  admin       : { label:'Administrateur', emoji:'⚙️', color:'var(--coral)',
    desc:'Gestion complète : produits, ventes, utilisateurs, rapports.' },
  gerant      : { label:'Gérant', emoji:'📋', color:'var(--amber)',
    desc:'Gestion des ventes, produits, approvisionnements et rapports. Pas de gestion des utilisateurs.' },
  vendeur     : { label:'Vendeur', emoji:'🛒', color:'var(--wave)',
    desc:'Ventes uniquement. Peut voir les produits et son historique de ventes.' },
};

const avatarColor = role => ({
  super_admin:'#ef4444', admin:'#f97316', gerant:'#f59e0b', vendeur:'#0ea5e9'
})[role] || '#64748b';

// ── Chargement ────────────────────────────────────────────────
async function loadUtilisateurs() {
  try {
    const res  = await fetch(`${API}/utilisateurs/index.php`);
    const data = await res.json();
    utilisateursData = data.data?.utilisateurs || [];

    // KPIs
    const actifs   = utilisateursData.filter(u => u.actif).length;
    const inactifs = utilisateursData.filter(u => !u.actif).length;
    const vendeurs = utilisateursData.filter(u => u.role === 'vendeur').length;
    document.getElementById('kpiUserTotal').textContent   = utilisateursData.length;
    document.getElementById('kpiUserActifs').textContent  = actifs;
    document.getElementById('kpiUserVendeurs').textContent= vendeurs;
    document.getElementById('kpiUserInactifs').textContent= inactifs;

    renderUtilisateurs(utilisateursData);

  } catch(e) {
    showToast('error', '❌ Erreur chargement utilisateurs');
  }
}

function filtrerUtilisateurs(q = '') {
  const search  = q || document.querySelector('#page-utilisateurs input[type=text]')?.value || '';
  const role    = document.getElementById('filterRole').value;
  const statut  = document.getElementById('filterStatutUser').value;

  let filtered = utilisateursData;
  if (search) {
    const ql = search.toLowerCase();
    filtered = filtered.filter(u =>
      u.nom.toLowerCase().includes(ql) ||
      (u.prenom  || '').toLowerCase().includes(ql) ||
      (u.email   || '').toLowerCase().includes(ql)
    );
  }
  if (role)   filtered = filtered.filter(u => u.role === role);
  if (statut !== '') filtered = filtered.filter(u => String(u.actif) === statut);

  renderUtilisateurs(filtered);
}

function renderUtilisateurs(list) {
  document.getElementById('userCount').textContent =
    `— ${list.length} utilisateur${list.length > 1 ? 's' : ''}`;

  userVue === 'grille'
    ? renderUsersGrille(list)
    : renderUsersListe(list);
}

// ── Vue grille ────────────────────────────────────────────────
function renderUsersGrille(list) {
  document.getElementById('userGrille').style.display = 'grid';
  document.getElementById('userListeWrap').style.display = 'none';

  if (!list.length) {
    document.getElementById('userGrille').innerHTML =
      '<p style="color:var(--muted);grid-column:1/-1;text-align:center;padding:30px">Aucun utilisateur</p>';
    return;
  }

  document.getElementById('userGrille').innerHTML = list.map(u => {
    const ri      = ROLES_INFO[u.role] || ROLES_INFO.vendeur;
    const initials= (u.nom[0] + (u.prenom?.[0] || '')).toUpperCase();
    const lastLogin= u.dernier_login
      ? new Date(u.dernier_login).toLocaleDateString('fr-FR')
      : 'Jamais connecté';

    return `
      <div class="user-card ${u.role} ${u.actif ? '' : 'inactif'}">
        <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:12px">
          <div class="user-avatar-lg"
               style="background:${avatarColor(u.role)}">
            ${initials}
          </div>
          <div style="flex:1;min-width:0">
            <div style="font-weight:700;font-size:14px;
                        white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              ${u.nom} ${u.prenom || ''}
            </div>
            <div style="font-size:11px;color:var(--muted);
                        white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
              ${u.email}
            </div>
            <div style="margin-top:4px;display:flex;gap:5px;align-items:center">
              <span class="badge"
                    style="background:${avatarColor(u.role)}22;
                           color:${avatarColor(u.role)}">
                ${ri.emoji} ${ri.label}
              </span>
              <span class="badge ${u.actif ? 'success' : 'danger'}">
                ${u.actif ? 'Actif' : 'Inactif'}
              </span>
            </div>
          </div>
        </div>

        <div style="font-size:11px;color:var(--muted);margin-bottom:12px">
          🕐 Dernier login : ${lastLogin}
          ${u.poste ? `<br>💼 ${u.poste}` : ''}
        </div>

        <div style="display:flex;gap:6px">
          <button class="btn btn-sm btn-outline" style="flex:1"
                  onclick='voirFicheUser(${JSON.stringify(u).replace(/'/g,"&#39;")})'>
            👁️ Fiche
          </button>
          <button class="btn btn-sm btn-outline"
                  onclick='editUtilisateur(${JSON.stringify(u).replace(/'/g,"&#39;")})'>
            ✏️
          </button>
          <button class="btn btn-sm ${u.actif ? 'btn-danger' : 'btn-outline'}"
                  onclick="toggleUserActif(${u.id},'${(u.nom+' '+(u.prenom||'')).trim()}',${u.actif})">
            ${u.actif ? '🔴' : '✅'}
          </button>
        </div>
      </div>`;
  }).join('');
}

// ── Vue liste ─────────────────────────────────────────────────
function renderUsersListe(list) {
  document.getElementById('userGrille').style.display = 'none';
  document.getElementById('userListeWrap').style.display = 'block';

  if (!list.length) {
    document.getElementById('utilisateursBody').innerHTML =
      '<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:30px">Aucun utilisateur</td></tr>';
    return;
  }

  document.getElementById('utilisateursBody').innerHTML = list.map(u => {
    const ri      = ROLES_INFO[u.role] || ROLES_INFO.vendeur;
    const initials= (u.nom[0] + (u.prenom?.[0] || '')).toUpperCase();

    return `<tr>
      <td>
        <div style="display:flex;align-items:center;gap:10px">
          <div style="width:32px;height:32px;border-radius:50%;
                      background:${avatarColor(u.role)};
                      display:flex;align-items:center;justify-content:center;
                      font-size:12px;font-weight:700;color:#fff;flex-shrink:0">
            ${initials}
          </div>
          <div>
            <div style="font-weight:600">${u.nom} ${u.prenom || ''}</div>
            ${u.poste ? `<div style="font-size:11px;color:var(--muted)">${u.poste}</div>` : ''}
          </div>
        </div>
      </td>
      <td style="font-size:12px">${u.email}</td>
      <td>
        <span class="badge"
              style="background:${avatarColor(u.role)}22;color:${avatarColor(u.role)}">
          ${ri.emoji} ${ri.label}
        </span>
      </td>
      <td><span class="badge ${u.actif ? 'success' : 'danger'}">
        ${u.actif ? '✅ Actif' : '🔴 Inactif'}
      </span></td>
      <td style="font-size:11px;color:var(--muted)">
        ${u.dernier_login
          ? new Date(u.dernier_login).toLocaleString('fr-FR',
              {day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'})
          : 'Jamais'}
      </td>
      <td>
        <div class="action-btns">
          <button class="btn btn-sm btn-outline" title="Voir fiche"
                  onclick='voirFicheUser(${JSON.stringify(u).replace(/'/g,"&#39;")})'>👁️</button>
          <button class="btn btn-sm btn-outline" title="Modifier"
                  onclick='editUtilisateur(${JSON.stringify(u).replace(/'/g,"&#39;")})'>✏️</button>
          <button class="btn btn-sm btn-outline" title="Imprimer fiche"
                  onclick='imprimerFicheUserObj(${JSON.stringify(u).replace(/'/g,"&#39;")})'>🖨️</button>
          <button class="btn btn-sm ${u.actif ? 'btn-danger' : 'btn-outline'}"
                  title="${u.actif ? 'Désactiver' : 'Réactiver'}"
                  onclick="toggleUserActif(${u.id},'${(u.nom+' '+(u.prenom||'')).trim()}',${u.actif})">
            ${u.actif ? '🔴 Désactiver' : '✅ Réactiver'}
          </button>
        </div>
      </td>
    </tr>`;
  }).join('');
}

// ── Switcher vue ──────────────────────────────────────────────
function setUserVue(vue) {
  userVue = vue;
  document.getElementById('btnUserVueGrille').style.background =
    vue === 'grille' ? 'var(--foam)' : '';
  document.getElementById('btnUserVueListe').style.background =
    vue === 'liste' ? 'var(--foam)' : '';
  renderUtilisateurs(utilisateursData);
}

// ── Onglets modal ─────────────────────────────────────────────
function switchTabUser(tab) {
  ['tabUserInfos','tabUserAcces'].forEach(t => {
    document.getElementById(t).style.display = t === tab ? 'block' : 'none';
  });
  document.querySelectorAll('#modalUtilisateur .tab-btn').forEach((b, i) => {
    b.classList.toggle('active',
      (i === 0 && tab === 'tabUserInfos') ||
      (i === 1 && tab === 'tabUserAcces')
    );
  });
  // Mettre à jour l'explication du rôle
  if (tab === 'tabUserAcces') updateRoleExplication();
}

function updateRoleExplication() {
  const role = document.getElementById('userRole').value;
  const ri   = ROLES_INFO[role] || ROLES_INFO.vendeur;
  document.getElementById('roleExplication').innerHTML = `
    <div style="display:flex;align-items:center;gap:10px">
      <span style="font-size:24px">${ri.emoji}</span>
      <div>
        <div style="font-weight:600;color:var(--ocean)">${ri.label}</div>
        <div style="font-size:12px;color:var(--muted);margin-top:2px">${ri.desc}</div>
      </div>
    </div>`;
}

document.getElementById('userRole')?.addEventListener('change', updateRoleExplication);

// ── Mot de passe ──────────────────────────────────────────────
function evaluerMdp(val) {
  const wrap = document.getElementById('mdpForceWrap');
  const bar  = document.getElementById('mdpForceBarre');
  const txt  = document.getElementById('mdpForceTxt');

  if (!val) { wrap.style.display = 'none'; return; }
  wrap.style.display = 'block';

  let score = 0;
  if (val.length >= 6)  score++;
  if (val.length >= 10) score++;
  if (/[A-Z]/.test(val)) score++;
  if (/[0-9]/.test(val)) score++;
  if (/[^A-Za-z0-9]/.test(val)) score++;

  const niveaux = [
    { label:'Très faible', color:'#ef4444', w:'20%' },
    { label:'Faible',      color:'#f97316', w:'40%' },
    { label:'Moyen',       color:'#f59e0b', w:'60%' },
    { label:'Fort',        color:'#22c55e', w:'80%' },
    { label:'Très fort',   color:'#0ea5e9', w:'100%' },
  ];
  const n = niveaux[Math.min(score, 4)];
  bar.style.width      = n.w;
  bar.style.background = n.color;
  txt.textContent      = n.label;
  txt.style.color      = n.color;
}

function toggleMdpVisibilite() {
  const inp = document.getElementById('mdpField');
  const btn = document.getElementById('btnToggleMdp');
  inp.type  = inp.type === 'password' ? 'text' : 'password';
  btn.textContent = inp.type === 'password' ? '👁️' : '🙈';
}

// ── Ouvrir modal nouveau ──────────────────────────────────────
function ouvrirModalUtilisateur() {
  document.getElementById('modalUtilisateurTitle').textContent = 'Nouvel utilisateur';
  document.getElementById('utilisateurId').value = '';
  document.getElementById('formUtilisateur').reset();
  document.getElementById('actifGroup').style.display   = 'none';
  document.getElementById('mdpConfirmGroup').style.display = 'block';
  document.getElementById('mdpLabel').innerHTML =
    'Mot de passe * <span style="font-weight:400;color:var(--muted)">(minimum 6 caractères)</span>';
  document.getElementById('mdpField').setAttribute('required', '');
  document.getElementById('mdpForceWrap').style.display = 'none';
  clearUserErrors();
  switchTabUser('tabUserInfos');
  updateRoleExplication();
  openModal('modalUtilisateur');
  setTimeout(() => document.getElementById('userNom').focus(), 100);
}

// ── Édition ───────────────────────────────────────────────────
function editUtilisateur(u) {
  document.getElementById('modalUtilisateurTitle').textContent = 'Modifier l\'utilisateur';
  document.getElementById('utilisateurId').value = u.id;
  document.getElementById('userNom').value    = u.nom      || '';
  document.getElementById('userPrenom').value = u.prenom   || '';
  document.getElementById('userEmail').value  = u.email    || '';
  document.getElementById('userTel').value    = u.telephone|| '';
  document.getElementById('userPoste').value  = u.poste    || '';
  document.getElementById('userRole').value   = u.role     || 'vendeur';
  document.getElementById('userActif').value  = u.actif    ? '1' : '0';
  document.getElementById('actifGroup').style.display     = 'block';
  document.getElementById('mdpConfirmGroup').style.display = 'block';
  document.getElementById('mdpLabel').innerHTML =
    'Nouveau mot de passe <span style="font-weight:400;color:var(--muted)">(vide = inchangé)</span>';
  document.getElementById('mdpField').removeAttribute('required');
  document.getElementById('mdpForceWrap').style.display = 'none';
  clearUserErrors();
  switchTabUser('tabUserInfos');
  updateRoleExplication();
  openModal('modalUtilisateur');
}

// ── Validation ────────────────────────────────────────────────
function clearUserErrors() {
  document.querySelectorAll('#formUtilisateur .field-error')
    .forEach(el => el.textContent = '');
  document.querySelectorAll('#formUtilisateur .form-control')
    .forEach(el => el.classList.remove('invalid','valid'));
}

function validerUtilisateur() {
  let ok = true;
  const nom   = document.getElementById('userNom').value.trim();
  const email = document.getElementById('userEmail').value.trim();
  const mdp   = document.getElementById('mdpField').value;
  const conf  = document.getElementById('mdpConfirm').value;
  const isEdit= !!document.getElementById('utilisateurId').value;

  if (!nom) {
    document.getElementById('errUserNom').textContent = 'Le nom est obligatoire';
    document.getElementById('userNom').classList.add('invalid');
    switchTabUser('tabUserInfos'); ok = false;
  }
  if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    document.getElementById('errUserEmail').textContent = 'Email invalide';
    document.getElementById('userEmail').classList.add('invalid');
    if (ok) switchTabUser('tabUserInfos'); ok = false;
  }
  if (!isEdit && mdp.length < 6) {
    document.getElementById('errUserMdp').textContent = 'Minimum 6 caractères';
    document.getElementById('mdpField').classList.add('invalid');
    if (ok) switchTabUser('tabUserAcces'); ok = false;
  }
  if (mdp && mdp !== conf) {
    document.getElementById('errUserMdpConfirm').textContent =
      'Les mots de passe ne correspondent pas';
    document.getElementById('mdpConfirm').classList.add('invalid');
    if (ok) switchTabUser('tabUserAcces'); ok = false;
  }
  return ok;
}

// ── Sauvegarde ────────────────────────────────────────────────
document.getElementById('formUtilisateur').addEventListener('submit', async e => {
  e.preventDefault();
  clearUserErrors();
  if (!validerUtilisateur()) return;

  const btn  = document.getElementById('btnSaveUser');
  btn.disabled = true; btn.textContent = 'Enregistrement...';

  const fd     = new FormData(e.target);
  const body   = Object.fromEntries(fd.entries());
  const isEdit = !!body.id;

  // Ne pas envoyer le mdp vide en édition
  if (isEdit && !body.mot_de_passe) delete body.mot_de_passe;
  if (isEdit) body.actif = parseInt(body.actif);

  // Nettoyer champs optionnels vides
  ['prenom','telephone','poste'].forEach(k => {
    if (!body[k]) delete body[k];
  });

  try {
    const res  = await fetch(`${API}/utilisateurs/index.php`, {
      method: isEdit ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body)
    });
    const data = await res.json();

    if (data.success) {
      closeModal('modalUtilisateur');
      e.target.reset();
      document.getElementById('utilisateurId').value = '';
      loadUtilisateurs();
      showToast('success', isEdit
        ? '✅ Utilisateur mis à jour'
        : '✅ Utilisateur créé — il peut maintenant se connecter');
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(err) {
    showToast('error', '❌ Erreur réseau');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Enregistrer';
  }
});

// ── Activer / Désactiver ──────────────────────────────────────
async function toggleUserActif(id, nom, actifActuel) {
  const action   = actifActuel ? 'désactiver' : 'réactiver';
  const nouvelEtat = actifActuel ? 0 : 1;

  document.getElementById('confirmDeleteMsg').textContent =
    `${actifActuel ? '🔴 Désactiver' : '✅ Réactiver'} le compte de "${nom}" ?
    ${actifActuel ? 'Il ne pourra plus se connecter.' : 'Il pourra de nouveau se connecter.'}`;

  document.getElementById('btnConfirmDelete').style.background =
    actifActuel ? 'var(--red)' : 'var(--green)';
  document.getElementById('btnConfirmDelete').textContent =
    actifActuel ? '🔴 Désactiver' : '✅ Réactiver';

  document.getElementById('btnConfirmDelete').onclick = async () => {
    const btn = document.getElementById('btnConfirmDelete');
    btn.disabled = true;

    try {
      const res  = await fetch(`${API}/utilisateurs/index.php`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id, actif: nouvelEtat })
      });
      const data = await res.json();
      closeModal('modalConfirmDelete');
      if (data.success) {
        showToast('success', `✅ Compte ${action === 'désactiver' ? 'désactivé' : 'réactivé'}`);
        loadUtilisateurs();
      } else {
        showToast('error', '❌ ' + data.message);
      }
    } catch(err) {
      showToast('error', '❌ Erreur réseau');
    } finally {
      btn.disabled = false;
      btn.style.background = 'var(--red)';
      btn.textContent = '🗑️ Supprimer';
      btn.onclick = confirmerSuppression;
    }
  };

  openModal('modalConfirmDelete');
}

// ── Fiche utilisateur ─────────────────────────────────────────
function voirFicheUser(u) {
  userCourant = u;
  const ri      = ROLES_INFO[u.role] || ROLES_INFO.vendeur;
  const initials= (u.nom[0] + (u.prenom?.[0] || '')).toUpperCase();
  const lastLogin= u.dernier_login
    ? new Date(u.dernier_login).toLocaleString('fr-FR')
    : 'Jamais connecté';

  document.getElementById('modalUserFicheContent').innerHTML = `
    <div style="text-align:center;margin-bottom:20px">
      <div class="user-avatar-lg"
           style="background:${avatarColor(u.role)};
                  width:72px;height:72px;font-size:26px;margin:0 auto 12px">
        ${initials}
      </div>
      <div style="font-size:20px;font-weight:700">${u.nom} ${u.prenom || ''}</div>
      <div style="font-size:13px;color:var(--muted)">${u.email}</div>
      <div style="margin-top:8px;display:flex;gap:6px;justify-content:center">
        <span class="badge"
              style="background:${avatarColor(u.role)}22;color:${avatarColor(u.role)}">
          ${ri.emoji} ${ri.label}
        </span>
        <span class="badge ${u.actif ? 'success' : 'danger'}">
          ${u.actif ? '✅ Actif' : '🔴 Inactif'}
        </span>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      ${[
        ['📞 Téléphone',      u.telephone    || '—'],
        ['💼 Poste',          u.poste        || '—'],
        ['🕐 Dernier login',  lastLogin],
        //['🏪 Magasin',        '${_SESSION["magasin_nom"] ?? ""}'],
        ['🏪 Magasin', u.magasin_nom || '—'],
      ].map(([lbl,val]) => `
        <div style="background:#f8fafc;border-radius:8px;padding:10px">
          <div style="font-size:10px;font-weight:700;color:var(--muted);
                      text-transform:uppercase;letter-spacing:0.8px;margin-bottom:3px">
            ${lbl}
          </div>
          <div style="font-size:13px;font-weight:500">${val}</div>
        </div>`).join('')}
    </div>

    <div style="display:flex;gap:8px;margin-top:16px">
      <button class="btn btn-outline" style="flex:1"
              onclick="closeModal('modalUserFiche');
                       editUtilisateur(${JSON.stringify(u).replace(/'/g,"&#39;")})">
        ✏️ Modifier
      </button>
      <button class="btn btn-outline"
              onclick='imprimerFicheUserObj(${JSON.stringify(u).replace(/'/g,"&#39;")})'>
        🖨️ Imprimer
      </button>
    </div>`;

  openModal('modalUserFiche');
}

// ── Impression fiche ──────────────────────────────────────────
function imprimerFicheUser() {
  if (userCourant) imprimerFicheUserObj(userCourant);
}

function imprimerFicheUserObj(u) {
  const ri      = ROLES_INFO[u.role] || ROLES_INFO.vendeur;
  const initials= (u.nom[0] + (u.prenom?.[0] || '')).toUpperCase();
  const win     = window.open('', '_blank', 'width:650,height:500');

  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Fiche utilisateur — ${u.nom}</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:28px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:flex-start;
              border-bottom:3px solid #0c4a6e; padding-bottom:14px; margin-bottom:20px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    .avatar { width:60px; height:60px; border-radius:50%;
              background:${avatarColor(u.role)}; color:#fff;
              display:flex; align-items:center; justify-content:center;
              font-size:22px; font-weight:700; margin:0 auto 12px; }
    .center { text-align:center; }
    .grid   { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:16px; }
    .field  { background:#f0f9ff; border-radius:8px; padding:10px; }
    .lbl    { font-size:10px; font-weight:700; color:#64748b;
              text-transform:uppercase; letter-spacing:0.8px; margin-bottom:3px; }
    .val    { font-size:14px; font-weight:500; }
    .badge  { display:inline-block; padding:3px 12px; border-radius:20px;
              font-size:12px; font-weight:700; margin:2px; }
    footer  { margin-top:24px; font-size:10px; color:#94a3b8;
              text-align:center; border-top:1px solid #e2e8f0; padding-top:10px; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div class="logo">🐟 Poissonnerie Pro <span style="font-size:13px;font-weight:400;color:#64748b">— Fiche utilisateur</span></div>
    <div style="font-size:12px;color:#64748b">
      ${new Date().toLocaleDateString('fr-FR',{day:'numeric',month:'long',year:'numeric'})}
    </div>
  </div>

  <div class="center">
    <div class="avatar">${initials}</div>
    <div style="font-size:22px;font-weight:700">${u.nom} ${u.prenom||''}</div>
    <div style="font-size:13px;color:#64748b;margin:4px 0">${u.email}</div>
    <span class="badge" style="background:${avatarColor(u.role)}22;color:${avatarColor(u.role)}">
      ${ri.emoji} ${ri.label}
    </span>
    <span class="badge" style="background:${u.actif?'#dcfce7':'#fee2e2'};
      color:${u.actif?'#166534':'#991b1b'}">
      ${u.actif ? '✅ Actif' : '🔴 Inactif'}
    </span>
  </div>

  <div class="grid">
    <div class="field">
      <div class="lbl">Téléphone</div>
      <div class="val">${u.telephone||'—'}</div>
    </div>
    <div class="field">
      <div class="lbl">Poste / Fonction</div>
      <div class="val">${u.poste||'—'}</div>
    </div>
    <div class="field">
      <div class="lbl">Dernier login</div>
      <div class="val">${u.dernier_login
        ? new Date(u.dernier_login).toLocaleString('fr-FR') : 'Jamais'}</div>
    </div>
    <div class="field">
      <div class="lbl">Permissions</div>
      <div class="val" style="font-size:12px">${ri.desc}</div>
    </div>
  </div>

  <footer>Document généré par Poissonnerie Pro</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// ── Impression liste ──────────────────────────────────────────
function imprimerListeUtilisateurs() {
  const list = utilisateursData;
  if (!list.length) { showToast('warning', 'Aucun utilisateur'); return; }
  const win = window.open('', '_blank', 'width:900,height:700');

  win.document.write(`<!DOCTYPE html>
<html lang="fr"><head>
  <meta charset="UTF-8"><title>Liste utilisateurs</title>
  <style>
    body { font-family:'Segoe UI',Arial,sans-serif; margin:0; padding:24px; color:#0f172a; }
    .header { display:flex; justify-content:space-between; align-items:center;
              border-bottom:3px solid #0c4a6e; padding-bottom:12px; margin-bottom:18px; }
    .logo   { font-size:18px; font-weight:700; color:#0c4a6e; }
    table   { width:100%; border-collapse:collapse; font-size:12px; }
    th      { background:#0c4a6e; color:#fff; padding:8px 10px;
              font-size:10px; text-transform:uppercase; text-align:left; }
    td      { padding:8px 10px; border-bottom:1px solid #e2e8f0; }
    tr:nth-child(even) td { background:#f0f9ff; }
    .badge  { padding:2px 8px; border-radius:10px; font-size:10px; font-weight:700; }
    footer  { margin-top:18px; font-size:10px; color:#94a3b8; text-align:center; }
    @media print { button { display:none; } }
  </style>
</head><body>
  <div class="header">
    <div>
      <div class="logo">🐟 Poissonnerie Pro — Utilisateurs</div>
      <div style="font-size:12px;color:#64748b">
        ${list.length} compte${list.length>1?'s':''}
      </div>
    </div>
    <div style="font-size:12px;color:#64748b">
      ${new Date().toLocaleDateString('fr-FR')}
    </div>
  </div>
  <table>
    <thead><tr>
      <th>Nom</th><th>Email</th><th>Rôle</th>
      <th>Statut</th><th>Dernier login</th>
    </tr></thead>
    <tbody>
      ${list.map(u => {
        const ri = ROLES_INFO[u.role] || ROLES_INFO.vendeur;
        return `<tr>
          <td><strong>${u.nom} ${u.prenom||''}</strong>
              ${u.poste?`<br><small style="color:#64748b">${u.poste}</small>`:''}
          </td>
          <td>${u.email}</td>
          <td>${ri.emoji} ${ri.label}</td>
          <td><span class="badge"
            style="background:${u.actif?'#dcfce7':'#fee2e2'};
                   color:${u.actif?'#166534':'#991b1b'}">
            ${u.actif?'Actif':'Inactif'}
          </span></td>
          <td style="font-size:11px">
            ${u.dernier_login
              ? new Date(u.dernier_login).toLocaleDateString('fr-FR')
              : 'Jamais'}
          </td>
        </tr>`;
      }).join('')}
    </tbody>
  </table>
  <footer>Généré par Poissonnerie Pro · ${new Date().toLocaleDateString('fr-FR')}</footer>
  <script>window.onload=()=>window.print()<\/script>
</body></html>`);
  win.document.close();
}

// A enlever -debut
// ================================================================
//  EXPORTS & BACKUP
// ================================================================
function toggleExport(e) {
  e.stopPropagation();
  const m=document.getElementById('exportMenu');
  m.style.display=m.style.display==='none'?'block':'none';
}
document.addEventListener('click',()=>{ document.getElementById('exportMenu').style.display='none'; });
function exportVentes() {
  const d1=new Date(); d1.setDate(1); const d2=new Date();
  const f=d=>d.toISOString().substring(0,10);
  location.href=`${API}/exports/excel.php?type=ventes&debut=${f(d1)}&fin=${f(d2)}`;
}
function exportComplet() {
  const d1=new Date(); d1.setMonth(d1.getMonth()-1); const d2=new Date();
  const f=d=>d.toISOString().substring(0,10);
  location.href=`${API}/exports/excel.php?type=complet&debut=${f(d1)}&fin=${f(d2)}`;
}

// A enlever -fin

// ================================================================
//  SAUVEGARDE BDD
// ================================================================
async function lancerSauvegarde() {
  showToast('info', '💾 Sauvegarde en cours...');
  try {
    const res  = await fetch(`${API}/backup/create.php?action=create`);
    const data = await res.json();
    if (data.success) {
      showToast('success', '✅ Sauvegarde créée : ' + (data.fichier || ''));
      if (data.url) window.open(data.url, '_blank');
    } else {
      showToast('error', '❌ ' + data.message);
    }
  } catch(e) {
    showToast('error', '❌ Erreur lors de la sauvegarde');
  }
}

// ================================================================
//  CODE-BARRES
// ================================================================
//let barcodeBuffer='', barcodeTimer=null;
document.addEventListener('keypress',e=>{
  if(e.target.tagName==='INPUT'||e.target.tagName==='TEXTAREA') return;
  clearTimeout(barcodeTimer);
  barcodeBuffer+=e.key;
  barcodeTimer=setTimeout(()=>{ if(barcodeBuffer.length>=4) searchBarcode(barcodeBuffer.trim()); barcodeBuffer=''; },100);
});
async function searchBarcode(code) {
  const res=await fetch(`${API}/produits/index.php?q=${encodeURIComponent(code)}`);
  const data=await res.json();
  const prods=data.data?.produits||[];
  const el=document.getElementById('barcodeResult');
  if(!prods.length){el.innerHTML=`<div class="toast warning" style="position:static">Produit non trouvé : "${code}"</div>`;return;}
  const p=prods[0];
  el.innerHTML=`<div style="background:var(--foam);border-radius:8px;padding:10px;display:flex;justify-content:space-between;align-items:center"><div><div style="font-weight:600">${p.nom}</div><div style="font-size:11px;color:var(--muted)">${fmt(p.prix_vente)} FCFA / ${p.unite}</div></div><button class="btn btn-sm btn-primary" onclick="addBarcodeToCart(${p.id})">+ Panier</button></div>`;
  if(document.getElementById('page-ventes').classList.contains('active')){ addBarcodeToCart(p.id,p); closeModal('modalBarcode'); }
}
function addBarcodeToCart(pid,produit=null) {
  const p=produit||allProduits.find(x=>x.id==pid);
  if(!p) return;
  const ex=cart.find(c=>c.produit_id==pid);
  ex?ex.quantite++:cart.push({produit_id:p.id,nom:p.nom,prix_unitaire:p.prix_vente,quantite:1,unite:p.unite});
  renderCart(); showToast('success',`+ ${p.nom}`);
}

// ================================================================
//  SIGNALR (Phase 3 — dégradation gracieuse si API C# off)
// ================================================================
async function connectSignalR() {
  const dot = document.getElementById('rtDot');
  const st  = document.getElementById('rtStatus');

  // Si pas de HUB_URL configuré → mode polling silencieux
  if (!HUB_URL) {
    dot.style.background = '#22c55e';
    st.textContent       = 'Actif ✓';
    setInterval(loadDashboard, 60000);
    return;
  }

  // ... reste du code SignalR inchangé

  try {
    hubConnection = new signalR.HubConnectionBuilder()
      .withUrl(HUB_URL)
      .withAutomaticReconnect([0, 2000, 5000, 15000, 30000])
      .configureLogging(signalR.LogLevel.Warning)
      .build();

    hubConnection.on('NouvelleVente', v => {
      showToast('success', `✅ Nouvelle vente : ${fmt(v.TotalTtc)} FCFA`);
      loadDashboard();
    });
    hubConnection.on('StockMisAJour', d =>
      showToast('info', `📦 ${d.ProduitNom} → ${d.NouveauStock}`));
    hubConnection.on('AlerteStock', a =>
      showToast('warning', `⚠️ Stock faible : ${a.Nom}`));
    hubConnection.on('KpisUpdate', k => {
      document.getElementById('kpiCaJour').textContent   = fmt(k.CaJour);
      document.getElementById('kpiNbVentes').textContent = k.NbVentesJour;
      document.getElementById('kpiAlertes').textContent  = k.NbAlertes;
    });
    hubConnection.on('Toast', t => showToast(t.Type, t.Message));

    hubConnection.onreconnecting(() => {
      dot.style.background = '#f59e0b';
      st.textContent       = 'Reconnexion...';
    });
    hubConnection.onreconnected(() => {
      dot.style.background = '#22c55e';
      st.textContent       = 'Temps réel ✓';
    });
    hubConnection.onclose(() => {
      dot.style.background = '#ef4444';
      st.textContent       = 'Déconnecté';
    });

    await hubConnection.start();
    dot.style.background = '#22c55e';
    st.textContent       = 'Temps réel ✓';
    await hubConnection.invoke('JoinDashboard');

  } catch(_) {
    // API C# non disponible → mode polling silencieux
    hubConnection            = null;
    dot.style.background     = '#64748b';
    st.textContent           = 'Mode standard';
    setInterval(loadDashboard, 60000);
  }
}

// ================================================================
//  PWA
// ================================================================
//let deferredPrompt=null;
window.addEventListener('beforeinstallprompt',e=>{ e.preventDefault(); deferredPrompt=e; document.getElementById('btnInstall').style.display='inline-flex'; });
async function installPwa() { if(!deferredPrompt)return; deferredPrompt.prompt(); const{outcome}=await deferredPrompt.userChoice; if(outcome==='accepted'){document.getElementById('btnInstall').style.display='none';showToast('success','✅ Application installée !');}; deferredPrompt=null; }
if('serviceWorker'in navigator) navigator.serviceWorker.register('<?= APP_URL ?>/assets/sw.js').catch(()=>{});

// ================================================================
//  TOASTS
// ================================================================
function showToast(type,msg,dur=4000) {
  const c=document.getElementById('toastContainer'), t=document.createElement('div');
  t.className=`toast ${type}`; t.textContent=msg; t.onclick=()=>t.remove();
  c.appendChild(t); setTimeout(()=>t.style.opacity='0',dur-300); setTimeout(()=>t.remove(),dur);
}

// ================================================================
//  UTILITAIRES
// ================================================================
function fmt(n) { return Math.round(n).toLocaleString('fr-FR'); }

// ================================================================
//  INIT
// ================================================================
/*
document.addEventListener('DOMContentLoaded',()=>{
  const now=new Date();
  document.getElementById('dateBadge').textContent=now.toLocaleDateString('fr-FR',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
  document.getElementById('dateDebut').value=now.toISOString().substring(0,7)+'-01';
  document.getElementById('dateFin').value=now.toISOString().substring(0,10);
  document.getElementById('rapportMois').value=now.getMonth()+1;
  loadDashboard();
  connectSignalR();
});
*/
document.addEventListener('DOMContentLoaded',()=>{
  const now=new Date();
  document.getElementById('dateBadge').textContent=now.toLocaleDateString('fr-FR',{weekday:'long',day:'numeric',month:'long',year:'numeric'});
  document.getElementById('dateDebut').value=now.toISOString().substring(0,7)+'-01';
  document.getElementById('dateFin').value=now.toISOString().substring(0,10);
  document.getElementById('rapportMois').value=now.getMonth()+1;

  // ✅ Restaurer la page active depuis l'URL
  const hash = window.location.hash.replace('#', '');
  if (hash && document.getElementById('page-' + hash)) {
    const lien = document.querySelector(`nav a[onclick*="'${hash}'"]`);
    showPage(hash, lien);
  } else {
    loadDashboard();
  }

  connectSignalR();
});
</script>
<script>
async function chargerUtilisateurs() {
  try {
    const res = await fetch(`${API}/utilisateurs/`);
    const data = await res.json();

    const tbody = document.getElementById('utilisateursBody');
    tbody.innerHTML = '';

    const users = data.data.utilisateurs;

    if (!users.length) {
      tbody.innerHTML = `
        <tr>
          <td colspan="6" style="text-align:center;padding:20px">
            Aucun utilisateur
          </td>
        </tr>`;
      return;
    }

    users.forEach(u => {
      tbody.innerHTML += `
        <tr>
          <td>${u.nom} ${u.prenom ?? ''}</td>
          <td>${u.email}</td>
          <td>${u.role}</td>
          <td>${u.actif == 1 ? '✅ Actif' : '🔴 Inactif'}</td>
          <td>${u.dernier_login ?? '-'}</td>
          <td>
            <button onclick="editUser(${u.id})">✏️</button>
          </td>
        </tr>
      `;
    });

    // KPI
    document.getElementById('kpiUserTotal').textContent = users.length;
    document.getElementById('kpiUserActifs').textContent =
      users.filter(u => u.actif == 1).length;
    document.getElementById('kpiUserInactifs').textContent =
      users.filter(u => u.actif == 0).length;
    document.getElementById('kpiUserVendeurs').textContent =
      users.filter(u => u.role === 'vendeur').length;

  } catch (e) {
    console.error('Erreur chargement utilisateurs:', e);
  }
}

// 🔥 TRÈS IMPORTANT
document.addEventListener('DOMContentLoaded', chargerUtilisateurs);
</script>
</body>
</html>
