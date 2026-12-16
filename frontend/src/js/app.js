// ============================================================
//  app.js – Shell SPA, navigation RBAC, modals & thème
// ============================================================
import { apiFetch, clearSession, escapeHtml, getStoredUser, getToken, roleLabel, setSession } from './api.js';
import { icons } from './icons.js';
import { showToast } from './toast.js';

import { renderDashboard }          from './pages/dashboard.js';
import { renderVentes }             from './pages/ventes.js';
import { renderHistorique }         from './pages/historique.js';
import { renderProduits }           from './pages/produits.js';
import { renderApprovisionnements } from './pages/approvisionnements.js';
import { renderMouvements }         from './pages/mouvements.js';
import { renderRapports }           from './pages/rapports.js';
import { renderFournisseurs }       from './pages/fournisseurs.js';
import { renderUtilisateurs }       from './pages/utilisateurs.js';
import { renderMagasins }           from './pages/magasins.js';
import { renderAudit }              from './pages/audit.js';

if (!getToken()) {
  window.location.replace('/');
}

const state = {
  user: getStoredUser(),
  currentPage: 'dashboard',
  lowStockCount: 0,
};

const PAGES = [
  { id: 'dashboard',          section: 'Principal', label: 'Tableau de bord',   subtitle: 'KPIs, courbe 30j et alertes stock', icon: 'dashboard', minRole: 'vendeur', render: renderDashboard },
  { id: 'ventes',             section: 'Principal', label: 'Nouvelle vente',    subtitle: 'Caisse POS rapide & facturation',   icon: 'cart',      minRole: 'vendeur', render: renderVentes },
  { id: 'historique',         section: 'Principal', label: 'Historique ventes', subtitle: 'Factures, filtres et annulations',  icon: 'history',   minRole: 'vendeur', render: renderHistorique },

  { id: 'produits',           section: 'Stock',     label: 'Produits',          subtitle: 'Catalogue, prix et seuils',         icon: 'fish',      minRole: 'vendeur', render: renderProduits, badgeKey: 'lowStockCount' },
  { id: 'approvisionnements', section: 'Stock',     label: 'Approvisionnements',subtitle: 'Réceptions fournisseurs',           icon: 'truck',     minRole: 'gerant',  render: renderApprovisionnements },
  { id: 'mouvements',         section: 'Stock',     label: 'Mouvements stock',  subtitle: 'Traçabilité entrées / sorties',     icon: 'arrows',    minRole: 'vendeur', render: renderMouvements },

  { id: 'rapports',           section: 'Gestion',   label: 'Rapports mensuels', subtitle: 'Rentabilité, vendeurs & Excel',     icon: 'chart',     minRole: 'vendeur', render: renderRapports },
  { id: 'fournisseurs',       section: 'Gestion',   label: 'Fournisseurs',      subtitle: 'Carnet partenaires & fiches',       icon: 'building',  minRole: 'gerant',  render: renderFournisseurs },
  { id: 'utilisateurs',       section: 'Gestion',   label: 'Utilisateurs',      subtitle: 'Comptes et permissions RBAC',       icon: 'users',     minRole: 'gerant',  render: renderUtilisateurs },
  { id: 'magasins',           section: 'Gestion',   label: 'Magasins',          subtitle: 'Points de vente actifs',            icon: 'store',     minRole: 'admin',   render: renderMagasins },
  { id: 'audit',              section: 'Gestion',   label: 'Journal d\'audit',  subtitle: 'Sécurité & historique système',     icon: 'shield',    minRole: 'admin',   render: renderAudit },
];

const ROLE_LVL = { vendeur: 1, gerant: 2, admin: 3, super_admin: 4 };

function hasMinRole(minRole) {
  const userLvl = ROLE_LVL[state.user?.role] || 1;
  return userLvl >= (ROLE_LVL[minRole] || 99);
}

// ---- Thème clair / sombre ----
function applyTheme(theme) {
  document.documentElement.setAttribute('data-theme', theme);
  localStorage.setItem('pp_theme', theme);
  const btn = document.getElementById('theme-toggle');
  if (btn) btn.innerHTML = theme === 'dark' ? icons.sun() : icons.moon();
}

