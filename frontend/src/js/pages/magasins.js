// ============================================================
//  pages/magasins.js – Onboarding clients, magasins & bascule super_admin
// ============================================================
import { apiFetch, escapeHtml, fmtFCFA, setSession } from '../api.js';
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
          <h2 class="section-title">Magasins &amp; Clients</h2>
          <p class="section-subtitle">Créez un nouveau magasin client avec son compte administrateur et gérez vos points de vente</p>
        </div>
        ${isSuper ? `<button type="button" id="btn-add-mag" class="btn btn-primary btn-sm">${icons.plus()}<span>Nouveau client / magasin</span></button>` : ''}
      </div>

      <div class="grid grid-2 gap-4">
        ${magasins.map((m) => {
          const isCurrent = m.id === ctx.user.magasin_id;
          return `
            <div class="card" style="${isCurrent ? 'border-color: var(--ocean-500); box-shadow: 0 0 0 2px rgba(14,165,233,0.15);' : ''}">
              <div class="card-header">
                <div>
                  <div class="flex items-center gap-2">
                    <span class="badge badge-ocean text-mono">${escapeHtml(m.code_magasin)}</span>
                    ${isCurrent ? '<span class="badge badge-violet">Espace actif</span>' : ''}
                  </div>
                  <h3 class="card-header-title mt-1">${escapeHtml(m.nom)}</h3>
                </div>
                <span class="badge ${m.actif ? 'badge-emerald' : 'badge-rose'}">${m.actif ? 'Actif' : 'Inactif'}</span>
              </div>
              <div class="card-body">
                <p class="text-sm text-muted mb-2">${escapeHtml(m.adresse || 'Adresse non renseignée')}${m.ville ? ` · ${escapeHtml(m.ville)}` : ''}</p>
                ${m.telephone || m.email ? `<p class="text-xs text-muted mb-4">${escapeHtml(m.telephone || '')}${m.telephone && m.email ? ' · ' : ''}${escapeHtml(m.email || '')}</p>` : '<div class="mb-4"></div>'}
                <div class="grid grid-3 gap-2 mb-4">
                  <div><div class="text-xs text-muted">Produits</div><strong class="text-mono">${m.nb_produits}</strong></div>
                  <div><div class="text-xs text-muted">Utilisateurs</div><strong class="text-mono">${m.nb_utilisateurs}</strong></div>
                  <div><div class="text-xs text-muted">CA cumulé</div><strong class="text-mono text-ocean">${fmtFCFA(m.ca_total)}</strong></div>
                </div>
                <div class="flex gap-2 flex-wrap">
                  <button type="button" class="btn btn-secondary btn-sm" data-edit-mag="${m.id}">${icons.edit()}<span>Modifier</span></button>
                  ${isSuper ? `<button type="button" class="btn btn-secondary btn-sm" data-add-user-mag="${m.id}">${icons.users()}<span>+ Utilisateur</span></button>` : ''}
                  ${isSuper && !isCurrent && m.actif ? `<button type="button" class="btn btn-primary btn-sm" data-switch-mag="${m.id}">Ouvrir cet espace</button>` : ''}
                </div>
              </div>
            </div>
          `;
        }).join('')}
      </div>
    </div>
  `;

  function showClientCredentialsModal(created, rawPassword) {
    const loginUrl = window.location.origin;
    const summaryText =
`Accès Poissonnerie Pro — ${created.nom}
URL : ${loginUrl}
Code magasin : ${created.code_magasin}
Email : ${created.admin_created.email}
Mot de passe provisoire : ${rawPassword}`;

    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">Client &amp; Magasin créés avec succès</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <div class="modal-body">
        <div class="alert alert-success mb-4">
          Le magasin <strong>${escapeHtml(created.nom)} (${escapeHtml(created.code_magasin)})</strong> et son compte administrateur sont prêts. Transmettez ces accès à votre client :
        </div>
        <div class="card" style="background:var(--surface-2);">
          <div class="card-body" style="font-size:0.9rem;line-height:1.8;">
            <div><strong>URL :</strong> <span class="text-mono">${escapeHtml(loginUrl)}</span></div>
            <div><strong>Magasin :</strong> <span class="badge badge-ocean text-mono">${escapeHtml(created.code_magasin)}</span> — ${escapeHtml(created.nom)}</div>
            <div><strong>Email :</strong> <span class="text-mono">${escapeHtml(created.admin_created.email)}</span></div>
            <div><strong>Mot de passe :</strong> <span class="text-mono">${escapeHtml(rawPassword)}</span></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" id="btn-copy-creds" class="btn btn-secondary">Copier les accès</button>
        <button type="button" class="btn btn-primary" data-close-modal>Terminer</button>
      </div>
    `);

    modal.querySelector('#btn-copy-creds').addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(summaryText);
        showToast('success', 'Accès client copiés dans le presse-papiers.');
      } catch {
        showToast('info', 'Sélectionnez et copiez manuellement les accès.');
      }
    });
  }

  function openEditModal(m) {
    const modal = ctx.openModal(`
      <div class="modal-header">
        <h3 class="modal-title">Modifier — ${escapeHtml(m.code_magasin)}</h3>
        <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
      </div>
      <form id="mag-edit-form">
        <div class="modal-body">
          <div class="form-group">
            <label class="form-label">Nom du magasin *</label>
            <input name="nom" class="form-input" value="${escapeHtml(m.nom)}" required>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Ville</label>
              <input name="ville" class="form-input" value="${escapeHtml(m.ville || '')}">
            </div>
            <div class="form-group">
              <label class="form-label">Téléphone</label>
              <input name="telephone" class="form-input" value="${escapeHtml(m.telephone || '')}">
            </div>
          </div>
          <div class="grid grid-2 gap-3">
            <div class="form-group">
              <label class="form-label">Email magasin</label>
              <input name="email" type="email" class="form-input" value="${escapeHtml(m.email || '')}">
            </div>
            ${isSuper ? `
              <div class="form-group">
                <label class="form-label">Statut</label>
                <select name="actif" class="form-select">
                  <option value="1" ${m.actif ? 'selected' : ''}>Actif</option>
                  <option value="0" ${!m.actif ? 'selected' : ''}>Inactif (suspendu)</option>
                </select>
              </div>
            ` : ''}
          </div>
          <div class="form-group" style="margin-bottom:0">
            <label class="form-label">Adresse</label>
            <input name="adresse" class="form-input" value="${escapeHtml(m.adresse || '')}">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
          <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
      </form>
    `);

    modal.querySelector('#mag-edit-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const payload = Object.fromEntries(new FormData(e.target).entries());
      if (payload.actif !== undefined) payload.actif = Number(payload.actif);
      try {
        const r = await apiFetch(`/api/magasins/${m.id}`, {
          method: 'PUT',
          body: JSON.stringify(payload),
        });
        ctx.closeModal();
        showToast('success', r.message);
        await renderMagasins(container, ctx);
      } catch (err) {
        showToast('error', err.message);
      }
    });
  }

  container.querySelectorAll('[data-edit-mag]').forEach((b) => {
    b.addEventListener('click', () => {
      const m = magasins.find((x) => x.id === parseInt(b.dataset.editMag, 10));
      if (m) openEditModal(m);
    });
  });

  container.querySelectorAll('[data-add-user-mag]').forEach((b) => {
    b.addEventListener('click', () => {
      ctx.navigate('utilisateurs', { magasin_id: parseInt(b.dataset.addUserMag, 10), openCreate: true });
    });
  });

  container.querySelectorAll('[data-switch-mag]').forEach((b) => {
    b.addEventListener('click', async () => {
      try {
        const r = await apiFetch('/api/auth/switch-magasin', {
          method: 'POST',
          body: JSON.stringify({ magasin_id: parseInt(b.dataset.switchMag, 10) }),
        });
        setSession(r.data);
        ctx.onUserUpdated?.(r.data.user);
        showToast('success', r.message);
        await ctx.refreshBadges();
        await renderMagasins(container, { ...ctx, user: r.data.user });
      } catch (err) {
        showToast('error', err.message);
      }
    });
  });

  if (isSuper) {
    container.querySelector('#btn-add-mag')?.addEventListener('click', () => {
      const nextNum  = String(magasins.length + 1).padStart(3, '0');
      const defCode  = `MAG${nextNum}`;
      const modal = ctx.openModal(`
        <div class="modal-header">
          <h3 class="modal-title">Nouveau client &amp; magasin</h3>
          <button type="button" class="modal-close" data-close-modal>${icons.x()}</button>
        </div>
        <form id="mag-form">
          <div class="modal-body">
            <div class="grid grid-2 gap-3">
              <div class="form-group">
                <label class="form-label">Code magasin <span class="required">*</span></label>
                <input name="code_magasin" class="form-input" value="${defCode}" required>
              </div>
              <div class="form-group">
                <label class="form-label">Nom du magasin <span class="required">*</span></label>
                <input name="nom" class="form-input" placeholder="Ex: Poissonnerie Océan Bleu" required>
              </div>
            </div>
            <div class="grid grid-2 gap-3">
              <div class="form-group">
                <label class="form-label">Ville</label>
                <input name="ville" class="form-input" placeholder="Ex: Abidjan">
              </div>
              <div class="form-group">
                <label class="form-label">Téléphone</label>
                <input name="telephone" class="form-input" placeholder="+225...">
              </div>
            </div>
            <div class="grid grid-2 gap-3">
              <div class="form-group">
                <label class="form-label">Email magasin</label>
                <input name="email" type="email" class="form-input" placeholder="contact@client.ci">
              </div>
              <div class="form-group">
                <label class="form-label">Adresse</label>
                <input name="adresse" class="form-input" placeholder="Quartier, rue...">
              </div>
            </div>

            <div class="divider"></div>
            <label class="flex items-center gap-2 font-semibold text-sm mb-3" style="cursor:pointer;">
              <input type="checkbox" id="chk-create-admin" checked>
              Créer aussi le compte Administrateur du client
            </label>

            <div id="admin-init-fields">
              <div class="grid grid-2 gap-3">
                <div class="form-group">
                  <label class="form-label">Nom de l'admin <span class="required">*</span></label>
                  <input name="admin_nom" class="form-input" placeholder="Ex: KOUASSI">
                </div>
                <div class="form-group">
                  <label class="form-label">Prénom</label>
                  <input name="admin_prenom" class="form-input" placeholder="Ex: Paul">
                </div>
              </div>
              <div class="grid grid-2 gap-3">
                <div class="form-group">
                  <label class="form-label">Email de connexion <span class="required">*</span></label>
                  <input name="admin_email" type="email" class="form-input" placeholder="admin@client.ci">
                </div>
                <div class="form-group">
                  <label class="form-label">Mot de passe provisoire <span class="required">*</span></label>
                  <input name="admin_password" type="text" class="form-input" value="Poisson@2026" minlength="6">
                </div>
              </div>
              <label class="flex items-center gap-2 text-sm text-muted" style="cursor:pointer;">
                <input type="checkbox" name="must_change_password" checked>
                Obliger le client à changer son mot de passe à la 1ère connexion
              </label>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-close-modal>Annuler</button>
            <button type="submit" class="btn btn-primary">Créer le magasin</button>
          </div>
        </form>
      `, 'modal-lg');

      const chkAdmin   = modal.querySelector('#chk-create-admin');
      const adminBlock = modal.querySelector('#admin-init-fields');
      chkAdmin.addEventListener('change', () => {
        adminBlock.classList.toggle('hidden', !chkAdmin.checked);
      });

      modal.querySelector('#mag-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.target);
        const payload = {
          code_magasin: fd.get('code_magasin'),
          nom:          fd.get('nom'),
          ville:        fd.get('ville'),
          telephone:    fd.get('telephone'),
          email:        fd.get('email'),
          adresse:      fd.get('adresse'),
        };

        let rawPwd = '';
        if (chkAdmin.checked) {
          rawPwd = String(fd.get('admin_password') || '');
          payload.admin_initial = {
            nom:                  fd.get('admin_nom'),
            prenom:               fd.get('admin_prenom'),
            email:                fd.get('admin_email'),
            mot_de_passe:         rawPwd,
            must_change_password: Boolean(fd.get('must_change_password')),
          };
        }

        try {
          const r = await apiFetch('/api/magasins', {
            method: 'POST',
            body: JSON.stringify(payload),
          });
          ctx.closeModal();
          showToast('success', r.message);
          await renderMagasins(container, ctx);
          if (r.data.admin_created) {
            showClientCredentialsModal(r.data, rawPwd);
          }
        } catch (err) {
          showToast('error', err.message);
        }
      });
    });
  }
}
