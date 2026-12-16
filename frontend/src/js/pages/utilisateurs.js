// ============================================================
//  pages/utilisateurs.js – Gestion multi-magasins des comptes & RBAC
// ============================================================
import { apiFetch, escapeHtml, fmtDate, roleLabel } from '../api.js';
import { icons } from '../icons.js';
import { confirmAction, showToast } from '../toast.js';

export async function renderUtilisateurs(container, ctx) {
  const actor   = ctx.user;
  const isSuper = actor.role === 'super_admin';

  let magasins = [];
  if (isSuper) {
    try {
      const mRes = await apiFetch('/api/magasins');
      magasins = mRes.data.magasins || [];
    } catch { /* ignoré */ }
  }

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Utilisateurs &amp; Rôles</h2>
          <p class="section-subtitle">${isSuper ? 'Gestion globale des comptes sur l\'ensemble des magasins clients' : 'Contrôle d\'accès de votre magasin'}</p>
        </div>
        <button type="button" id="btn-add-user" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouvel utilisateur</span></button>
      </div>

      <div class="card">
        ${isSuper && magasins.length > 0 ? `
          <div class="toolbar">
            <select id="users-filter-mag" class="form-select" style="width:auto;">
              <option value="">Tous les magasins (${magasins.length})</option>
              ${magasins.map((m) => `<option value="${m.id}" ${ctx.params?.magasin_id === m.id ? 'selected' : ''}>${escapeHtml(m.code_magasin)} — ${escapeHtml(m.nom)}</option>`).join('')}
            </select>
          </div>
        ` : ''}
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

    const magFilter = container.querySelector('#users-filter-mag')?.value || '';
    const filtered  = magFilter
      ? list.filter((u) => String(u.magasin_id) === String(magFilter))
      : list;

    const tbody = container.querySelector('#users-tbody');
    if (filtered.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted" style="padding:36px;">Aucun utilisateur pour ce filtre.</td></tr>`;
      return;
    }

    tbody.innerHTML = filtered.map((u) => {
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
          <td><span class="badge badge-muted text-mono">${escapeHtml(u.code_magasin || '')}</span> ${escapeHtml(u.magasin_nom)}</td>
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

  function openUserModal(u = null, defaultMagId = null) {
    const isEdit = Boolean(u);
    const allowedRoles = isSuper
      ? ['vendeur', 'gerant', 'admin', 'super_admin']
      : (actor.role === 'admin' ? ['vendeur', 'gerant', 'admin'] : ['vendeur']);

    const selectedMagId = u?.magasin_id || defaultMagId || actor.magasin_id;

    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">${isEdit ? 'Modifier utilisateur' : 'Nouvel utilisateur'}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="user-form">
        <div class="modal-body">
          ${isSuper && magasins.length > 0 ? `
            <div class="form-group">
              <label class="form-label">Magasin attribué <span class="required">*</span></label>
              <select name="magasin_id" class="form-select" required>
                ${magasins.filter((m) => m.actif || m.id === selectedMagId).map((m) => `
                  <option value="${m.id}" ${Number(selectedMagId) === m.id ? 'selected' : ''}>
                    ${escapeHtml(m.code_magasin)} — ${escapeHtml(m.nom)}
                  </option>
                `).join('')}
              </select>
            </div>
          ` : ''}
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
          <div class="grid grid-2 gap-3">
            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">${isEdit ? 'Nouveau mot de passe (optionnel)' : 'Mot de passe (min. 6 car.) *'}</label>
              <input name="mot_de_passe" type="password" class="form-input" ${isEdit ? '' : 'required minlength="6"'}>
            </div>
            ${isEdit ? `
              <div class="form-group" style="margin-bottom:0">
                <label class="form-label">Statut du compte</label>
                <select name="actif" class="form-select">
                  <option value="1" ${u.actif ? 'selected' : ''}>Actif</option>
                  <option value="0" ${!u.actif ? 'selected' : ''}>Inactif</option>
                </select>
              </div>
            ` : `
              <div class="form-group flex items-end" style="margin-bottom:0">
                <label class="flex items-center gap-2 text-sm text-muted" style="cursor:pointer;padding-bottom:10px;">
                  <input type="checkbox" name="must_change_password" value="1">
                  Changer MDP à la 1ère connexion
                </label>
              </div>
            `}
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
      if (payload.magasin_id) payload.magasin_id = parseInt(payload.magasin_id, 10);
      if (payload.actif !== undefined) payload.actif = Number(payload.actif);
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

  container.querySelector('#users-filter-mag')?.addEventListener('change', loadUsers);
  container.querySelector('#btn-add-user').addEventListener('click', () => {
    const preMag = parseInt(container.querySelector('#users-filter-mag')?.value || '0', 10) || null;
    openUserModal(null, preMag);
  });

  await loadUsers();
  if (ctx.params?.openCreate) {
    openUserModal(null, ctx.params.magasin_id || null);
  }
}
