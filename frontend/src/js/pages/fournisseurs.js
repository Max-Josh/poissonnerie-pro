// ============================================================
//  pages/fournisseurs.js – CRUD Fournisseurs
// ============================================================
import { apiFetch, escapeHtml, fmtFCFA } from '../api.js';
import { icons } from '../icons.js';
import { confirmAction, showToast } from '../toast.js';

export async function renderFournisseurs(container, ctx) {
  const canDelete = ctx.hasMinRole('admin');

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Fournisseurs</h2>
          <p class="section-subtitle">Partenaires maritimes, mareyeurs et historique des commandes</p>
        </div>
        <button type="button" id="btn-add-fourn" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouveau fournisseur</span></button>
      </div>

      <div class="card">
        <div class="toolbar">
          <div class="search-input-wrapper">
            <span class="search-icon">${icons.search()}</span>
            <input id="fourn-search" type="search" placeholder="Nom, contact ou ville...">
          </div>
        </div>
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Fournisseur</th>
                <th>Contact</th>
                <th>Téléphone / Email</th>
                <th>Ville</th>
                <th class="text-right">Commandes</th>
                <th class="text-right">Total achats</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody id="fourn-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  let list = [];

  async function loadList() {
    const q = container.querySelector('#fourn-search').value.trim();
    const res = await apiFetch(`/api/fournisseurs${q ? `?search=${encodeURIComponent(q)}` : ''}`);
    list = res.data.fournisseurs || [];
    const tbody = container.querySelector('#fourn-tbody');

    if (list.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted" style="padding:36px;">Aucun fournisseur enregistré.</td></tr>`;
      return;
    }

    tbody.innerHTML = list.map((f) => `
      <tr>
        <td>
          <div class="font-semibold">${escapeHtml(f.nom)}</div>
          ${f.adresse ? `<div class="text-xs text-muted">${escapeHtml(f.adresse)}</div>` : ''}
        </td>
        <td>${escapeHtml(f.contact || '-')}</td>
        <td>
          <div class="text-mono text-xs">${escapeHtml(f.telephone || '-')}</div>
          <div class="text-xs text-muted">${escapeHtml(f.email || '')}</div>
        </td>
        <td>${escapeHtml(f.ville || '-')}</td>
        <td class="text-right"><span class="badge badge-ocean">${f.nb_commandes}</span></td>
        <td class="text-right text-mono font-semibold">${fmtFCFA(f.ca_total)}</td>
        <td class="text-right">
          <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary btn-sm" data-edit="${f.id}">${icons.edit()}</button>
            ${canDelete ? `<button type="button" class="btn btn-danger btn-sm" data-del="${f.id}">${icons.trash()}</button>` : ''}
          </div>
        </td>
      </tr>
    `).join('');

    tbody.querySelectorAll('[data-edit]').forEach((b) => {
      b.addEventListener('click', () => {
        const f = list.find((x) => x.id === parseInt(b.dataset.edit, 10));
        if (f) openModal(f);
      });
    });

    tbody.querySelectorAll('[data-del]').forEach((b) => {
      b.addEventListener('click', async () => {
        const f = list.find((x) => x.id === parseInt(b.dataset.del, 10));
        const ok = await confirmAction({
          title: `Supprimer ${f.nom} ?`,
          message: 'S\'il possède des approvisionnements, il sera archivé pour conserver l\'historique.',
          confirmText: 'Confirmer',
        });
        if (!ok) return;
        try {
          const r = await apiFetch(`/api/fournisseurs/${f.id}`, { method: 'DELETE' });
          showToast('success', r.message);
          await loadList();
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }

  function openModal(f = null) {
    const isEdit = Boolean(f);
    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">${isEdit ? 'Modifier fournisseur' : 'Nouveau fournisseur'}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="fourn-form">
        <div class="modal-body">
          <div class="form-group">
            <label class="form-label">Nom / Raison sociale <span class="required">*</span></label>
            <input name="nom" class="form-input" value="${escapeHtml(f?.nom || '')}" required>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Personne de contact</label>
              <input name="contact" class="form-input" value="${escapeHtml(f?.contact || '')}">
            </div>
            <div class="form-group">
              <label class="form-label">Téléphone</label>
              <input name="telephone" class="form-input" value="${escapeHtml(f?.telephone || '')}">
            </div>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Email</label>
              <input name="email" type="email" class="form-input" value="${escapeHtml(f?.email || '')}">
            </div>
            <div class="form-group">
              <label class="form-label">Ville</label>
              <input name="ville" class="form-input" value="${escapeHtml(f?.ville || '')}">
            </div>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Adresse</label>
            <input name="adresse" class="form-input" value="${escapeHtml(f?.adresse || '')}">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">${isEdit ? 'Enregistrer' : 'Créer'}</button>
        </div>
      </form>
    `);

    modal.querySelector('#fourn-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const payload = Object.fromEntries(new FormData(e.target).entries());
      try {
        const r = await apiFetch(isEdit ? `/api/fournisseurs/${f.id}` : '/api/fournisseurs', {
          method: isEdit ? 'PUT' : 'POST',
          body: JSON.stringify(payload),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await loadList();
      } catch (err) {
        showToast('error', err.message);
      }
    });
  }

  container.querySelector('#fourn-search').addEventListener('input', loadList);
  container.querySelector('#btn-add-fourn').addEventListener('click', () => openModal());
  await loadList();
}
