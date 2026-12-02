// ============================================================
//  invoiceModal.js – Prévisualisation & impression facture HTML
// ============================================================
import { apiFetch, escapeHtml, fmtDate, fmtFCFA, paymentLabel } from './api.js';
import { icons } from './icons.js';
import { showToast } from './toast.js';

export async function openInvoiceModal(venteId, openModal) {
  try {
    const res = await apiFetch(`/api/ventes/${venteId}/facture`);
    const f   = res.data.facture;

    const rowsHtml = (f.details || []).map((d) => `
      <tr>
        <td><strong>${escapeHtml(d.produit_nom)}</strong>${d.code_produit ? ` <span class="text-muted text-xs">(${escapeHtml(d.code_produit)})</span>` : ''}</td>
        <td class="text-right text-mono">${d.quantite} ${escapeHtml(d.unite)}</td>
        <td class="text-right text-mono">${fmtFCFA(d.prix_unit)}</td>
        <td class="text-right text-mono">${d.remise_pct || 0}%</td>
        <td class="text-right text-mono"><strong>${fmtFCFA(d.sous_total)}</strong></td>
      </tr>
    `).join('');

    const modal = openModal(`
      <div class="modal-header no-print">
        <h3 class="modal-title">Facture ${escapeHtml(f.numero_facture)}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <div class="modal-body" id="invoice-print-area">
        <div class="invoice-box">
          <div class="invoice-header">
            <div>
              <h2 style="font-size:1.25rem;font-weight:800;color:var(--ocean-600);">🐟 ${escapeHtml(f.magasin_nom)}</h2>
              <div class="text-sm text-muted">${escapeHtml(f.magasin_adresse || '')} ${escapeHtml(f.magasin_ville || '')}</div>
              <div class="text-sm text-muted">${escapeHtml(f.magasin_tel || '')} · ${escapeHtml(f.magasin_email || '')}</div>
            </div>
            <div class="invoice-meta">
              <div class="text-mono font-bold" style="font-size:1rem;">${escapeHtml(f.numero_facture)}</div>
              <div class="text-muted">Date : ${fmtDate(f.date_vente)}</div>
              <div class="text-muted">Vendeur : ${escapeHtml(f.vendeur_nom)}</div>
              <div style="margin-top:4px;">
                <span class="badge ${f.statut === 'annule' ? 'badge-rose' : 'badge-emerald'}">
                  ${f.statut === 'annule' ? 'ANNULÉE' : 'PAYÉE · ' + escapeHtml(paymentLabel(f.mode_paiement))}
                </span>
              </div>
            </div>
          </div>

          <div style="margin-bottom:16px;padding:10px 14px;background:var(--surface-2);border-radius:8px;font-size:0.875rem;">
            <strong>Client :</strong> ${escapeHtml(f.client_nom || 'Client comptoir')}
            ${f.client_telephone ? ` — <span class="text-mono">${escapeHtml(f.client_telephone)}</span>` : ''}
          </div>

          <div class="table-wrapper">
            <table class="table">
              <thead>
                <tr>
                  <th>Désignation</th>
                  <th class="text-right">Qté</th>
                  <th class="text-right">P.U.</th>
                  <th class="text-right">Rem.</th>
                  <th class="text-right">Sous-total</th>
                </tr>
              </thead>
              <tbody>${rowsHtml}</tbody>
            </table>
          </div>

          <div style="margin-top:16px;display:flex;flex-direction:column;align-items:flex-end;gap:6px;font-size:0.9rem;">
            <div>Total HT : <strong class="text-mono">${fmtFCFA(f.total_ht)}</strong></div>
            ${f.remise > 0 ? `<div class="text-coral">Remise : <strong class="text-mono">-${fmtFCFA(f.remise)}</strong></div>` : ''}
            ${f.tva > 0 ? `<div>TVA (${f.tva}%) : <strong class="text-mono">${fmtFCFA(f.total_ttc - (f.total_ht - f.remise))}</strong></div>` : ''}
            <div style="font-size:1.2rem;padding-top:6px;border-top:2px solid var(--border);color:var(--ocean-500);">
              Total TTC : <strong class="text-mono">${fmtFCFA(f.total_ttc)}</strong>
            </div>
          </div>
          ${f.notes ? `<div class="text-xs text-muted" style="margin-top:14px;">Note : ${escapeHtml(f.notes)}</div>` : ''}
        </div>
      </div>
      <div class="modal-footer no-print">
        <button type="button" class="btn btn-secondary" data-close-modal>Fermer</button>
        <button type="button" class="btn btn-primary" id="btn-print-invoice">${icons.printer()}<span>Imprimer</span></button>
      </div>
    `, 'modal-lg');

    modal.querySelector('#btn-print-invoice').addEventListener('click', () => window.print());
  } catch (err) {
    showToast('error', err.message);
  }
}
