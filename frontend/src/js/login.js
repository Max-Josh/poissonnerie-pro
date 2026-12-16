// ============================================================
//  login.js – Connexion SaaS unifiée par Email + Mot de passe
// ============================================================
import { apiFetch, getToken, setSession } from './api.js';

if (getToken()) {
  window.location.replace('/app.html');
}

const savedTheme = localStorage.getItem('pp_theme') || 'light';
document.documentElement.setAttribute('data-theme', savedTheme);

const form       = document.getElementById('login-form');
const emailInput = document.getElementById('email');
const pwdInput   = document.getElementById('password');
const errBox     = document.getElementById('login-error');
const btnSubmit  = document.getElementById('btn-submit');
const togglePwd  = document.getElementById('toggle-pwd');
const demoBox    = document.getElementById('demo-box');

function showError(msg) {
  errBox.textContent = msg;
  errBox.classList.remove('hidden');
}

function hideError() {
  errBox.classList.add('hidden');
}

async function loadAuthConfig() {
  try {
    const res  = await fetch('/api/auth/config');
    const json = await res.json();
    if (json.success && json.data?.demo_mode) {
      demoBox.classList.remove('hidden');
    }
  } catch { /* demo mode reste caché par défaut */ }
}

togglePwd.addEventListener('click', () => {
  const isPwd = pwdInput.type === 'password';
  pwdInput.type = isPwd ? 'text' : 'password';
  togglePwd.textContent = isPwd ? 'Masquer' : 'Voir';
});

async function submitLogin(email, motDePasse) {
  hideError();
  btnSubmit.disabled = true;
  btnSubmit.innerHTML = '<span class="spinner"></span><span>Connexion en cours...</span>';

  try {
    const res = await apiFetch('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify({
        email: email.trim(),
        mot_de_passe: motDePasse,
      }),
    });

    setSession(res.data);
    window.location.href = '/app.html';
  } catch (err) {
    showError(err.message || 'Email ou mot de passe incorrect');
    btnSubmit.disabled = false;
    btnSubmit.innerHTML = '<span>Se connecter</span>';
  }
}

form.addEventListener('submit', (e) => {
  e.preventDefault();
  if (!emailInput.value.trim() || !pwdInput.value) {
    showError('Veuillez saisir votre adresse email et votre mot de passe.');
    return;
  }
  submitLogin(emailInput.value, pwdInput.value);
});

document.querySelectorAll('.demo-pill').forEach((btn) => {
  btn.addEventListener('click', () => {
    const email = btn.dataset.email;
    emailInput.value = email;
    pwdInput.value   = 'password';
    submitLogin(email, 'password');
  });
});

loadAuthConfig();
