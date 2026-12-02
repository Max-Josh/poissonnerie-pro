// ============================================================
//  toast.js – Notifications toast & dialogue de confirmation
// ============================================================
import { escapeHtml } from './api.js';

export function showToast(type, message, title = '') {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);
  }

  const iconsMap = {
    success: '✓',
    error:   '✕',
    warning: '!',
    info:    'i',
  };
  const titlesMap = {
    success: 'Succès',
    error:   'Erreur',
    warning: 'Attention',
    info:    'Information',
  };

  const toast = document.createElement('div');
  toast.className = `toast toast-${type}`;
  toast.innerHTML = `
    <div class="toast-icon">${iconsMap[type] || 'i'}</div>
    <div class="toast-body">
      <div class="toast-title">${escapeHtml(title || titlesMap[type] || '')}</div>
      <div class="toast-msg">${escapeHtml(message)}</div>
    </div>
    <button class="toast-close" aria-label="Fermer">&times;</button>
  `;

  const remove = () => {
    toast.classList.add('exit');
    setTimeout(() => toast.remove(), 180);
  };

  toast.querySelector('.toast-close').addEventListener('click', remove);
  container.appendChild(toast);
  setTimeout(remove, 4200);
}

export function confirmAction({ title = 'Confirmer', message = 'Êtes-vous sûr ?', confirmText = 'Confirmer', danger = true } = {}) {
  return new Promise((resolve) => {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
      <div class="modal confirm-dialog">
        <div class="modal-body">
          <div class="confirm-icon">${danger ? '!' : '?'}</div>
          <div class="confirm-title">${escapeHtml(title)}</div>
          <div class="confirm-message">${escapeHtml(message)}</div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-act="cancel">Annuler</button>
          <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-act="ok">${escapeHtml(confirmText)}</button>
        </div>
      </div>
    `;

    const cleanup = (val) => {
      overlay.remove();
      resolve(val);
    };

    overlay.querySelector('[data-act="cancel"]').addEventListener('click', () => cleanup(false));
    overlay.querySelector('[data-act="ok"]').addEventListener('click', () => cleanup(true));
    overlay.addEventListener('click', (e) => { if (e.target === overlay) cleanup(false); });
    document.body.appendChild(overlay);
  });
}
