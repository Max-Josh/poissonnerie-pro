// ============================================================
//  pages/magasins.js – Vue & gestion des magasins
// ============================================================
import { apiFetch, escapeHtml, fmtFCFA } from '../api.js';
import { icons } from '../icons.js';
import { showToast } from '../toast.js';

export async function renderMagasins(container, ctx) {
  const isSuper = ctx.user.role === 'super_admin';

  const res = await apiFetch('/api/magasins');
  const magasins = res.data.magasins || [];

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Magasins &amp; Points de vente</h2>
          <p class="section-subtitle">Vue consolidée des établissements</p>
        </div>
        ${isSuper ? `<button type="button" id="btn-add-mag" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouveau magasin</span></button>` : ''}
      </div>

      <div class="grid grid-2 gap-4">
        ${magasins.map((m) => `
          <div class="card">
            <div class="card-header">
              <div>
                <span class="badge badge-ocean text-mono">${escapeHtml(m.code_magasin)}</span>
                <h3 class="card-header-title mt-1">${escapeHtml(m.nom)}</h3>
              </div>
              <span class="badge ${m.actif ? 'badge-emerald' : 'badge-rose'}">${m.actif ? 'Actif' : 'Inactif'}</span>
            </div>
            <div class="card-body">
              <p class="text-sm text-muted mb-4">${escapeHtml(m.adresse || '')} ${escapeHtml(m.ville || '')}</p>
              <div class="grid grid-3 gap-2">
                <div><div class="text-xs text-muted">Produits</div><strong class="text-mono">${m.nb_produits}</strong></div>
                <div><div class="text-xs text-muted">Équipe</div><strong class="text-mono">${m.nb_utilisateurs}</strong></div>
                <div><div class="text-xs text-muted">CA cumulé</div><strong class="text-mono text-ocean">${fmtFCFA(m.ca_total)}</strong></div>
              </div>
            </div>
          </div>
        `).join('')}
      </div>
    </div>
  `;

  if (isSuper) {
    container.querySelector('#btn-add-mag')?.addEventListener('click', () => {
      const modal = ctx.openModal(`
        <div class="modal-header">
          <h3 class="modal-title">Créer un magasin</h3>
          <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
        </div>
        <form id="mag-form">
          <div class="modal-body">
            <div class="grid grid-2 gap-3">
              <div class="form-group">
                <label class="form-label">Code magasin *</label>
                <input name="code_magasin" class="form-input" placeholder="MAG003" required>
              </div>
              <div class="form-group">
                <label class="form-label">Nom *</label>
                <input name="nom" class="form-input" required>
              </div>
            </div>
            <div class="grid grid-2 gap-3">
              <div class="form-group">
                <label class="form-label">Ville</label>
                <input name="ville" class="form-input">
              </div>
              <div class="form-group">
                <label class="form-label">Téléphone</label>
                <input name="telephone" class="form-input">
              </div>
            </div>
            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">Adresse</label>
              <input name="adresse" class="form-input">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
            <button type="submit" class="btn btn-primary">Créer</button>
          </div>
        </form>
      `);

      modal.querySelector('#mag-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
          const r = await apiFetch('/api/magasins', {
            method: 'POST',
            body: JSON.stringify(Object.fromEntries(new FormData(e.target).entries())),
          });
          ctx.closeModal();
          showToast('success', r.message);
          await renderMagasins(container, ctx);
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }
}
