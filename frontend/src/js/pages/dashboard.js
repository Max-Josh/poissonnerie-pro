// ============================================================
//  pages/dashboard.js – KPIs, Chart.js 30j, Top produits, Alertes
// ============================================================
import Chart from 'chart.js/auto';
import { apiFetch, downloadExcel, escapeHtml, fmtDate, fmtFCFA, paymentLabel } from '../api.js';
import { icons } from '../icons.js';
import { openInvoiceModal } from '../invoiceModal.js';
import { showToast } from '../toast.js';

let revenueChart = null;
let paymentChart = null;

export async function renderDashboard(container, ctx) {
  const res = await apiFetch('/api/dashboard/stats');
  const d   = res.data;

  const trendPct = d.ca_hier > 0
    ? Math.round(((d.ca_jour - d.ca_hier) / d.ca_hier) * 100)
    : (d.ca_jour > 0 ? 100 : 0);

  const alertesHtml = d.alertes_stock.length === 0
    ? `<div class="alert alert-success">Tous les produits sont au-dessus du seuil minimum.</div>`
    : d.alertes_stock.map((a) => `
      <div class="stock-alert-item">
        <span class="status-dot ${a.stock_actuel <= 0 ? 'danger' : 'warning'}"></span>
        <div class="stock-alert-name">
          <div>${escapeHtml(a.nom)}</div>
          <div class="text-xs text-muted">Seuil min : ${a.stock_minimum} ${escapeHtml(a.unite)}</div>
        </div>
        <div class="stock-alert-qty">${a.stock_actuel} ${escapeHtml(a.unite)}</div>
      </div>
    `).join('');

  const maxTopCA = Math.max(...d.top5_produits.map((p) => p.ca_total), 1);
  const topHtml = d.top5_produits.length === 0
    ? `<div class="empty-state"><p class="empty-state-text">Aucune vente enregistrée ce mois-ci.</p></div>`
    : d.top5_produits.map((p) => {
      const pct = Math.round((p.ca_total / maxTopCA) * 100);
      return `
        <div class="stat-row">
          <div class="stat-row-label">
            <div class="font-semibold">${escapeHtml(p.nom)}</div>
            <div class="text-xs text-muted">${p.qte_totale} ${escapeHtml(p.unite)} vendus</div>
          </div>
          <div class="stat-bar">
            <div class="progress-bar"><div class="progress-fill" style="width:${pct}%"></div></div>
          </div>
          <div class="stat-row-value">${fmtFCFA(p.ca_total)}</div>
        </div>
      `;
    }).join('');

  const recentHtml = d.dernieres_ventes.length === 0
    ? `<tr><td colspan="6" class="text-center text-muted">Aucune vente récente</td></tr>`
    : d.dernieres_ventes.map((v) => `
      <tr>
        <td class="text-mono font-semibold">${escapeHtml(v.numero_facture)}</td>
        <td>${escapeHtml(v.client_nom || 'Client comptoir')}</td>
        <td>${escapeHtml(v.vendeur)}</td>
        <td><span class="badge badge-ocean">${escapeHtml(paymentLabel(v.mode_paiement))}</span></td>
        <td class="text-mono font-bold">${fmtFCFA(v.total_ttc)}</td>
        <td class="text-right">
          <button type="button" class="btn btn-secondary btn-sm" data-invoice-id="${v.id}">Facture</button>
        </td>
      </tr>
    `).join('');

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Pilotage du magasin</h2>
          <p class="section-subtitle">Performances commerciales, état des stocks et encaissements</p>
        </div>
        <div class="flex gap-2">
          <button type="button" class="btn btn-secondary btn-sm" id="btn-export-xlsx">${icons.download()}<span>Export Excel</span></button>
          <button type="button" class="btn btn-primary btn-sm" id="btn-go-pos">${icons.cart()}<span>Ouvrir la caisse</span></button>
        </div>
      </div>

      <div class="grid grid-4 gap-4 mb-6">
        <div class="kpi-card" style="--kpi-color: var(--ocean-500)">
          <div class="kpi-label">Chiffre d'affaires du jour</div>
          <div class="kpi-value">${fmtFCFA(d.ca_jour)}</div>
          <span class="kpi-trend ${trendPct >= 0 ? 'up' : 'down'}">${trendPct >= 0 ? '↑' : '↓'} ${Math.abs(trendPct)}% vs hier</span>
        </div>
        <div class="kpi-card" style="--kpi-color: var(--emerald)">
          <div class="kpi-label">Chiffre d'affaires du mois</div>
          <div class="kpi-value">${fmtFCFA(d.ca_mois)}</div>
          <span class="kpi-trend up">${d.nb_ventes_mois} ventes ce mois</span>
        </div>
        <div class="kpi-card" style="--kpi-color: var(--amber)">
          <div class="kpi-label">Ventes aujourd'hui</div>
          <div class="kpi-value">${d.nb_ventes_jour}</div>
          <span class="text-xs text-muted">${d.nb_produits} produits actifs au catalogue</span>
        </div>
        <div class="kpi-card" style="--kpi-color: ${d.alertes_stock.length > 0 ? 'var(--rose)' : 'var(--emerald)'}">
          <div class="kpi-label">Alertes stock</div>
          <div class="kpi-value">${d.alertes_stock.length}</div>
          <span class="text-xs text-muted">Valeur stock : ${fmtFCFA(d.valeur_stock_vente)}</span>
        </div>
      </div>

      <div class="dash-charts-grid">
        <div class="card">
          <div class="card-header">
            <h3 class="card-header-title">Évolution du CA (30 derniers jours)</h3>
          </div>
          <div class="card-body">
            <div class="chart-box"><canvas id="chart-ca-30"></canvas></div>
          </div>
        </div>
        <div class="card">
          <div class="card-header">
            <h3 class="card-header-title">Modes de paiement (mois)</h3>
          </div>
          <div class="card-body">
            <div class="chart-box"><canvas id="chart-payments"></canvas></div>
          </div>
        </div>
      </div>

      <div class="grid grid-2 gap-4 mb-6">
        <div class="card">
          <div class="card-header">
            <h3 class="card-header-title">Top 5 produits du mois</h3>
            <button type="button" class="btn btn-ghost btn-sm" id="btn-go-rapports">Voir rapports →</button>
          </div>
          <div class="card-body">${topHtml}</div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3 class="card-header-title">Alertes seuil de stock</h3>
            <button type="button" class="btn btn-ghost btn-sm" id="btn-go-produits">Gérer stock →</button>
          </div>
          <div class="card-body">${alertesHtml}</div>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h3 class="card-header-title">Dernières ventes validées</h3>
          <button type="button" class="btn btn-ghost btn-sm" id="btn-go-hist">Historique complet →</button>
        </div>
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Facture</th>
                <th>Client</th>
                <th>Vendeur</th>
                <th>Paiement</th>
                <th>Total TTC</th>
                <th class="text-right">Action</th>
              </tr>
            </thead>
            <tbody>${recentHtml}</tbody>
          </table>
        </div>
      </div>
    </div>
  `;

  // Actions
  container.querySelector('#btn-go-pos').addEventListener('click', () => ctx.navigate('ventes'));
  container.querySelector('#btn-go-rapports').addEventListener('click', () => ctx.navigate('rapports'));
  container.querySelector('#btn-go-produits').addEventListener('click', () => ctx.navigate('produits'));
  container.querySelector('#btn-go-hist').addEventListener('click', () => ctx.navigate('historique'));
  container.querySelector('#btn-export-xlsx').addEventListener('click', async () => {
    try {
      await downloadExcel('complet');
      showToast('success', 'Export Excel téléchargé.');
    } catch (err) {
      showToast('error', err.message);
    }
  });
  container.querySelectorAll('[data-invoice-id]').forEach((btn) => {
    btn.addEventListener('click', () => openInvoiceModal(btn.dataset.invoiceId, ctx.openModal));
  });

  // Graphiques Chart.js
  if (revenueChart) revenueChart.destroy();
  if (paymentChart) paymentChart.destroy();

  const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
  const gridColor = isDark ? 'rgba(148,163,184,0.12)' : 'rgba(15,23,42,0.06)';
  const tickColor = isDark ? '#94a3b8' : '#64748b';

  const ctxCa = container.querySelector('#chart-ca-30').getContext('2d');
  const grad  = ctxCa.createLinearGradient(0, 0, 0, 260);
  grad.addColorStop(0, 'rgba(14, 165, 233, 0.35)');
  grad.addColorStop(1, 'rgba(14, 165, 233, 0.0)');

  revenueChart = new Chart(ctxCa, {
    type: 'line',
    data: {
      labels: d.ca_30_jours.map((r) => r.jour.slice(5)),
      datasets: [{
        label: 'CA (FCFA)',
        data: d.ca_30_jours.map((r) => r.ca),
        borderColor: '#0ea5e9',
        backgroundColor: grad,
        fill: true,
        tension: 0.35,
        pointRadius: 4,
        pointBackgroundColor: '#0ea5e9',
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { color: tickColor } },
        y: { grid: { color: gridColor }, ticks: { color: tickColor } },
      },
    },
  });

  const ctxPay = container.querySelector('#chart-payments').getContext('2d');
  const payLabels = d.repartition_paiements.map((p) => paymentLabel(p.mode_paiement));
  const payValues = d.repartition_paiements.map((p) => p.total);

  paymentChart = new Chart(ctxPay, {
    type: 'doughnut',
    data: {
      labels: payLabels.length ? payLabels : ['Aucune donnée'],
      datasets: [{
        data: payValues.length ? payValues : [1],
        backgroundColor: payValues.length
          ? ['#0ea5e9', '#10b981', '#f97316', '#8b5cf6', '#f59e0b']
          : ['#cbd5e1'],
        borderWidth: 0,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '66%',
      plugins: {
        legend: { position: 'bottom', labels: { color: tickColor, boxWidth: 12, padding: 14 } },
      },
    },
  });
}
