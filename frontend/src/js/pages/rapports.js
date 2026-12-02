// ============================================================
//  pages/rapports.js – Rapports mensuels, marges & export Excel
// ============================================================
import Chart from 'chart.js/auto';
import { apiFetch, downloadExcel, escapeHtml, fmtFCFA, paymentLabel, roleLabel } from '../api.js';
import { icons } from '../icons.js';
import { showToast } from '../toast.js';

let reportChart = null;

export async function renderRapports(container) {
  const defaultMois = new Date().toISOString().slice(0, 7);

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Rapports mensuels &amp; Rentabilité</h2>
          <p class="section-subtitle">Analyse détaillée par produit, vendeur et mode de paiement</p>
        </div>
        <div class="flex gap-2 flex-wrap">
          <input id="rap-mois" type="month" class="form-input" style="width:auto;" value="${defaultMois}">
          <button type="button" id="btn-rap-xlsx" class="btn btn-secondary btn-sm">${icons.download()}<span>Excel complet</span></button>
          <button type="button" id="btn-rap-print" class="btn btn-primary btn-sm">${icons.printer()}<span>Imprimer</span></button>
        </div>
      </div>

      <div id="rap-body"></div>
    </div>
  `;

  async function loadReport() {
    const mois = container.querySelector('#rap-mois').value || defaultMois;
    const res  = await apiFetch(`/api/rapports/mensuel?mois=${encodeURIComponent(mois)}`);
    const d    = res.data;
    const r    = d.resume;

    container.querySelector('#rap-body').innerHTML = `
      <div class="grid grid-4 gap-4 mb-6">
        <div class="kpi-card" style="--kpi-color: var(--ocean-500)">
          <div class="kpi-label">Chiffre d'affaires</div>
          <div class="kpi-value">${fmtFCFA(r.ca_total)}</div>
          <span class="text-xs text-muted">${r.nb_ventes} ventes validées</span>
        </div>
        <div class="kpi-card" style="--kpi-color: var(--emerald)">
          <div class="kpi-label">Marge brute estimée</div>
          <div class="kpi-value">${fmtFCFA(r.marge_estimee)}</div>
          <span class="text-xs text-muted">Coût achat : ${fmtFCFA(r.cout_achat)}</span>
        </div>
        <div class="kpi-card" style="--kpi-color: var(--violet)">
          <div class="kpi-label">Panier moyen</div>
          <div class="kpi-value">${fmtFCFA(r.panier_moyen)}</div>
          <span class="text-xs text-muted">Remises : ${fmtFCFA(r.total_remises)}</span>
        </div>
        <div class="kpi-card" style="--kpi-color: var(--amber)">
          <div class="kpi-label">Approvisionnements</div>
          <div class="kpi-value">${fmtFCFA(r.total_achats)}</div>
          <span class="text-xs text-muted">${r.nb_appros} bon(s) reçu(s)</span>
        </div>
      </div>

      <div class="card mb-6">
        <div class="card-header"><h3 class="card-header-title">Chiffre d'affaires journalier (${escapeHtml(d.mois)})</h3></div>
        <div class="card-body"><div class="chart-box"><canvas id="chart-rap-jour"></canvas></div></div>
      </div>

      <div class="grid grid-2 gap-4">
        <div class="card">
          <div class="card-header"><h3 class="card-header-title">Top produits du mois</h3></div>
          <div class="table-wrapper" style="border:none;border-radius:0;">
            <table class="table">
              <thead><tr><th>Produit</th><th class="text-right">Qté</th><th class="text-right">CA</th><th class="text-right">Marge</th></tr></thead>
              <tbody>
                ${(d.top_produits || []).length === 0
                  ? '<tr><td colspan="4" class="text-center text-muted">Aucune donnée</td></tr>'
                  : d.top_produits.map((p) => `
                    <tr>
                      <td class="font-semibold">${escapeHtml(p.nom)}</td>
                      <td class="text-right text-mono">${p.qte_vendue} ${escapeHtml(p.unite)}</td>
                      <td class="text-right text-mono">${fmtFCFA(p.ca_produit)}</td>
                      <td class="text-right text-mono text-emerald">${fmtFCFA(p.marge_produit)}</td>
                    </tr>
                  `).join('')}
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-header-title">Performance par vendeur &amp; paiement</h3></div>
          <div class="card-body">
            <h4 class="text-xs text-muted mb-2" style="text-transform:uppercase;">Par vendeur</h4>
            ${(d.par_vendeur || []).map((v) => `
              <div class="stat-row">
                <div class="stat-row-label"><strong>${escapeHtml(v.vendeur_nom)}</strong> <span class="badge badge-muted">${escapeHtml(roleLabel(v.role))}</span></div>
                <div class="text-xs text-muted">${v.nb_ventes} vente(s)</div>
                <div class="stat-row-value">${fmtFCFA(v.ca_total)}</div>
              </div>
            `).join('') || '<p class="text-sm text-muted">Aucune vente</p>'}

            <div class="divider"></div>
            <h4 class="text-xs text-muted mb-2" style="text-transform:uppercase;">Par mode de paiement</h4>
            ${(d.par_paiement || []).map((p) => `
              <div class="stat-row">
                <div class="stat-row-label">${escapeHtml(paymentLabel(p.mode_paiement))}</div>
                <div class="text-xs text-muted">${p.nb_ventes} vente(s)</div>
                <div class="stat-row-value">${fmtFCFA(p.total)}</div>
              </div>
            `).join('') || '<p class="text-sm text-muted">Aucun encaissement</p>'}
          </div>
        </div>
      </div>
    `;

    if (reportChart) reportChart.destroy();
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const ctxChart = container.querySelector('#chart-rap-jour').getContext('2d');
    reportChart = new Chart(ctxChart, {
      type: 'bar',
      data: {
        labels: d.par_jour.map((j) => j.jour.slice(8)),
        datasets: [{
          label: 'CA journalier (FCFA)',
          data: d.par_jour.map((j) => j.ca_jour),
          backgroundColor: '#0ea5e9',
          borderRadius: 6,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { grid: { display: false }, ticks: { color: isDark ? '#94a3b8' : '#64748b' } },
          y: { grid: { color: isDark ? 'rgba(148,163,184,0.12)' : 'rgba(15,23,42,0.06)' }, ticks: { color: isDark ? '#94a3b8' : '#64748b' } },
        },
      },
    });
  }

  container.querySelector('#rap-mois').addEventListener('change', loadReport);
  container.querySelector('#btn-rap-print').addEventListener('click', () => window.print());
  container.querySelector('#btn-rap-xlsx').addEventListener('click', async () => {
    try {
      await downloadExcel('complet');
      showToast('success', 'Fichier Excel généré.');
    } catch (err) {
      showToast('error', err.message);
    }
  });

  await loadReport();
}
