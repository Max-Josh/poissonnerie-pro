// ============================================================
//  pages/utilisateurs.js – Gestion comptes & permissions RBAC
// ============================================================
import { apiFetch, escapeHtml, fmtDate, roleLabel } from '../api.js';
import { icons } from '../icons.js';
import { confirmAction, showToast } from '../toast.js';

export async function renderUtilisateurs(container, ctx) {
  const actor = ctx.user;

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Utilisateurs &amp; Rôles</h2>
          <p class="section-subtitle">Contrôle d'accès par magasin et hiérarchie de rôles</p>
        </div>
        <button type="button" id="btn-add-user" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouvel utilisateur</span></button>
      </div>

      <div class="card">
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Nom &amp; Prénom</th>
                <th>Email</th>
                <th>Magasin</th>
                <th>Rôle</th>
                <th>Dernière connexion</th>
                <th>Statut</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody id="users-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  let list = [];

  async function loadUsers() {
    const res = await apiFetch('/api/utilisateurs');
    list = res.data.utilisateurs || [];
    const tbody = container.querySelector('#users-tbody');

    tbody.innerHTML = list.map((u) => {
      const roleCls = u.role === 'super_admin' ? 'badge-violet'
        : u.role === 'admin' ? 'badge-ocean'
        : u.role === 'gerant' ? 'badge-amber' : 'badge-muted';

      return `
        <tr>
          <td>
            <div class="font-semibold">${escapeHtml(u.nom)} ${escapeHtml(u.prenom || '')}</div>
            ${u.poste ? `<div class="text-xs text-muted">${escapeHtml(u.poste)}</div>` : ''}
          </td>
          <td class="text-mono text-xs">${escapeHtml(u.email)}</td>
          <td>${escapeHtml(u.magasin_nom)}</td>
          <td><span class="badge ${roleCls}">${escapeHtml(roleLabel(u.role))}</span></td>
          <td class="text-sm text-muted">${u.dernier_login ? fmtDate(u.dernier_login) : 'Jamais'}</td>
          <td><span class="badge ${u.actif ? 'badge-emerald' : 'badge-rose'}">${u.actif ? 'Actif' : 'Inactif'}</span></td>
          <td class="text-right">
            <div class="flex justify-end gap-2">
              <button type="button" class="btn btn-secondary btn-sm" data-edit="${u.id}">${icons.edit()}</button>
              ${ctx.hasMinRole('admin') && u.id !== actor.id && u.actif
                ? `<button type="button" class="btn btn-danger btn-sm" data-del="${u.id}">${icons.trash()}</button>` : ''}
            </div>
          </td>
        </tr>
      `;
    }).join('');

    tbody.querySelectorAll('[data-edit]').forEach((b) => {
      b.addEventListener('click', () => {
        const u = list.find((x) => x.id === parseInt(b.dataset.edit, 10));
        if (u) openUserModal(u);
      });
    });

    tbody.querySelectorAll('[data-del]').forEach((b) => {
      b.addEventListener('click', async () => {
        const u = list.find((x) => x.id === parseInt(b.dataset.del, 10));
        const ok = await confirmAction({
          title: `Désactiver ${u.nom} ?`,
          message: 'L\'utilisateur ne pourra plus se connecter, mais ses ventes passées resteront tracées.',
          confirmText: 'Désactiver',
        });
        if (!ok) return;
        try {
          const r = await apiFetch(`/api/utilisateurs/${u.id}`, { method: 'DELETE' });
          showToast('success', r.message);
          await loadUsers();
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }

  function openUserModal(u = null) {
    const isEdit = Boolean(u);
    const allowedRoles = actor.role === 'super_admin'
      ? ['vendeur', 'gerant', 'admin', 'super_admin']
      : (actor.role === 'admin' ? ['vendeur', 'gerant', 'admin'] : ['vendeur']);

    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">${isEdit ? 'Modifier utilisateur' : 'Nouvel utilisateur'}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="user-form">
        <div class="modal-body">
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Nom <span class="required">*</span></label>
              <input name="nom" class="form-input" value="${escapeHtml(u?.nom || '')}" required>
            </div>
            <div class="form-group">
              <label class="form-label">Prénom</label>
              <input name="prenom" class="form-input" value="${escapeHtml(u?.prenom || '')}">
            </div>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Email <span class="required">*</span></label>
              <input name="email" type="email" class="form-input" value="${escapeHtml(u?.email || '')}" required>
            </div>
            <div class="form-group">
              <label class="form-label">Rôle</label>
              <select name="role" class="form-select">
                ${allowedRoles.map((r) => `<option value="${r}" ${(u?.role || 'vendeur') === r ? 'selected' : ''}>${roleLabel(r)}</option>`).join('')}
              </select>
            </div>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Téléphone</label>
              <input name="telephone" class="form-input" value="${escapeHtml(u?.telephone || '')}">
            </div>
            <div class="form-group">
              <label class="form-label">Poste</label>
              <input name="poste" class="form-input" value="${escapeHtml(u?.poste || '')}">
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">${isEdit ? 'Nouveau mot de passe (laisser vide si inchangé)' : 'Mot de passe (min. 6 caractères) *'}</label>
            <input name="mot_de_passe" type="password" class="form-input" ${isEdit ? '' : 'required minlength="6"'}>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">${isEdit ? 'Enregistrer' : 'Créer'}</button>
        </div>
      </form>
    `);

    modal.querySelector('#user-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const payload = Object.fromEntries(new FormData(e.target).entries());
      if (isEdit && !payload.mot_de_passe) delete payload.mot_de_passe;
      try {
        const r = await apiFetch(isEdit ? `/api/utilisateurs/${u.id}` : '/api/utilisateurs', {
          method: isEdit ? 'PUT' : 'POST',
          body: JSON.stringify(payload),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await loadUsers();
      } catch (err) {
        showToast('error', err.message);
      }
    });
  }

  container.querySelector('#btn-add-user').addEventListener('click', () => openUserModal());
  await loadUsers();
}
