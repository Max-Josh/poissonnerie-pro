// ============================================================
//  login.js – Authentification Espace Magasin & Super Admin
// ============================================================
import { apiFetch, getToken, setSession } from './api.js';

if (getToken()) {
  window.location.replace('/app.html');
}

const savedTheme = localStorage.getItem('pp_theme') || 'light';
document.documentElement.setAttribute('data-theme', savedTheme);

const form        = document.getElementById('login-form');
const magGroup    = document.getElementById('magasin-group');
const selectMag   = document.getElementById('magasin_id');
const emailInput  = document.getElementById('email');
const pwdInput    = document.getElementById('password');
const errBox      = document.getElementById('login-error');
const btnSubmit   = document.getElementById('btn-submit');
const togglePwd   = document.getElementById('toggle-pwd');
const tabStore    = document.getElementById('tab-store');
const tabSuper    = document.getElementById('tab-super');
const subtitleEl  = document.getElementById('login-subtitle');

let magasinsList = [];
let loginMode    = 'store'; // 'store' | 'super'

function showError(msg) {
  errBox.textContent = msg;
  errBox.classList.remove('hidden');
}

function hideError() {
  errBox.classList.add('hidden');
}

function setMode(mode) {
  loginMode = mode;
  const isSuper = mode === 'super';
  tabStore.classList.toggle('active', !isSuper);
  tabSuper.classList.toggle('active', isSuper);
  tabStore.setAttribute('aria-selected', String(!isSuper));
  tabSuper.setAttribute('aria-selected', String(isSuper));

  magGroup.classList.toggle('hidden', isSuper);
  selectMag.required = !isSuper;
  subtitleEl.textContent = isSuper
    ? 'Accès administrateur global (gestion multi-magasins & audit)'
    : 'Sélectionnez votre point de vente pour accéder au tableau de bord';
  emailInput.placeholder = isSuper ? 'superadmin@poissonnerie.ci' : 'admin@port.ci';
  hideError();
}

tabStore.addEventListener('click', () => setMode('store'));
tabSuper.addEventListener('click', () => setMode('super'));

async function loadMagasins() {
  try {
    const res  = await fetch('/api/auth/magasins');
    const json = await res.json();
    magasinsList = json.data?.magasins || [];

    if (magasinsList.length === 0) {
      selectMag.innerHTML = '<option value="">Aucun magasin actif</option>';
      return;
    }

    selectMag.innerHTML = magasinsList
      .map((m) => `<option value="${m.id}">${m.code_magasin} — ${m.nom}${m.ville ? ` (${m.ville})` : ''}</option>`)
      .join('');
  } catch {
    selectMag.innerHTML = '<option value="">Erreur de chargement des magasins</option>';
    showError('Impossible de joindre le serveur.');
  }
}

togglePwd.addEventListener('click', () => {
  const isPwd = pwdInput.type === 'password';
  pwdInput.type = isPwd ? 'text' : 'password';
  togglePwd.textContent = isPwd ? 'Masquer' : 'Voir';
});

async function submitLogin(magasinId, email, motDePasse) {
  hideError();
  btnSubmit.disabled = true;
  btnSubmit.innerHTML = '<span class="spinner"></span><span>Connexion en cours...</span>';

  const payload = {
    email: email.trim(),
    mot_de_passe: motDePasse,
  };
  if (loginMode === 'store' && magasinId) {
    payload.magasin_id = parseInt(magasinId, 10);
  }

  try {
    const res = await apiFetch('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify(payload),
    });

    setSession(res.data);
    window.location.href = '/app.html';
  } catch (err) {
    showError(err.message || 'Identifiants incorrects');
    btnSubmit.disabled = false;
    btnSubmit.innerHTML = '<span>Se connecter</span>';
  }
}

form.addEventListener('submit', (e) => {
  e.preventDefault();
  if (loginMode === 'store' && !selectMag.value) {
    showError('Veuillez sélectionner un magasin.');
    return;
  }
  if (!emailInput.value.trim() || !pwdInput.value) {
    showError('Veuillez saisir votre email et mot de passe.');
    return;
  }
  submitLogin(selectMag.value, emailInput.value, pwdInput.value);
});

document.querySelectorAll('.demo-pill').forEach((btn) => {
  btn.addEventListener('click', () => {
    const mode  = btn.dataset.mode === 'super' ? 'super' : 'store';
    setMode(mode);

    const code  = btn.dataset.code;
    const email = btn.dataset.email;
    const mag   = magasinsList.find((m) => m.code_magasin === code);
    if (mag) selectMag.value = String(mag.id);
    emailInput.value = email;
    pwdInput.value   = 'password';
    submitLogin(selectMag.value, email, 'password');
  });
});

loadMagasins();
