// ============================================================
//  api.js – Client HTTP sécurisé avec refresh JWT & helpers
// ============================================================

const TOKEN_KEY   = 'pp_access_token';
const REFRESH_KEY = 'pp_refresh_token';
const USER_KEY    = 'pp_user';

export function getToken()   { return localStorage.getItem(TOKEN_KEY); }
export function getRefresh() { return localStorage.getItem(REFRESH_KEY); }

export function getStoredUser() {
  try {
    return JSON.parse(localStorage.getItem(USER_KEY) || 'null');
  } catch {
    return null;
  }
}

export function setSession(data) {
  if (data.access_token)  localStorage.setItem(TOKEN_KEY, data.access_token);
  if (data.refresh_token) localStorage.setItem(REFRESH_KEY, data.refresh_token);
  if (data.user)          localStorage.setItem(USER_KEY, JSON.stringify(data.user));
}

export function clearSession() {
  localStorage.removeItem(TOKEN_KEY);
  localStorage.removeItem(REFRESH_KEY);
  localStorage.removeItem(USER_KEY);
}

let _refreshing = null;

async function tryRefreshToken() {
  if (_refreshing) return _refreshing;
  const rt = getRefresh();
  if (!rt) return false;

  _refreshing = (async () => {
    try {
      const res = await fetch('/api/auth/refresh', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ refresh_token: rt }),
      });
      if (!res.ok) return false;
      const json = await res.json();
      if (json.success && json.data?.access_token) {
        setSession(json.data);
        return true;
      }
      return false;
    } catch {
      return false;
    } finally {
      _refreshing = null;
    }
  })();

  return _refreshing;
}

export async function apiFetch(path, options = {}) {
  const headers = { ...(options.headers || {}) };
  const token   = getToken();
  if (token) headers['Authorization'] = `Bearer ${token}`;
  if (options.body && !(options.body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
  }

  let res = await fetch(path, { ...options, headers });

  if (res.status === 401 && !options._retried && path !== '/api/auth/login') {
    const refreshed = await tryRefreshToken();
    if (refreshed) {
      headers['Authorization'] = `Bearer ${getToken()}`;
      res = await fetch(path, { ...options, headers, _retried: true });
    } else {
      clearSession();
      window.location.href = '/';
      throw new Error('Session expirée');
    }
  }

  const json = await res.json().catch(() => ({ success: false, message: 'Réponse invalide du serveur' }));
  if (!res.ok || !json.success) {
    const err = new Error(json.message || `Erreur HTTP ${res.status}`);
    err.status = res.status;
    err.data   = json.data;
    throw err;
  }
  return json;
}

export async function downloadExcel(type = 'complet') {
  const token = getToken();
  const res = await fetch(`/api/exports/excel?type=${encodeURIComponent(type)}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : {},
  });
  if (!res.ok) throw new Error('Erreur lors du téléchargement Excel');
  const blob = await res.blob();
  const url  = URL.createObjectURL(blob);
  const a    = document.createElement('a');
  a.href     = url;
  a.download = `poissonnerie-${type}-${new Date().toISOString().slice(0, 10)}.xlsx`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

// ---- Formatage & Sécurité XSS ----
export function escapeHtml(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function fmtFCFA(amount) {
  const n = Math.round(Number(amount) || 0);
  return `${n.toLocaleString('fr-FR')} FCFA`;
}

export function fmtDate(str) {
  if (!str) return '-';
  const normalized = str.includes('T') ? str : str.replace(' ', 'T') + 'Z';
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return escapeHtml(str);
  return d.toLocaleString('fr-FR', {
    day: '2-digit', month: '2-digit', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  });
}

export function roleLabel(role) {
  const map = {
    super_admin: 'Super Admin',
    admin:       'Admin',
    gerant:      'Gérant',
    vendeur:     'Vendeur',
  };
  return map[role] || role;
}

export function paymentLabel(mode) {
  const map = {
    especes:      'Espèces',
    mobile_money: 'Mobile Money',
    carte:        'Carte bancaire',
    virement:     'Virement',
    credit:       'Crédit',
  };
  return map[mode] || mode;
}
