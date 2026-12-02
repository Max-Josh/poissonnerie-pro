// ============================================================
//  pages/ventes.js – Caisse POS rapide & génération facture
// ============================================================
import { apiFetch, escapeHtml, fmtFCFA, paymentLabel } from '../api.js';
import { icons } from '../icons.js';
import { openInvoiceModal } from '../invoiceModal.js';
import { showToast } from '../toast.js';

export async function renderVentes(container, ctx) {
  const [prodRes, catRes] = await Promise.all([
    apiFetch('/api/produits'),
    apiFetch('/api/produits/categories'),
  ]);

  const produits   = prodRes.data.produits || [];
  const categories = catRes.data.categories || [];
  const cart       = [];
  let selectedCat  = '';
  let searchQuery  = '';
  let modePaiement = 'especes';

  container.innerHTML = `
    <div class="page-transition pos-layout">
      <!-- Catalogue produits -->
      <div>
        <div class="card mb-4">
          <div class="toolbar" style="border-bottom:none;">
            <div class="search-input-wrapper" style="max-width:none;flex:1;">
              <span class="search-icon">${icons.search()}</span>
              <input id="pos-search" type="search" placeholder="Rechercher un poisson ou scanner un code (ex: P001) + Entrée...">
            </div>
          </div>
          <div class="px-6 pb-4" style="padding-bottom:14px;">
            <div id="pos-cat-pills" class="pill-row" style="margin-bottom:0;"></div>
          </div>
        </div>

        <div id="pos-grid" class="pos-products-grid"></div>
      </div>

      <!-- Panier / Ticket de caisse -->
      <div class="card pos-cart-panel">
        <div class="card-header">
          <h3 class="card-header-title">Panier en cours</h3>
          <button type="button" id="btn-clear-cart" class="btn btn-ghost btn-sm text-rose">Vider</button>
        </div>
        <div class="card-body">
          <div id="pos-cart-items"></div>

          <div class="divider"></div>

          <div class="grid grid-2 gap-2 mb-4">
            <div>
              <label class="form-label">Client (optionnel)</label>
              <input id="pos-client-nom" type="text" class="form-input" placeholder="Ex: Mme Koffi">
            </div>
            <div>
              <label class="form-label">Téléphone</label>
              <input id="pos-client-tel" type="text" class="form-input" placeholder="+225...">
            </div>
          </div>

          <div class="grid grid-2 gap-2 mb-4">
            <div>
              <label class="form-label">Remise (FCFA)</label>
              <input id="pos-remise" type="number" min="0" step="100" value="0" class="form-input">
            </div>
            <div>
              <label class="form-label">Notes</label>
              <input id="pos-notes" type="text" class="form-input" placeholder="Préparation / livraison...">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Mode de paiement</label>
            <div id="pos-payments" class="payment-pills">
              ${['especes', 'mobile_money', 'carte', 'virement'].map((m) => `
                <button type="button" class="payment-pill ${m === modePaiement ? 'active' : ''}" data-pay="${m}">
                  ${escapeHtml(paymentLabel(m))}
                </button>
              `).join('')}
            </div>
          </div>

          <div class="cart-total">
            <span>Total à payer</span>
            <span id="pos-total" class="cart-total-amount">0 FCFA</span>
          </div>

          <button type="button" id="btn-validate-sale" class="btn btn-primary btn-lg w-full mt-4" disabled>
            <span>Valider la vente</span>
          </button>
        </div>
      </div>
    </div>
  `;

  function renderPills() {
    const wrap = container.querySelector('#pos-cat-pills');
    wrap.innerHTML = [
      `<button type="button" class="filter-pill ${selectedCat === '' ? 'active' : ''}" data-cat="">Tous (${produits.length})</button>`,
      ...categories.map((c) => `
        <button type="button" class="filter-pill ${selectedCat === String(c.id) ? 'active' : ''}" data-cat="${c.id}">
          <span class="status-dot" style="background:${escapeHtml(c.couleur)}"></span>
          ${escapeHtml(c.nom)}
        </button>
      `),
    ].join('');

    wrap.querySelectorAll('.filter-pill').forEach((btn) => {
      btn.addEventListener('click', () => {
        selectedCat = btn.dataset.cat;
        renderPills();
        renderGrid();
      });
    });
  }

  function addToCart(prod) {
    if (prod.stock_actuel <= 0) {
      showToast('warning', `${prod.nom} est en rupture de stock.`);
      return;
    }
    const existing = cart.find((item) => item.produit_id === prod.id);
    if (existing) {
      if (existing.quantite + 1 > prod.stock_actuel) {
        showToast('warning', `Stock max atteint pour ${prod.nom} (${prod.stock_actuel} ${prod.unite}).`);
        return;
      }
      existing.quantite = Math.round((existing.quantite + 1) * 1000) / 1000;
    } else {
      cart.push({
        produit_id: prod.id,
        nom:        prod.nom,
        unite:      prod.unite,
        prix_unit:  prod.prix_vente,
        max_stock:  prod.stock_actuel,
        quantite:   Math.min(1, prod.stock_actuel),
      });
    }
    renderCart();
  }

  function renderGrid() {
    const q = searchQuery.toLowerCase();
    const filtered = produits.filter((p) => {
      const okCat = !selectedCat || String(p.categorie_id) === selectedCat;
      const okQ   = !q || p.nom.toLowerCase().includes(q) || (p.code_produit || '').toLowerCase().includes(q);
      return okCat && okQ;
    });

    const grid = container.querySelector('#pos-grid');
    if (filtered.length === 0) {
      grid.innerHTML = `<div class="card" style="grid-column:1/-1;"><div class="empty-state"><div class="empty-state-title">Aucun produit trouvé</div></div></div>`;
      return;
    }

    grid.innerHTML = filtered.map((p) => {
      const out = p.stock_actuel <= 0;
      const low = !out && p.stock_actuel <= p.stock_minimum;
      const badgeCls = out ? 'badge-rose' : (low ? 'badge-amber' : 'badge-emerald');
      const badgeTxt = out ? 'Rupture' : (low ? 'Stock faible' : 'En stock');

      return `
        <button type="button" class="pos-product-card ${out ? 'disabled' : ''}" data-pid="${p.id}">
          <div class="pos-product-top">
            <span class="pos-product-code">${escapeHtml(p.code_produit || `#${p.id}`)}</span>
            <span class="badge ${badgeCls}">${badgeTxt}</span>
          </div>
          <div class="pos-product-name">${escapeHtml(p.nom)}</div>
          <div class="pos-product-price">${fmtFCFA(p.prix_vente)} <span class="text-xs text-muted">/ ${escapeHtml(p.unite)}</span></div>
          <div class="pos-product-stock">
            <span>${escapeHtml(p.categorie_nom || 'Poisson')}</span>
            <strong class="text-mono">${p.stock_actuel} ${escapeHtml(p.unite)}</strong>
          </div>
        </button>
      `;
    }).join('');

    grid.querySelectorAll('.pos-product-card').forEach((card) => {
      card.addEventListener('click', () => {
        const prod = produits.find((p) => p.id === parseInt(card.dataset.pid, 10));
        if (prod) addToCart(prod);
      });
    });
  }

  function renderCart() {
    const wrap       = container.querySelector('#pos-cart-items');
    const remiseInp  = container.querySelector('#pos-remise');
    const btnValidate = container.querySelector('#btn-validate-sale');

    if (cart.length === 0) {
      wrap.innerHTML = `<div class="empty-state" style="padding:28px 12px;"><div class="empty-state-title">Panier vide</div><p class="empty-state-text" style="margin-bottom:0;">Cliquez sur un produit à gauche pour l'ajouter.</p></div>`;
      container.querySelector('#pos-total').textContent = fmtFCFA(0);
      btnValidate.disabled = true;
      return;
    }

    wrap.innerHTML = cart.map((item, idx) => `
      <div class="cart-item">
        <div class="cart-item-name">
          <div>${escapeHtml(item.nom)}</div>
          <div class="text-xs text-muted">${fmtFCFA(item.prix_unit)} / ${escapeHtml(item.unite)}</div>
        </div>
        <div class="qty-stepper">
          <button type="button" data-dec="${idx}">-</button>
          <input type="number" step="0.5" min="0.1" max="${item.max_stock}" value="${item.quantite}" data-qty="${idx}">
          <button type="button" data-inc="${idx}">+</button>
        </div>
        <div class="cart-item-price">${fmtFCFA(item.quantite * item.prix_unit)}</div>
        <button type="button" class="cart-remove" data-del="${idx}" title="Retirer">${icons.trash()}</button>
      </div>
    `).join('');

    const subtotal = cart.reduce((s, it) => s + it.quantite * it.prix_unit, 0);
    const remise   = Math.min(Math.max(parseFloat(remiseInp.value) || 0, 0), subtotal);
    const total    = Math.max(0, subtotal - remise);
    container.querySelector('#pos-total').textContent = fmtFCFA(total);
    btnValidate.disabled = false;

    wrap.querySelectorAll('[data-dec]').forEach((b) => b.addEventListener('click', () => {
      const i = parseInt(b.dataset.dec, 10);
      if (cart[i].quantite > 1) cart[i].quantite = Math.round((cart[i].quantite - 1) * 1000) / 1000;
      else cart.splice(i, 1);
      renderCart();
    }));

    wrap.querySelectorAll('[data-inc]').forEach((b) => b.addEventListener('click', () => {
      const i = parseInt(b.dataset.inc, 10);
      if (cart[i].quantite + 1 <= cart[i].max_stock) {
        cart[i].quantite = Math.round((cart[i].quantite + 1) * 1000) / 1000;
        renderCart();
      } else {
        showToast('warning', 'Quantité maximale en stock atteinte.');
      }
    }));

    wrap.querySelectorAll('[data-qty]').forEach((inp) => inp.addEventListener('change', () => {
      const i = parseInt(inp.dataset.qty, 10);
      const val = parseFloat(inp.value) || 0.5;
      cart[i].quantite = Math.min(Math.max(val, 0.1), cart[i].max_stock);
      renderCart();
    }));

    wrap.querySelectorAll('[data-del]').forEach((b) => b.addEventListener('click', () => {
      cart.splice(parseInt(b.dataset.del, 10), 1);
      renderCart();
    }));
  }

  // Événements
  const searchEl = container.querySelector('#pos-search');
  searchEl.addEventListener('input', () => {
    searchQuery = searchEl.value.trim();
    renderGrid();
  });
  searchEl.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && searchQuery) {
      e.preventDefault();
      const exact = produits.find((p) => (p.code_produit || '').toLowerCase() === searchQuery.toLowerCase());
      if (exact) {
        addToCart(exact);
        searchEl.value = '';
        searchQuery = '';
        renderGrid();
      }
    }
  });

  container.querySelector('#pos-remise').addEventListener('input', renderCart);
  container.querySelector('#btn-clear-cart').addEventListener('click', () => {
    cart.length = 0;
    renderCart();
  });

  container.querySelectorAll('[data-pay]').forEach((btn) => {
    btn.addEventListener('click', () => {
      modePaiement = btn.dataset.pay;
      container.querySelectorAll('[data-pay]').forEach((b) => b.classList.toggle('active', b === btn));
    });
  });

  container.querySelector('#btn-validate-sale').addEventListener('click', async () => {
    const btn = container.querySelector('#btn-validate-sale');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span><span>Validation...</span>';

    try {
      const res = await apiFetch('/api/ventes', {
        method: 'POST',
        body: JSON.stringify({
          articles: cart.map((c) => ({ produit_id: c.produit_id, quantite: c.quantite })),
          client_nom:       container.querySelector('#pos-client-nom').value.trim(),
          client_telephone: container.querySelector('#pos-client-tel').value.trim(),
          remise:           parseFloat(container.querySelector('#pos-remise').value) || 0,
          notes:            container.querySelector('#pos-notes').value.trim(),
          mode_paiement:    modePaiement,
        }),
      });

      showToast('success', res.message);
      await ctx.refreshBadges();
      // Recharger la page POS avec stocks à jour et afficher la facture
      const venteId = res.data.venteId;
      await renderVentes(container, ctx);
      openInvoiceModal(venteId, ctx.openModal);
    } catch (err) {
      showToast('error', err.message);
      btn.disabled = false;
      btn.innerHTML = '<span>Valider la vente</span>';
    }
  });

  renderPills();
  renderGrid();
  renderCart();
}
