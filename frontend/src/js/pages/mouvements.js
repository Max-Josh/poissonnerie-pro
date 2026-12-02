// ============================================================
//  pages/mouvements.js – Historique complet des mouvements de stock
// ============================================================
import { apiFetch, escapeHtml, fmtDate } from '../api.js';

export async function renderMouvements(container) {
  const prodRes  = await apiFetch('/api/produits?avec_inactifs=1');
  const produits = prodRes.data.produits || [];

  container.innerHTML = `
    <div class="page-transition">
      <div class="card">
        <div class="toolbar">
          <select id="mvt-prod" class="form-select" style="width:auto;">
            <option value="">Tous produits</option>
            ${produits.map((p) => `<option value="${p.id}">${escapeHtml(p.nom)}</option>`).join('')}
          </select>
          <select id="mvt-type" class="form-select" style="width:auto;">
            <option value="">Tous types</option>
            <option value="entree">Entrées</option>
            <option value="sortie">Sorties</option>
            <option value="correction">Corrections</option>
            <option value="retour">Retours</option>
          </select>
          <input id="mvt-debut" type="date" class="form-input" style="width:auto;">
          <input id="mvt-fin" type="date" class="form-input" style="width:auto;">
          <button type="button" id="btn-mvt-filter" class="btn btn-primary btn-sm">Filtrer</button>
        </div>

        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Date</th>
                <th>Produit</th>
                <th>Type</th>
                <th class="text-right">Quantité</th>
                <th class="text-right">Avant → Après</th>
                <th>Agent</th>
                <th>Notes</th>
              </tr>
            </thead>
            <tbody id="mvt-tbody"></tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  const badgeMap = {
    entree:     ['badge-emerald', 'Entrée'],
    sortie:     ['badge-ocean',   'Sortie'],
    correction: ['badge-amber',   'Correction'],
    retour:     ['badge-violet',  'Retour'],
  };

  async function loadMvts() {
    const params = new URLSearchParams();
    const pid = container.querySelector('#mvt-prod').value;
    const typ = container.querySelector('#mvt-type').value;
    const d1  = container.querySelector('#mvt-debut').value;
    const d2  = container.querySelector('#mvt-fin').value;
    if (pid) params.set('produit_id', pid);
    if (typ) params.set('type_mouvement', typ);
    if (d1)  params.set('debut', d1);
    if (d2)  params.set('fin', d2);

    const res   = await apiFetch(`/api/stock/mouvements?${params.toString()}`);
    const list  = res.data.mouvements || [];
    const tbody = container.querySelector('#mvt-tbody');

    if (list.length === 0) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center text-muted" style="padding:36px;">Aucun mouvement trouvé.</td></tr>`;
      return;
    }

    tbody.innerHTML = list.map((m) => {
      const [cls, lbl] = badgeMap[m.type_mouvement] || ['badge-muted', m.type_mouvement];
      return `
        <tr>
          <td class="text-sm">${fmtDate(m.date_mouvement)}</td>
          <td class="font-semibold">${escapeHtml(m.produit_nom)}</td>
          <td><span class="badge ${cls}">${lbl}</span></td>
          <td class="text-right text-mono font-bold">${m.quantite} ${escapeHtml(m.unite)}</td>
          <td class="text-right text-mono text-sm">${m.stock_avant ?? '-'} → <strong>${m.stock_apres ?? '-'}</strong></td>
          <td>${escapeHtml(m.agent_nom || '-')}</td>
          <td class="text-sm text-muted">${escapeHtml(m.notes || '-')}</td>
        </tr>
      `;
    }).join('');
  }

  container.querySelector('#btn-mvt-filter').addEventListener('click', loadMvts);
  await loadMvts();
}
