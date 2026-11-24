<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

// Si déjà connecté, rediriger
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// Charger la liste des magasins actifs
$pdo = getPDO(); // 🔥 C’EST ÇA QUI MANQUE
try {
    $stmt = $pdo->query("
        SELECT id, nom, code_magasin, ville
        FROM magasins
        WHERE actif = 1
        ORDER BY nom ASC
    ");
    $magasins = $stmt->fetchAll();
} catch (Exception $e) {
    $magasins = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Connexion — Poissonnerie Pro</title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/icons/icon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="<?= APP_URL ?>/assets/icons/icon-180.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --ocean: #0c4a6e;
    --wave:  #0ea5e9;
    --foam:  #e0f2fe;
    --sand:  #fef9c3;
    --coral: #f97316;
    --text:  #0f172a;
    --muted: #64748b;
    --bg:    #f0f9ff;
    --white: #ffffff;
    --radius: 14px;
    --shadow: 0 20px 60px rgba(12,74,110,0.15);
  }

  body {
    min-height: 100vh;
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: var(--bg);
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
  }

  .wave-bg {
    position: fixed; inset: 0; z-index: 0; overflow: hidden;
  }
  .wave-bg::before {
    content: '';
    position: absolute;
    width: 150%; height: 150%;
    top: -25%; left: -25%;
    background: radial-gradient(ellipse 80% 60% at 20% 80%, rgba(14,165,233,0.18) 0%, transparent 60%),
                radial-gradient(ellipse 60% 40% at 80% 20%, rgba(12,74,110,0.12) 0%, transparent 60%);
    animation: drift 12s ease-in-out infinite alternate;
  }
  .wave-bg::after {
    content: '';
    position: absolute;
    bottom: -40px; left: -5%;
    width: 110%; height: 200px;
    background: var(--ocean);
    clip-path: ellipse(55% 60% at 50% 100%);
    opacity: 0.08;
  }
  @keyframes drift {
    from { transform: translateX(0) rotate(0); }
    to   { transform: translateX(2%) rotate(1deg); }
  }

  .fish-deco {
    position: fixed; font-size: 48px; opacity: 0.06;
    animation: swim 20s linear infinite;
    pointer-events: none; z-index: 0;
  }
  .fish-deco:nth-child(2) { top: 20%; animation-duration: 28s; font-size: 36px; }
  .fish-deco:nth-child(3) { top: 60%; animation-duration: 22s; font-size: 56px; animation-delay: -8s; }
  @keyframes swim { from { left: -10%; } to { left: 110%; } }

  .card {
    position: relative; z-index: 1;
    width: 100%; max-width: 440px;
    margin: 20px;
    background: var(--white);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    overflow: hidden;
  }

  .card-header {
    background: var(--ocean);
    padding: 36px 40px 28px;
    text-align: center;
    position: relative;
  }
  .card-header::after {
    content: '';
    position: absolute;
    bottom: -1px; left: 0; right: 0;
    height: 24px;
    background: var(--white);
    clip-path: ellipse(55% 100% at 50% 100%);
  }

  .brand-icon {
    width: 64px; height: 64px;
    background: rgba(255,255,255,0.15);
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 28px;
    margin: 0 auto 16px;
    border: 2px solid rgba(255,255,255,0.2);
  }

  .card-header h1 { font-size: 22px; font-weight: 700; color: var(--white); }
  .card-header p  { font-size: 13px; color: rgba(255,255,255,0.65); margin-top: 4px; }

  .card-body { padding: 32px 40px 36px; }

  .alert {
    padding: 10px 14px; border-radius: 8px;
    font-size: 13px; margin-bottom: 20px; display: none;
  }
  .alert.error   { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; display:block; }
  .alert.success { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; display:block; }

  .form-group { margin-bottom: 18px; }
  label {
    display: block; font-size: 12px; font-weight: 600;
    color: var(--muted); text-transform: uppercase;
    letter-spacing: 0.6px; margin-bottom: 6px;
  }

  .input-wrap { position: relative; }
  .input-icon {
    position: absolute; left: 14px; top: 50%;
    transform: translateY(-50%);
    font-size: 16px; pointer-events: none; z-index: 1;
  }

  input, select {
    width: 100%;
    padding: 12px 14px 12px 42px;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    font-size: 14px; font-family: inherit;
    color: var(--text);
    background: #f8fafc;
    transition: all 0.2s;
    outline: none;
    appearance: none;
    -webkit-appearance: none;
  }
  input:focus, select:focus {
    border-color: var(--wave);
    background: var(--white);
    box-shadow: 0 0 0 3px rgba(14,165,233,0.12);
  }
  input::placeholder { color: #94a3b8; }

  /* Flèche custom pour le select */
  .select-wrap::after {
    content: '▾';
    position: absolute;
    right: 14px; top: 50%;
    transform: translateY(-50%);
    color: var(--muted);
    pointer-events: none;
    font-size: 14px;
  }

  /* Carte magasin sélectionné */
  #magasinInfo {
    display: none;
    margin-top: 8px;
    padding: 8px 12px;
    background: var(--foam);
    border-radius: 8px;
    font-size: 12px;
    color: var(--ocean);
    border: 1px solid #bae6fd;
  }
  #magasinInfo strong { font-weight: 700; }

  .btn-login {
    width: 100%; margin-top: 8px;
    padding: 14px;
    background: var(--ocean);
    color: var(--white);
    border: none; border-radius: 10px;
    font-family: inherit; font-size: 15px; font-weight: 600;
    cursor: pointer; transition: all 0.2s;
  }
  .btn-login:hover {
    background: #0a3d5c;
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(12,74,110,0.25);
  }
  .btn-login:active { transform: translateY(0); }
  .btn-login.loading { opacity: 0.7; pointer-events: none; }

  /* Message aucun magasin */
  .no-magasin {
    text-align: center; padding: 20px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 10px;
    color: #92400e; font-size: 13px;
    margin-bottom: 16px;
  }

  .demo-hint {
    margin-top: 24px; padding: 14px;
    background: var(--foam);
    border-radius: 10px; font-size: 12px;
    color: var(--ocean); line-height: 1.7;
  }
  .demo-hint strong { font-weight: 700; }

  .spinner {
    display: inline-block; width: 16px; height: 16px;
    border: 2px solid rgba(255,255,255,0.4);
    border-top-color: white;
    border-radius: 50%;
    animation: spin 0.6s linear infinite;
    vertical-align: middle; margin-right: 6px;
  }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>

<div class="wave-bg"></div>
<div class="fish-deco">🐟</div>
<div class="fish-deco">🐠</div>
<div class="fish-deco">🦐</div>

<div class="card">
  <div class="card-header">
    <div class="brand-icon">🐟</div>
    <h1>Poissonnerie Pro</h1>
    <p>Gestion de votre poissonnerie</p>
  </div>

  <div class="card-body">
    <div class="alert" id="alertBox"></div>

    <?php if (empty($magasins)): ?>
      <!-- Aucun magasin enregistré -->
      <div class="no-magasin">
        ⚠️ Aucun magasin actif trouvé.<br>
        Contactez votre administrateur.
      </div>
    <?php else: ?>

    <form id="loginForm">

      <!-- Liste déroulante magasins -->
      <div class="form-group">
        <label>Magasin</label>
        <div class="input-wrap select-wrap">
          <span class="input-icon">🏪</span>
          <select name="magasin_id" id="magasin_id" required
                  onchange="afficherInfoMagasin()">
            <option value="">— Sélectionnez votre magasin —</option>
            <?php foreach ($magasins as $m): ?>
              <option value="<?= $m['id'] ?>"
                      data-code="<?= htmlspecialchars($m['code_magasin']) ?>"
                      data-ville="<?= htmlspecialchars($m['ville'] ?? '') ?>">
                <?= htmlspecialchars($m['nom']) ?>
                <?= $m['ville'] ? '— ' . htmlspecialchars($m['ville']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <!-- Info magasin sélectionné -->
        <div id="magasinInfo"></div>
      </div>

      <!-- Email -->
      <div class="form-group">
        <label>Adresse e-mail</label>
        <div class="input-wrap">
          <span class="input-icon">✉️</span>
          <input type="email" name="email" id="email"
                 placeholder="vous@exemple.ci" required>
        </div>
      </div>

      <!-- Mot de passe -->
      <div class="form-group">
        <label>Mot de passe</label>
        <div class="input-wrap">
          <span class="input-icon">🔒</span>
          <input type="password" name="mot_de_passe" id="mot_de_passe"
                 placeholder="••••••••" required>
          <button type="button"
                  onclick="toggleMdp()"
                  style="position:absolute;right:12px;top:50%;
                         transform:translateY(-50%);background:none;
                         border:none;cursor:pointer;font-size:16px;
                         color:var(--muted)"
                  id="btnToggle">👁️</button>
        </div>
      </div>

      <button type="submit" class="btn-login" id="btnLogin">
        Se connecter
      </button>
    </form>

    <?php endif; ?>

    <?php if (!empty($magasins)): ?>
    <div class="demo-hint">
  <strong>Comptes de démo :</strong><br>
  <?php foreach ($magasins as $m): ?>
    🏪 <strong><?= htmlspecialchars($m['nom']) ?></strong>
    <span style="font-family:monospace;font-size:11px;color:var(--wave)">
      <?= htmlspecialchars($m['code_magasin']) ?>
    </span><br>
  <?php endforeach; ?>
  ✉️ <code>admin@port.ci</code> &nbsp;·&nbsp; 🔑 <code>Poisson@2026</code>
</div>
    <?php endif; ?>

  </div>
</div>

<script>
// ── Afficher info magasin sélectionné ────────────────────────
function afficherInfoMagasin() {
  const sel  = document.getElementById('magasin_id');
  const info = document.getElementById('magasinInfo');
  const opt  = sel.options[sel.selectedIndex];

  if (!sel.value) {
    info.style.display = 'none';
    return;
  }
  info.style.display = 'block';
  info.innerHTML =
    `🏪 <strong>${opt.text.split('—')[0].trim()}</strong>` +
    (opt.dataset.ville
      ? ` · 📍 ${opt.dataset.ville}`  : '') +
    ` · <span style="font-family:monospace;color:var(--wave)">
        ${opt.dataset.code}
      </span>`;
}

// ── Voir / masquer mot de passe ───────────────────────────────
function toggleMdp() {
  const inp = document.getElementById('mot_de_passe');
  const btn = document.getElementById('btnToggle');
  inp.type  = inp.type === 'password' ? 'text' : 'password';
  btn.textContent = inp.type === 'password' ? '👁️' : '🙈';
}

// ── Soumission formulaire ─────────────────────────────────────
document.getElementById('loginForm')?.addEventListener('submit', async function(e) {
  e.preventDefault();
  

  const btn      = document.getElementById('btnLogin');
  const alertBox = document.getElementById('alertBox');
  const magasinId= document.getElementById('magasin_id').value;

  if (!magasinId) {
    alertBox.className   = 'alert error';
    alertBox.textContent = '⚠️ Veuillez sélectionner un magasin';
    return;
  }

  btn.classList.add('loading');
  btn.innerHTML    = '<span class="spinner"></span>Connexion...';
  alertBox.className   = 'alert';
  alertBox.textContent = '';

  const body = {
    magasin_id   : parseInt(magasinId),
    email        : document.getElementById('email').value.trim(),
    mot_de_passe : document.getElementById('mot_de_passe').value,
  };

  try {
    const res  = await fetch('<?= APP_URL ?>/api/auth/login.php', {
      method : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body   : JSON.stringify(body),
    });
    const data = await res.json();

    if (data.success) {
      alertBox.className   = 'alert success';
      alertBox.textContent = '✅ ' + data.message;
      setTimeout(() => window.location.href = data.data.redirect, 600);
    } else {
      alertBox.className   = 'alert error';
      alertBox.textContent = '⚠️ ' + data.message;
      btn.classList.remove('loading');
      btn.innerHTML = 'Se connecter';
    }
  } catch (err) {
    alertBox.className   = 'alert error';
    alertBox.textContent = '❌ Erreur réseau. Vérifiez votre connexion.';
    btn.classList.remove('loading');
    btn.innerHTML = 'Se connecter';
  }
});
</script>
</body>
</html>