<?php
// ============================================================
//  views/change_password.php
//  Page affichée à la première connexion
// ============================================================
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
requireLogin();

// Si l'utilisateur n'a pas besoin de changer son mot de passe → dashboard
if (empty($_SESSION['must_change_password'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Changer mon mot de passe — Poissonnerie Pro</title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/icons/icon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="<?= APP_URL ?>/assets/icons/icon-180.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Mono:wght@400;700&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --ocean: #0c4a6e; --wave: #0ea5e9; --foam: #e0f2fe;
    --green: #22c55e; --red: #ef4444; --amber: #f59e0b;
    --text: #0f172a; --muted: #64748b;
    --bg: #f0f9ff; --white: #ffffff;
  }

  body {
    min-height: 100vh;
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: var(--bg);
    display: flex; align-items: center; justify-content: center;
    position: relative; overflow: hidden;
  }

  /* Même fond animé que login */
  .wave-bg { position: fixed; inset: 0; z-index: 0; overflow: hidden; }
  .wave-bg::before {
    content: '';
    position: absolute; width: 150%; height: 150%; top: -25%; left: -25%;
    background:
      radial-gradient(ellipse 80% 60% at 20% 80%, rgba(14,165,233,0.18) 0%, transparent 60%),
      radial-gradient(ellipse 60% 40% at 80% 20%, rgba(12,74,110,0.12) 0%, transparent 60%);
    animation: drift 12s ease-in-out infinite alternate;
  }
  @keyframes drift {
    from { transform: translateX(0) rotate(0); }
    to   { transform: translateX(2%) rotate(1deg); }
  }

  .card {
    position: relative; z-index: 1;
    width: 100%; max-width: 460px; margin: 20px;
    background: var(--white);
    border-radius: 14px;
    box-shadow: 0 20px 60px rgba(12,74,110,0.15);
    overflow: hidden;
  }

  /* Bannière d'avertissement */
  .card-warning {
    background: linear-gradient(135deg, #f97316, #fb923c);
    padding: 24px 36px;
    text-align: center;
    position: relative;
  }
  .card-warning::after {
    content: '';
    position: absolute; bottom: -1px; left: 0; right: 0; height: 20px;
    background: var(--white);
    clip-path: ellipse(55% 100% at 50% 100%);
  }
  .card-warning .icon { font-size: 40px; margin-bottom: 8px; }
  .card-warning h1 { font-size: 20px; font-weight: 700; color: #fff; }
  .card-warning p  { font-size: 13px; color: rgba(255,255,255,0.85); margin-top: 4px; }

  .card-body { padding: 28px 36px 36px; }

  /* Infos utilisateur */
  .user-badge {
    display: flex; align-items: center; gap: 12px;
    background: var(--foam); border-radius: 10px;
    padding: 12px 16px; margin-bottom: 24px;
    border: 1px solid #bae6fd;
  }
  .user-avatar {
    width: 42px; height: 42px; border-radius: 50%;
    background: var(--ocean); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-size: 16px; font-weight: 700; flex-shrink: 0;
  }
  .user-badge .name  { font-weight: 600; font-size: 14px; color: var(--ocean); }
  .user-badge .email { font-size: 12px; color: var(--muted); }

  /* Alerte */
  .alert {
    padding: 10px 14px; border-radius: 8px;
    font-size: 13px; margin-bottom: 18px; display: none;
  }
  .alert.error   { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; display:block; }
  .alert.success { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; display:block; }

  /* Formulaire */
  .form-group { margin-bottom: 16px; }
  label {
    display: block; font-size: 11px; font-weight: 700;
    color: var(--muted); text-transform: uppercase;
    letter-spacing: 0.6px; margin-bottom: 6px;
  }
  .input-wrap { position: relative; }
  .input-icon {
    position: absolute; left: 13px; top: 50%;
    transform: translateY(-50%); font-size: 15px;
    pointer-events: none;
  }
  input {
    width: 100%; padding: 11px 42px 11px 40px;
    border: 1.5px solid #e2e8f0; border-radius: 9px;
    font-size: 14px; font-family: inherit; color: var(--text);
    background: #f8fafc; transition: all 0.2s; outline: none;
  }
  input:focus {
    border-color: var(--wave); background: #fff;
    box-shadow: 0 0 0 3px rgba(14,165,233,0.12);
  }
  input.valid   { border-color: var(--green); }
  input.invalid { border-color: var(--red); }

  .toggle-btn {
    position: absolute; right: 12px; top: 50%;
    transform: translateY(-50%);
    background: none; border: none; cursor: pointer;
    font-size: 15px; color: var(--muted);
  }

  /* Barre force mot de passe */
  .force-wrap { margin-top: 6px; }
  .force-bar-bg {
    height: 4px; background: #e2e8f0; border-radius: 2px; overflow: hidden;
  }
  .force-bar { height: 100%; width: 0; border-radius: 2px; transition: all 0.3s; }
  .force-txt { font-size: 11px; margin-top: 3px; color: var(--muted); }

  /* Validation temps réel */
  .field-error { font-size: 11px; color: var(--red); margin-top: 4px; min-height: 16px; }

  /* Règles mot de passe */
  .rules {
    background: #f8fafc; border-radius: 8px;
    padding: 12px 14px; margin-bottom: 18px;
    font-size: 12px; color: var(--muted);
  }
  .rule { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; }
  .rule:last-child { margin-bottom: 0; }
  .rule .dot {
    width: 16px; height: 16px; border-radius: 50%;
    background: #e2e8f0; display: flex; align-items: center;
    justify-content: center; font-size: 10px; flex-shrink: 0;
    transition: all 0.2s;
  }
  .rule.ok .dot { background: var(--green); color: #fff; }

  /* Bouton */
  .btn-submit {
    width: 100%; padding: 13px;
    background: var(--ocean); color: #fff;
    border: none; border-radius: 9px;
    font-family: inherit; font-size: 15px; font-weight: 600;
    cursor: pointer; transition: all 0.2s; margin-top: 4px;
  }
  .btn-submit:hover {
    background: #0a3d5c;
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(12,74,110,0.25);
  }
  .btn-submit:disabled { opacity: 0.6; pointer-events: none; }

  .spinner {
    display: inline-block; width: 15px; height: 15px;
    border: 2px solid rgba(255,255,255,0.4);
    border-top-color: white; border-radius: 50%;
    animation: spin 0.6s linear infinite;
    vertical-align: middle; margin-right: 6px;
  }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>

<div class="wave-bg"></div>

<div class="card">

  <!-- Bannière -->
  <div class="card-warning">
    <div class="icon">🔐</div>
    <h1>Changement de mot de passe requis</h1>
    <p>Pour votre sécurité, veuillez définir un nouveau mot de passe</p>
  </div>

  <div class="card-body">

    <!-- Badge utilisateur -->
    <div class="user-badge">
      <div class="user-avatar">
        <?= strtoupper(substr($_SESSION['nom'], 0, 1)) ?>
      </div>
      <div>
        <div class="name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
        <div class="email"><?= htmlspecialchars($_SESSION['email'] ?? '') ?></div>
      </div>
    </div>

    <!-- Alerte -->
    <div class="alert" id="alertBox"></div>

    <!-- Formulaire -->
    <form id="formChangeMdp" novalidate>

      <!-- Ancien mot de passe -->
      <div class="form-group">
        <label>Mot de passe temporaire (actuel)</label>
        <div class="input-wrap">
          <span class="input-icon">🔒</span>
          <input type="password" id="ancienMdp" name="ancien_mot_de_passe"
                 placeholder="Votre mot de passe actuel" required>
          <button type="button" class="toggle-btn"
                  onclick="toggleVisu('ancienMdp', this)">👁️</button>
        </div>
        <div class="field-error" id="errAncien"></div>
      </div>

      <!-- Nouveau mot de passe -->
      <div class="form-group">
        <label>Nouveau mot de passe</label>
        <div class="input-wrap">
          <span class="input-icon">🔑</span>
          <input type="password" id="nouveauMdp" name="nouveau_mot_de_passe"
                 placeholder="Minimum 6 caractères"
                 oninput="evaluerForce(this.value); verifierConfirm()"
                 required>
          <button type="button" class="toggle-btn"
                  onclick="toggleVisu('nouveauMdp', this)">👁️</button>
        </div>
        <!-- Barre de force -->
        <div class="force-wrap">
          <div class="force-bar-bg">
            <div class="force-bar" id="forceBarre"></div>
          </div>
          <div class="force-txt" id="forceTxt"></div>
        </div>
        <div class="field-error" id="errNouveau"></div>
      </div>

      <!-- Règles -->
      <div class="rules">
        <div class="rule" id="rule-len">
          <div class="dot">✓</div> Au moins 6 caractères
        </div>
        <div class="rule" id="rule-maj">
          <div class="dot">✓</div> Une majuscule
        </div>
        <div class="rule" id="rule-num">
          <div class="dot">✓</div> Un chiffre
        </div>
      </div>

      <!-- Confirmation -->
      <div class="form-group">
        <label>Confirmer le nouveau mot de passe</label>
        <div class="input-wrap">
          <span class="input-icon">✅</span>
          <input type="password" id="confirmMdp" name="confirmation"
                 placeholder="Répétez le nouveau mot de passe"
                 oninput="verifierConfirm()"
                 required>
          <button type="button" class="toggle-btn"
                  onclick="toggleVisu('confirmMdp', this)">👁️</button>
        </div>
        <div class="field-error" id="errConfirm"></div>
      </div>

      <button type="submit" class="btn-submit" id="btnSubmit">
        🔐 Enregistrer mon mot de passe
      </button>

    </form>
  </div>
</div>

<script>
const APP_URL = '<?= APP_URL ?>';

// ── Voir / masquer mot de passe ───────────────────────────────
function toggleVisu(id, btn) {
  const inp = document.getElementById(id);
  inp.type  = inp.type === 'password' ? 'text' : 'password';
  btn.textContent = inp.type === 'password' ? '👁️' : '🙈';
}

// ── Évaluer force du mot de passe ─────────────────────────────
function evaluerForce(val) {
  const barre = document.getElementById('forceBarre');
  const txt   = document.getElementById('forceTxt');

  // Règles visuelles
  setRule('rule-len', val.length >= 6);
  setRule('rule-maj', /[A-Z]/.test(val));
  setRule('rule-num', /[0-9]/.test(val));

  if (!val) { barre.style.width = '0'; txt.textContent = ''; return; }

  let score = 0;
  if (val.length >= 6)           score++;
  if (val.length >= 10)          score++;
  if (/[A-Z]/.test(val))         score++;
  if (/[0-9]/.test(val))         score++;
  if (/[^A-Za-z0-9]/.test(val))  score++;

  const niveaux = [
    { label: 'Très faible', color: '#ef4444', w: '20%' },
    { label: 'Faible',      color: '#f97316', w: '40%' },
    { label: 'Moyen',       color: '#f59e0b', w: '60%' },
    { label: 'Fort',        color: '#22c55e', w: '80%' },
    { label: 'Très fort',   color: '#0ea5e9', w: '100%' },
  ];
  const n = niveaux[Math.min(score, 4)];
  barre.style.width      = n.w;
  barre.style.background = n.color;
  txt.textContent        = n.label;
  txt.style.color        = n.color;
}

function setRule(id, ok) {
  const el = document.getElementById(id);
  el.classList.toggle('ok', ok);
}

// ── Vérifier correspondance confirmation ──────────────────────
function verifierConfirm() {
  const nouveau  = document.getElementById('nouveauMdp').value;
  const confirm  = document.getElementById('confirmMdp').value;
  const err      = document.getElementById('errConfirm');
  const inp      = document.getElementById('confirmMdp');

  if (!confirm) { err.textContent = ''; inp.classList.remove('valid','invalid'); return; }

  if (nouveau === confirm) {
    err.textContent = '';
    inp.classList.add('valid');
    inp.classList.remove('invalid');
  } else {
    err.textContent = 'Les mots de passe ne correspondent pas';
    inp.classList.add('invalid');
    inp.classList.remove('valid');
  }
}

// ── Soumission ────────────────────────────────────────────────
document.getElementById('formChangeMdp').addEventListener('submit', async e => {
  e.preventDefault();

  const alertBox = document.getElementById('alertBox');
  const btn      = document.getElementById('btnSubmit');
  const ancien   = document.getElementById('ancienMdp').value;
  const nouveau  = document.getElementById('nouveauMdp').value;
  const confirm  = document.getElementById('confirmMdp').value;

  // Reset erreurs
  alertBox.className = 'alert';
  alertBox.textContent = '';
  document.querySelectorAll('.field-error').forEach(el => el.textContent = '');

  // Validations front
  let ok = true;

  if (!ancien) {
    document.getElementById('errAncien').textContent = 'Champ obligatoire';
    ok = false;
  }
  if (nouveau.length < 6) {
    document.getElementById('errNouveau').textContent = 'Minimum 6 caractères';
    ok = false;
  }
  if (nouveau !== confirm) {
    document.getElementById('errConfirm').textContent = 'Les mots de passe ne correspondent pas';
    ok = false;
  }
  if (ancien === nouveau) {
    document.getElementById('errNouveau').textContent = 'Doit être différent de l\'ancien';
    ok = false;
  }
  if (!ok) return;

  // Envoi
  btn.disabled     = true;
  btn.innerHTML    = '<span class="spinner"></span>Enregistrement...';

  try {
    const res  = await fetch(`${APP_URL}/api/auth/change_password_api.php`, {
      method : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body   : JSON.stringify({
        ancien_mot_de_passe  : ancien,
        nouveau_mot_de_passe : nouveau,
        confirmation         : confirm,
      }),
    });
    const data = await res.json();

    if (data.success) {
      alertBox.className   = 'alert success';
      alertBox.textContent = '✅ Mot de passe mis à jour ! Redirection...';
      setTimeout(() => window.location.href = `${APP_URL}/views/dashboard.php`, 1500);
    } else {
      alertBox.className   = 'alert error';
      alertBox.textContent = '⚠️ ' + data.message;
      btn.disabled         = false;
      btn.innerHTML        = '🔐 Enregistrer mon mot de passe';
    }
  } catch(err) {
    alertBox.className   = 'alert error';
    alertBox.textContent = '❌ Erreur réseau. Réessayez.';
    btn.disabled         = false;
    btn.innerHTML        = '🔐 Enregistrer mon mot de passe';
  }
});
</script>
</body>
</html>
