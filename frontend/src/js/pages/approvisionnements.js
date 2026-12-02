// ============================================================
//  pages/approvisionnements.js – Bons d'approvisionnement & réception
// ============================================================
import { apiFetch, escapeHtml, fmtDate, fmtFCFA } from '../api.js';
import { icons } from '../icons.js';
import { showToast } from '../toast.js';

export async function renderApprovisionnements(container, ctx) {
  const today      = new Date().toISOString().slice(0, 10);
  const monthStart = today.slice(0, 7) + '-01';

  const [fournRes, prodRes] = await Promise.all([
    apiFetch('/api/fournisseurs'),
    apiFetch('/api/produits'),
  ]);
  const fournisseurs = fournRes.data.fournisseurs || [];
  const produits     = prodRes.data.produits || [];

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Approvisionnements</h2>
          <p class="section-subtitle">Réception des arrivages et mise à jour automatique des stocks</p>
        </div>
        <button type="button" id="btn-new-appro" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouvel arrivage</span></button>
      </div>

      <div class="card">
        <div class="toolbar">
          <input id="app-debut" type="date" class="form-input" style="width:auto;" value="${monthStart}">
          <input id="app-fin" type="date" class="form-input" style="width:auto;" value="${today}">
          <button type="button" id="btn-app-filter" class="btn btn-primary btn-sm">Filtrer</button>
        </div>
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>N° Bon</th>
                <th>Date</th>
                <th>Fournisseur</th>
                <th>Agent</th>
                <th>Articles</th>
                <th class="text-right">Total</th>
                <th class="text-right">Détails</th>
              </tr>
            </thead>
            <tbody id="app-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  async function loadAppros() {
    const params = new URLSearchParams({
      debut: container.querySelector('#app-debut').value,
      fin:   container.querySelector('#app-fin').value,
    });
    const res   = await apiFetch(`/api/approvisionnements?${params.toString()}`);
    const list  = res.data.approvisionnements || [];
    const tbody = container.querySelector('#app-tbody');

    if (list.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted" style="padding:36px;">Aucun bon d'approvisionnement sur cette période.</td></tr>`;
      return;
    }

    tbody.innerHTML = list.map((a) => `
      <tr>
        <td class="text-mono font-semibold">${escapeHtml(a.numero_bon)}</td>
        <td class="text-sm">${fmtDate(a.date_appro)}</td>
        <td>${escapeHtml(a.fournisseur_nom || 'Direct / Sans fournisseur')}</td>
        <td>${escapeHtml(a.agent_nom || '-')}</td>
        <td><span class="badge badge-ocean">${a.nb_articles} ligne(s)</span></td>
        <td class="text-right text-mono font-bold">${fmtFCFA(a.total)}</td>
        <td class="text-right">
          <button type="button" class="btn btn-secondary btn-sm" data-detail="${a.id}">Voir</button>
        </td>
      </tr>
    `).join('');

    tbody.querySelectorAll('[data-detail]').forEach((b) => {
      b.addEventListener('click', async () => {
        try {
          const r = await apiFetch(`/api/approvisionnements?id=${b.dataset.detail}`);
          const a = r.data.approvisionnement;
          ctx.openModal(`
            <div class="modal-header">
              <h3 class="modal-title">Bon ${escapeHtml(a.numero_bon)}</h3>
              <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
            </div>
            <div class="modal-body">
              <p class="text-sm text-muted mb-4">Fournisseur : <strong>${escapeHtml(a.fournisseur_nom || '-')}</strong> · Réf BL : ${escapeHtml(a.numero_bon_fournisseur || '-')}</p>
              <div class="table-wrapper">
                <table class="table">
                  <thead><tr><th>Produit</th><th class="text-right">Qté</th><th class="text-right">P.U. Achat</th><th class="text-right">Sous-total</th></tr></thead>
                  <tbody>
                    ${(a.lignes || []).map((l) => `
                      <tr>
                        <td>${escapeHtml(l.produit_nom)}</td>
                        <td class="text-right text-mono">${l.quantite} ${escapeHtml(l.unite)}</td>
                        <td class="text-right text-mono">${fmtFCFA(l.prix_achat_unit)}</td>
                        <td class="text-right text-mono font-bold">${fmtFCFA(l.sous_total)}</td>
                      </tr>
                    `).join('')}
                  </tbody>
                </table>
              </div>
              <div class="text-right mt-4 font-bold text-lg">Total : <span class="text-mono text-ocean">${fmtFCFA(a.total)}</span></div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-close-modal>Fermer</button>
            </div>
          `, 'modal-lg');
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }

  function openNewApproModal() {
    const lignes = [{ produit_id: produits[0]?.id || '', quantite: 10, prix_unitaire: produits[0]?.prix_achat || 0 }];

    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">Nouvel approvisionnement</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="appro-form">
        <div class="modal-body">
          <div class="grid grid-2 gap-3 mb-4">
            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">Fournisseur</label>
              <select name="fournisseur_id" class="form-select">
                <option value="">-- Direct / Sans fournisseur --</option>
                ${fournisseurs.map((f) => `<option value="${f.id}">${escapeHtml(f.nom)}</option>`).join('')}
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0">
              <label class="form-label">N° Bon fournisseur (BL)</label>
              <input name="numero_bon_fournisseur" class="form-input" placeholder="Ex: BL-2026-089">
            </div>
          </div>

          <div class="flex justify-between items-center mb-2">
            <strong class="text-sm">Lignes de réception</strong>
            <button type="button" id="btn-add-line" class="btn btn-secondary btn-sm">${icons.plus()}<span>Ajouter ligne</span></button>
          </div>

          <div id="appro-lines"></div>
          <div class="text-right mt-4 font-bold">Total estimé : <span id="appro-total" class="text-mono text-ocean">0 FCFA</span></div>

          <div class="form-group mt-4" style="margin-bottom:0">
            <label class="form-label">Notes</label>
            <input name="notes" class="form-input" placeholder="Qualité, observations...">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">Valider la réception</button>
        </div>
      </form>
    `, 'modal-lg');

    function renderLines() {
      const wrap = modal.querySelector('#appro-lines');
      wrap.innerHTML = lignes.map((l, idx) => `
        <div class="grid gap-2 mb-2" style="grid-template-columns:2fr 1fr 1fr auto;align-items:center;">
          <select class="form-select" data-lprod="${idx}">
            ${produits.map((p) => `<option value="${p.id}" ${String(l.produit_id) === String(p.id) ? 'selected' : ''}>${escapeHtml(p.nom)} (${escapeHtml(p.unite)})</option>`).join('')}
          </select>
          <input type="number" step="0.5" min="0.1" class="form-input" value="${l.quantite}" data-lqte="${idx}" placeholder="Qté">
          <input type="number" step="50" min="0" class="form-input" value="${l.prix_unitaire}" data-lpu="${idx}" placeholder="P.U.">
          <button type="button" class="btn btn-danger btn-sm" data-ldel="${idx}">${icons.trash()}</button>
        </div>
      `).join('');

      const total = lignes.reduce((s, l) => s + (parseFloat(l.quantite) || 0) * (parseFloat(l.prix_unitaire) || 0), 0);
      modal.querySelector('#appro-total').textContent = fmtFCFA(total);

      wrap.querySelectorAll('[data-lprod]').forEach((s) => s.addEventListener('change', () => {
        const i = parseInt(s.dataset.lprod, 10);
        lignes[i].produit_id = parseInt(s.value, 10);
        const prod = produits.find((p) => p.id === lignes[i].produit_id);
        if (prod) lignes[i].prix_unitaire = prod.prix_achat;
        renderLines();
      }));
      wrap.querySelectorAll('[data-lqte]').forEach((inp) => inp.addEventListener('input', () => {
        lignes[parseInt(inp.dataset.lqte, 10)].quantite = parseFloat(inp.value) || 0;
        modal.querySelector('#appro-total').textContent = fmtFCFA(
          lignes.reduce((s, l) => s + (parseFloat(l.quantite) || 0) * (parseFloat(l.prix_unitaire) || 0), 0)
        );
      }));
      wrap.querySelectorAll('[data-lpu]').forEach((inp) => inp.addEventListener('input', () => {
        lignes[parseInt(inp.dataset.lpu, 10)].prix_unitaire = parseFloat(inp.value) || 0;
        modal.querySelector('#appro-total').textContent = fmtFCFA(
          lignes.reduce((s, l) => s + (parseFloat(l.quantite) || 0) * (parseFloat(l.prix_unitaire) || 0), 0)
        );
      }));
      wrap.querySelectorAll('[data-ldel]').forEach((b) => b.addEventListener('click', () => {
        if (lignes.length > 1) {
          lignes.splice(parseInt(b.dataset.ldel, 10), 1);
          renderLines();
        }
      }));
    }

    modal.querySelector('#btn-add-line').addEventListener('click', () => {
      lignes.push({ produit_id: produits[0]?.id || '', quantite: 5, prix_unitaire: produits[0]?.prix_achat || 0 });
      renderLines();
    });

    modal.querySelector('#appro-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.target);
      try {
        const r = await apiFetch('/api/approvisionnements', {
          method: 'POST',
          body: JSON.stringify({
            fournisseur_id: fd.get('fournisseur_id') || null,
            numero_bon_fournisseur: fd.get('numero_bon_fournisseur'),
            notes: fd.get('notes'),
            articles: lignes.map((l) => ({
              produit_id: parseInt(l.produit_id, 10),
              quantite: parseFloat(l.quantite),
              prix_unitaire: parseFloat(l.prix_unitaire),
            })),
          }),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await ctx.refreshBadges();
        await loadAppros();
      } catch (err) {
        showToast('error', err.message);
      }
    });

    renderLines();
  }

  container.querySelector('#btn-app-filter').addEventListener('click', loadAppros);
  container.querySelector('#btn-new-appro').addEventListener('click', openNewApproModal);
  await loadAppros();
}
