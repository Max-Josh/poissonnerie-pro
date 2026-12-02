// ============================================================
//  pages/produits.js – Catalogue, CRUD produits & correction stock
// ============================================================
import { apiFetch, escapeHtml, fmtFCFA } from '../api.js';
import { icons } from '../icons.js';
import { confirmAction, showToast } from '../toast.js';

export async function renderProduits(container, ctx) {
  const canEdit = ctx.hasMinRole('gerant');
  const catRes  = await apiFetch('/api/produits/categories');
  const categories = catRes.data.categories || [];

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Catalogue &amp; Stocks</h2>
          <p class="section-subtitle">Suivi des prix, seuils d'alerte et corrections auditées</p>
        </div>
        ${canEdit ? `<button type="button" id="btn-add-prod" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouveau produit</span></button>` : ''}
      </div>

      <div class="card">
        <div class="toolbar">
          <div class="search-input-wrapper">
            <span class="search-icon">${icons.search()}</span>
            <input id="prod-search" type="search" placeholder="Nom ou code SKU...">
          </div>
          <select id="prod-cat" class="form-select" style="width:auto;">
            <option value="">Toutes catégories</option>
            ${categories.map((c) => `<option value="${c.id}">${escapeHtml(c.nom)}</option>`).join('')}
          </select>
          <label class="flex items-center gap-2 text-sm text-muted" style="cursor:pointer;">
            <input id="prod-inactifs" type="checkbox"> Inclure inactifs
          </label>
        </div>

        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Code</th>
                <th>Produit</th>
                <th>Catégorie</th>
                <th class="text-right">P. Achat</th>
                <th class="text-right">P. Vente</th>
                <th class="text-right">Stock</th>
                <th>Statut</th>
                ${canEdit ? '<th class="text-right">Actions</th>' : ''}
              </tr>
            </thead>
            <tbody id="prod-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  let currentList = [];

  async function loadProducts() {
    const params = new URLSearchParams();
    const s = container.querySelector('#prod-search').value.trim();
    const c = container.querySelector('#prod-cat').value;
    const inactifs = container.querySelector('#prod-inactifs').checked;
    if (s) params.set('search', s);
    if (c) params.set('categorie_id', c);
    if (inactifs) params.set('avec_inactifs', '1');

    const res = await apiFetch(`/api/produits?${params.toString()}`);
    currentList = res.data.produits || [];
    const tbody = container.querySelector('#prod-tbody');

    if (currentList.length === 0) {
      tbody.innerHTML = `<tr><td colspan="${canEdit ? 8 : 7}" class="text-center text-muted" style="padding:36px;">Aucun produit trouvé.</td></tr>`;
      return;
    }

    tbody.innerHTML = currentList.map((p) => {
      const low = p.stock_actuel <= p.stock_minimum;
      const stockBadge = p.stock_actuel <= 0 ? 'badge-rose' : (low ? 'badge-amber' : 'badge-emerald');
      return `
        <tr>
          <td class="text-mono text-xs">${escapeHtml(p.code_produit || '-')}</td>
          <td>
            <div class="font-semibold">${escapeHtml(p.nom)}</div>
            ${p.description ? `<div class="text-xs text-muted">${escapeHtml(p.description)}</div>` : ''}
          </td>
          <td><span class="badge badge-muted">${escapeHtml(p.categorie_nom || 'Général')}</span></td>
          <td class="text-right text-mono">${fmtFCFA(p.prix_achat)}</td>
          <td class="text-right text-mono font-bold">${fmtFCFA(p.prix_vente)}</td>
          <td class="text-right">
            <span class="badge ${stockBadge}">${p.stock_actuel} ${escapeHtml(p.unite)}</span>
            <div class="text-xs text-muted">min: ${p.stock_minimum}</div>
          </td>
          <td>
            <span class="badge ${p.actif ? 'badge-ocean' : 'badge-muted'}">${p.actif ? 'Actif' : 'Archivé'}</span>
          </td>
          ${canEdit ? `
            <td class="text-right">
              <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary btn-sm" data-stock="${p.id}">Stock</button>
                <button type="button" class="btn btn-secondary btn-sm" data-edit="${p.id}">${icons.edit()}</button>
                ${p.actif ? `<button type="button" class="btn btn-danger btn-sm" data-del="${p.id}">${icons.trash()}</button>` : ''}
              </div>
            </td>
          ` : ''}
        </tr>
      `;
    }).join('');

    if (canEdit) {
      tbody.querySelectorAll('[data-edit]').forEach((b) => {
        b.addEventListener('click', () => {
          const prod = currentList.find((x) => x.id === parseInt(b.dataset.edit, 10));
          if (prod) openProductModal(prod);
        });
      });

      tbody.querySelectorAll('[data-stock]').forEach((b) => {
        b.addEventListener('click', () => {
          const prod = currentList.find((x) => x.id === parseInt(b.dataset.stock, 10));
          if (prod) openStockModal(prod);
        });
      });

      tbody.querySelectorAll('[data-del]').forEach((b) => {
        b.addEventListener('click', async () => {
          const prod = currentList.find((x) => x.id === parseInt(b.dataset.del, 10));
          const ok = await confirmAction({
            title: `Désactiver ${prod.nom} ?`,
            message: 'Le produit n\'apparaîtra plus en caisse mais restera dans les rapports passés.',
            confirmText: 'Désactiver',
          });
          if (!ok) return;
          try {
            const r = await apiFetch(`/api/produits/${prod.id}`, { method: 'DELETE' });
            showToast('success', r.message);
            await ctx.refreshBadges();
            await loadProducts();
          } catch (err) {
            showToast('error', err.message);
          }
        });
      });
    }
  }

  function openProductModal(prod = null) {
    const isEdit = Boolean(prod);
    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">${isEdit ? 'Modifier le produit' : 'Nouveau produit'}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="prod-form">
        <div class="modal-body">
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Nom <span class="required">*</span></label>
              <input name="nom" class="form-input" value="${escapeHtml(prod?.nom || '')}" required>
            </div>
            <div class="form-group">
              <label class="form-label">Code SKU</label>
              <input name="code_produit" class="form-input" value="${escapeHtml(prod?.code_produit || '')}" placeholder="Ex: P011">
            </div>
          </div>

          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Catégorie</label>
              <select name="categorie_id" class="form-select">
                <option value="">-- Aucune --</option>
                ${categories.map((c) => `<option value="${c.id}" ${prod?.categorie_id === c.id ? 'selected' : ''}>${escapeHtml(c.nom)}</option>`).join('')}
              </select>
            </div>
            <div class="form-group">
              <label class="form-label">Unité</label>
              <select name="unite" class="form-select">
                ${['kg', 'g', 'piece', 'lot', 'litre'].map((u) => `<option value="${u}" ${(prod?.unite || 'kg') === u ? 'selected' : ''}>${u}</option>`).join('')}
              </select>
            </div>
          </div>

          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Prix d'achat (FCFA)</label>
              <input name="prix_achat" type="number" min="0" step="50" class="form-input" value="${prod?.prix_achat ?? 0}">
            </div>
            <div class="form-group">
              <label class="form-label">Prix de vente (FCFA) <span class="required">*</span></label>
              <input name="prix_vente" type="number" min="0" step="50" class="form-input" value="${prod?.prix_vente ?? ''}" required>
            </div>
          </div>

          <div class="grid grid-2 gap-3">
            ${!isEdit ? `
              <div class="form-group">
                <label class="form-label">Stock initial</label>
                <input name="stock_actuel" type="number" min="0" step="0.5" class="form-input" value="0">
              </div>
            ` : ''}
            <div class="form-group">
              <label class="form-label">Seuil d'alerte minimum</label>
              <input name="stock_minimum" type="number" min="0" step="0.5" class="form-input" value="${prod?.stock_minimum ?? 5}">
            </div>
          </div>

          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Description</label>
            <input name="description" class="form-input" value="${escapeHtml(prod?.description || '')}">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">${isEdit ? 'Enregistrer' : 'Créer'}</button>
        </div>
      </form>
    `);

    modal.querySelector('#prod-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      const payload = Object.fromEntries(fd.entries());
      try {
        const r = await apiFetch(isEdit ? `/api/produits/${prod.id}` : '/api/produits', {
          method: isEdit ? 'PUT' : 'POST',
          body: JSON.stringify(payload),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await ctx.refreshBadges();
        await loadProducts();
      } catch (err) {
        showToast('error', err.message);
      }
    });
  }

  function openStockModal(prod) {
    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">Correction stock — ${escapeHtml(prod.nom)}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="stock-corr-form">
        <div class="modal-body">
          <div class="alert alert-info mb-4">
            Stock actuel : <strong>${prod.stock_actuel} ${escapeHtml(prod.unite)}</strong>. Toute modification est tracée dans les mouvements.
          </div>
          <div class="form-group">
            <label class="form-label">Nouvelle quantité en stock (${escapeHtml(prod.unite)})</label>
            <input name="nouvelle_quantite" type="number" min="0" step="0.1" class="form-input" value="${prod.stock_actuel}" required>
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Motif de l'inventaire / correction</label>
            <input name="motif" class="form-input" placeholder="Ex: Inventaire physique, perte fraîcheur..." required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">Valider la correction</button>
        </div>
      </form>
    `);

    modal.querySelector('#stock-corr-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const r = await apiFetch('/api/stock/correction', {
          method: 'POST',
          body: JSON.stringify({
            produit_id: prod.id,
            nouvelle_quantite: parseFloat(fd.get('nouvelle_quantite')),
            motif: fd.get('motif'),
          }),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await ctx.refreshBadges();
        await loadProducts();
      } catch (err) {
        showToast('error', err.message);
      }
    });
  }

  container.querySelector('#prod-search').addEventListener('input', loadProducts);
  container.querySelector('#prod-cat').addEventListener('change', loadProducts);
  container.querySelector('#prod-inactifs').addEventListener('change', loadProducts);
  container.querySelector('#btn-add-prod')?.addEventListener('click', () => openProductModal());

  await loadProducts();
}
