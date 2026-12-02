// ============================================================
//  login.js – Authentification & accès démo rapide
// ============================================================
import { apiFetch, getToken, setSession } from './api.js';

// Si déjà connecté, rediriger vers le dashboard
if (getToken()) {
  window.location.replace('/app.html');
}

// Appliquer thème sauvegardé
const savedTheme = localStorage.getItem('pp_theme') || 'light';
document.documentElement.setAttribute('data-theme', savedTheme);

const form       = document.getElementById('login-form');
const selectMag  = document.getElementById('magasin_id');
const emailInput = document.getElementById('email');
const pwdInput   = document.getElementById('password');
const errBox     = document.getElementById('login-error');
const btnSubmit  = document.getElementById('btn-submit');
const togglePwd  = document.getElementById('toggle-pwd');

let magasinsList = [];

function showError(msg) {
  errBox.textContent = msg;
  errBox.classList.remove('hidden');
}

function hideError() {
  errBox.classList.add('hidden');
}

async function loadMagasins() {
  try {
    const res = await fetch('/api/auth/magasins');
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

  try {
    const res = await apiFetch('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify({
        magasin_id: parseInt(magasinId, 10),
        email: email.trim(),
        mot_de_passe: motDePasse,
      }),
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
  if (!selectMag.value || !emailInput.value.trim() || !pwdInput.value) {
    showError('Veuillez sélectionner un magasin et saisir votre email et mot de passe.');
    return;
  }
  submitLogin(selectMag.value, emailInput.value, pwdInput.value);
});

// Boutons démo : pré-remplissent et connectent en 1 clic
document.querySelectorAll('.demo-pill').forEach((btn) => {
  btn.addEventListener('click', () => {
    const code  = btn.dataset.code;
    const email = btn.dataset.email;
    const mag   = magasinsList.find((m) => m.code_magasin === code);
    if (mag) selectMag.value = String(mag.id);
    emailInput.value = email;
    pwdInput.value   = 'password';
    if (selectMag.value) {
      submitLogin(selectMag.value, email, 'password');
    }
  });
});

loadMagasins();