applyTheme(localStorage.getItem('pp_theme') || 'light');

document.getElementById('theme-toggle').addEventListener('click', () => {
  const cur = document.documentElement.getAttribute('data-theme');
  applyTheme(cur === 'dark' ? 'light' : 'dark');
});

// ---- Sidebar collapse & mobile drawer ----
const sidebar  = document.getElementById('sidebar');
const backdrop = document.getElementById('sidebar-backdrop');
const toggleBtn = document.getElementById('sidebar-toggle');
toggleBtn.innerHTML = icons.chevronL();
document.getElementById('mobile-menu-btn').innerHTML = icons.menu();
document.getElementById('icon-key').innerHTML = icons.key();
document.getElementById('icon-logout').innerHTML = icons.logout();

if (localStorage.getItem('pp_sidebar_collapsed') === '1') {
  sidebar.classList.add('collapsed');
}

toggleBtn.addEventListener('click', () => {
  sidebar.classList.toggle('collapsed');
  localStorage.setItem('pp_sidebar_collapsed', sidebar.classList.contains('collapsed') ? '1' : '0');
});

document.getElementById('mobile-menu-btn').addEventListener('click', () => {
  sidebar.classList.toggle('mobile-open');
});
backdrop.addEventListener('click', () => sidebar.classList.remove('mobile-open'));

// ---- User info ----
function renderUserHeader() {
  const u = state.user;
  if (!u) return;
  const fullName = [u.nom, u.prenom].filter(Boolean).join(' ');
  const initials = ((u.nom?.[0] || '') + (u.prenom?.[0] || '')).toUpperCase() || 'PP';
  document.getElementById('user-avatar').textContent = initials;
  document.getElementById('user-name').textContent   = fullName;
  document.getElementById('user-role').textContent   = roleLabel(u.role);
  document.getElementById('sidebar-store').textContent = `${u.code_magasin || ''} · ${u.magasin_nom || ''}`;
}

// ---- Navigation ----
function renderNav() {
  const nav = document.getElementById('sidebar-nav');
  let html = '';
  let lastSection = '';

  for (const p of PAGES) {
    if (!hasMinRole(p.minRole)) continue;
    if (p.section !== lastSection) {
      html += `<div class="nav-section-label">${escapeHtml(p.section)}</div>`;
      lastSection = p.section;
    }
    const badge = p.badgeKey && state[p.badgeKey] > 0
      ? `<span class="nav-badge">${state[p.badgeKey]}</span>`
      : '';
    html += `
      <a href="#${p.id}" class="nav-item ${state.currentPage === p.id ? 'active' : ''}" data-page="${p.id}" data-label="${escapeHtml(p.label)}">
        <span class="nav-item-icon">${icons[p.icon]()}</span>
        <span class="nav-item-label">${escapeHtml(p.label)}</span>
        ${badge}
      </a>
    `;
  }

  nav.innerHTML = html;
  nav.querySelectorAll('.nav-item').forEach((el) => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      navigate(el.dataset.page);
    });
  });
}

export function openModal(html, sizeClass = '') {
  const root = document.getElementById('modal-root');
  root.innerHTML = `
    <div class="modal-overlay" id="active-modal-overlay">
      <div class="modal ${sizeClass}">${html}</div>
    </div>
  `;
  const overlay = document.getElementById('active-modal-overlay');
  overlay.querySelectorAll('[data-close-modal]').forEach((btn) => {
    btn.addEventListener('click', closeModal);
  });
  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) closeModal();
  });
  return overlay;
}

export function closeModal() {
  document.getElementById('modal-root').innerHTML = '';
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeModal();
});

export async function navigate(pageId, params = {}) {
  const page = PAGES.find((p) => p.id === pageId && hasMinRole(p.minRole)) || PAGES[0];
  state.currentPage = page.id;
  window.location.hash = page.id;
  sidebar.classList.remove('mobile-open');

  document.getElementById('topbar-title').textContent    = page.label;
  document.getElementById('topbar-subtitle').textContent = page.subtitle;
  renderNav();

  const container = document.getElementById('page-content');
  container.innerHTML = `<div class="page-transition"><div class="card"><div class="card-body"><div class="skeleton" style="height:24px;width:40%;margin-bottom:16px"></div><div class="skeleton" style="height:180px"></div></div></div></div>`;

  try {
    await page.render(container, {
      user: state.user,
      hasMinRole,
      navigate,
      openModal,
      closeModal,
      params,
      refreshBadges,
      onUserUpdated: (updated) => {
        state.user = updated;
        renderUserHeader();
      },
    });
  } catch (err) {
    container.innerHTML = `<div class="alert alert-danger">${escapeHtml(err.message || 'Erreur de chargement')}</div>`;
  }
}

