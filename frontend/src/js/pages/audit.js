// ============================================================
//  pages/audit.js – Journal d'audit sécurité & actions
// ============================================================
import { apiFetch, escapeHtml, fmtDate, roleLabel } from '../api.js';

export async function renderAudit(container) {
  const res  = await apiFetch('/api/audit/logs?limit=150');
  const logs = res.data.logs || [];

  container.innerHTML = `
    <div class="page-transition">
      <div class="section-header">
        <div>
          <h2 class="section-title">Journal d'audit système</h2>
          <p class="section-subtitle">Traçabilité des connexions, créations, modifications et tentatives bloquées</p>
        </div>
      </div>

      <div class="card">
        <div class="table-wrapper" style="border:none;border-radius:0;">
          <table class="table">
            <thead>
              <tr>
                <th>Horodatage</th>
                <th>Utilisateur</th>
                <th>Action</th>
                <th>Entité</th>
                <th>Cible</th>
                <th>Statut</th>
              </tr>
            </thead>
            <tbody>
              ${logs.length === 0
                ? '<tr><td colspan="6" class="text-center text-muted" style="padding:36px;">Aucun log enregistré.</td></tr>'
                : logs.map((l) => {
                  const stCls = l.statut === 'succes' ? 'badge-emerald'
                    : l.statut === 'bloque' ? 'badge-rose' : 'badge-amber';
                  return `
                    <tr>
                      <td class="text-sm">${fmtDate(l.created_at)}</td>
                      <td>
                        <div class="font-semibold">${escapeHtml(l.utilisateur_nom || 'Système')}</div>
                        <div class="text-xs text-muted">${escapeHtml(roleLabel(l.role || '-'))}</div>
                      </td>
                      <td><span class="badge badge-ocean text-mono">${escapeHtml(l.action)}</span></td>
                      <td class="text-sm">${escapeHtml(l.entite)}</td>
                      <td class="text-sm text-muted">${escapeHtml(l.entite_nom || '-')}</td>
                      <td><span class="badge ${stCls}">${escapeHtml(l.statut)}</span></td>
                    </tr>
                  `;
                }).join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}
