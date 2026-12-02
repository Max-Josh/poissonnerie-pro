// ============================================================
//  pages/historique.js – Historique des ventes, factures & annulations
// ============================================================
import { apiFetch, escapeHtml, fmtDate, fmtFCFA, paymentLabel } from '../api.js';
import { icons } from '../icons.js';
import { openInvoiceModal } from '../invoiceModal.js';
import { confirmAction, showToast } from '../toast.js';

export async function renderHistorique(container, ctx) {
  const today = new Date().toISOString().slice(0, 10);
  const monthStart = today.slice(0, 7) + '-01';
  const canCancel  = ctx.hasMinRole('gerant');

  container.innerHTML = `
    <div class="page-transition">
      <div class="card">
        <div class="toolbar">
          <div class="search-input-wrapper">
            <span class="search-icon">${icons.search()}</span>
            <input id="hist-search" type="search" placeholder="Facture ou client...">
          </div>
          <input id="hist-debut" type="date" class="form-input" style="width:auto;" value="${monthStart}">
          <input id="hist-fin" type="date" class="form-input" style="width:auto;" value="${today}">
          <select id="hist-statut" class="form-select" style="width:auto;">
            <option value="tous">Tous statuts</option>
            <option value="valide">Validées</option>
            <option value="annule">Annulées</option>
          </select>
          <button type="button" id="btn-hist-filter" class="btn btn-primary btn-sm">Filtrer</button>
        </div>
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Facture</th>
                <th>Date</th>
                <th>Client</th>
                <th>Vendeur</th>
                <th>Paiement</th>
                <th>Total TTC</th>
                <th>Statut</th>
                <th class="text-right">Actions</th>
              </tr>
            </thead>
            <tbody id="hist-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  async function loadList() {
    const params = new URLSearchParams({
      debut:  container.querySelector('#hist-debut').value,
      fin:    container.querySelector('#hist-fin').value,
      statut: container.querySelector('#hist-statut').value,
      search: container.querySelector('#hist-search').value.trim(),
    });
    const res    = await apiFetch(`/api/ventes?${params.toString()}`);
    const ventes = res.data.ventes || [];
    const tbody  = container.querySelector('#hist-tbody');

    if (ventes.length === 0) {
      tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted" style="padding:36px;">Aucune vente sur cette période.</td></tr>`;
      return;
    }

    tbody.innerHTML = ventes.map((v) => `
      <tr>
        <td class="text-mono font-semibold">${escapeHtml(v.numero_facture)}</td>
        <td class="text-sm">${fmtDate(v.date_vente)}</td>
        <td>${escapeHtml(v.client_nom || 'Client comptoir')}</td>
        <td>${escapeHtml(v.vendeur_nom)}</td>
        <td><span class="badge badge-ocean">${escapeHtml(paymentLabel(v.mode_paiement))}</span></td>
        <td class="text-mono font-bold">${fmtFCFA(v.total_ttc)}</td>
        <td>
          <span class="badge ${v.statut === 'annule' ? 'badge-rose' : 'badge-emerald'}">
            ${v.statut === 'annule' ? 'Annulée' : 'Validée'}
          </span>
        </td>
        <td class="text-right">
          <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary btn-sm" data-view="${v.id}">Facture</button>
            ${canCancel && v.statut === 'valide'
              ? `<button type="button" class="btn btn-danger btn-sm" data-cancel="${v.id}" data-num="${escapeHtml(v.numero_facture)}">Annuler</button>`
              : ''}
          </div>
        </td>
      </tr>
    `).join('');

    tbody.querySelectorAll('[data-view]').forEach((b) => {
      b.addEventListener('click', () => openInvoiceModal(b.dataset.view, ctx.openModal));
    });

    tbody.querySelectorAll('[data-cancel]').forEach((b) => {
      b.addEventListener('click', async () => {
        const ok = await confirmAction({
          title: `Annuler la vente ${b.dataset.num} ?`,
          message: 'Le stock des articles vendus sera automatiquement restauré.',
          confirmText: 'Confirmer l\'annulation',
          danger: true,
        });
        if (!ok) return;
        try {
          const r = await apiFetch(`/api/ventes/${b.dataset.cancel}`, { method: 'DELETE' });
          showToast('success', r.message);
          await ctx.refreshBadges();
          await loadList();
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }

  container.querySelector('#btn-hist-filter').addEventListener('click', loadList);
  container.querySelector('#hist-search').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') loadList();
  });

  await loadList();
}