async function refreshBadges() {
  try {
    const res = await apiFetch('/api/dashboard/stats');
    state.lowStockCount = (res.data?.alertes_stock || []).length;
    renderNav();
  } catch { /* ignoré */ }
}

// ---- Actions globales ----
document.getElementById('quick-sale-btn').addEventListener('click', () => navigate('ventes'));

document.getElementById('btn-logout').addEventListener('click', async () => {
  try { await apiFetch('/api/auth/logout', { method: 'POST' }); } catch { /* ignoré */ }
  clearSession();
  window.location.href = '/';
});

function openChangePasswordModal(forced = false) {
  const modal = openModal(`
    <div class="modal-header">
      <h3 class="modal-title">${forced ? 'Première connexion — Nouveau mot de passe requis' : 'Changer mon mot de passe'}</h3>
      ${forced ? '' : `<button type="button" class="modal-close" data-close-modal>${icons.x()}</button>`}
    </div>
    <form id="pwd-form">
      <div class="modal-body">
        ${forced ? '<div class="alert alert-warning mb-4">Pour votre sécurité, veuillez remplacer votre mot de passe provisoire avant d\'utiliser l\'application.</div>' : ''}
        <div class="form-group">
          <label class="form-label">Mot de passe actuel</label>
          <input type="password" name="ancien" class="form-input" required>
        </div>
        <div class="form-group">
          <label class="form-label">Nouveau mot de passe (min. 8 caractères)</label>
          <input type="password" name="nouveau" class="form-input" minlength="8" required>
        </div>
        <div class="form-group" style="margin-bottom:0">
          <label class="form-label">Confirmer le nouveau mot de passe</label>
          <input type="password" name="confirm" class="form-input" minlength="8" required>
        </div>
      </div>
      <div class="modal-footer">
        ${forced ? '' : '<button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>'}
        <button type="submit" class="btn btn-primary">Mettre à jour</button>
      </div>
    </form>
  `);

  if (forced) {
    // Empêcher la fermeture par clic extérieur si obligatoire
    const clone = modal.cloneNode(true);
    modal.parentNode.replaceChild(clone, modal);
    clone.querySelector('#pwd-form').addEventListener('submit', handleSubmit);
    return;
  }
  modal.querySelector('#pwd-form').addEventListener('submit', handleSubmit);

  async function handleSubmit(e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    const ancien  = fd.get('ancien');
    const nouveau = fd.get('nouveau');
    const confirm = fd.get('confirm');
    if (nouveau !== confirm) {
      showToast('error', 'Les mots de passe ne correspondent pas.');
      return;
    }
    try {
      await apiFetch('/api/auth/change-password', {
        method: 'POST',
        body: JSON.stringify({ ancien_mot_de_passe: ancien, nouveau_mot_de_passe: nouveau }),
      });
      state.user.must_change_password = 0;
      setSession({ user: state.user });
      closeModal();
      showToast('success', 'Mot de passe modifié avec succès.');
    } catch (err) {
      showToast('error', err.message);
    }
  }
}

document.getElementById('btn-change-pwd').addEventListener('click', () => openChangePasswordModal(false));

// ---- Initialisation ----
async function bootstrap() {
  try {
    const me = await apiFetch('/api/auth/me');
    state.user = me.data.user;
    setSession({ user: state.user });
  } catch {
    clearSession();
    window.location.replace('/');
    return;
  }

  renderUserHeader();
  await refreshBadges();
  const initialHash = window.location.hash.replace('#', '') || 'dashboard';
  await navigate(initialHash);

  if (state.user.must_change_password) {
    openChangePasswordModal(true);
  }
}

bootstrap();
