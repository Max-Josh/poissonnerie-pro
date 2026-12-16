'use strict';
// ============================================================
//  backend/tests/api.test.js – Tests automatisés complets
//  Couvre : santé, auth/JWT, RBAC, isolation magasin, ventes,
//  intégrité prix, annulation, stock, fournisseurs, rapports, Excel
// ============================================================
process.env.NODE_ENV = 'test';
process.env.DB_PATH  = ':memory:';

const { describe, it, before, after } = require('node:test');
const assert = require('node:assert/strict');
const http   = require('node:http');

const { initDB, resetDBForTests } = require('../src/config/database');
const app = require('../src/app');

let server;
let baseUrl;

async function req(path, { method = 'GET', token, body } = {}) {
  const headers = {};
  if (token) headers['Authorization'] = `Bearer ${token}`;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  const res = await fetch(`${baseUrl}${path}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const contentType = res.headers.get('content-type') || '';
  const payload = contentType.includes('application/json')
    ? await res.json()
    : await res.arrayBuffer();

  return { status: res.status, headers: res.headers, body: payload };
}

async function loginAs(codeMagasin, email, password = 'password') {
  const res = await req('/api/auth/login', {
    method: 'POST',
    body: { code_magasin: codeMagasin, email, mot_de_passe: password },
  });
  assert.equal(res.status, 200);
  assert.equal(res.body.success, true);
  return res.body.data;
}

describe('Poissonnerie Pro API — Suite de tests complète', () => {
  before(async () => {
    resetDBForTests();
    await initDB(true);
    await new Promise((resolve) => {
      server = http.createServer(app);
      server.listen(0, '127.0.0.1', () => {
        const addr = server.address();
        baseUrl = `http://127.0.0.1:${addr.port}`;
        resolve();
      });
    });
  });

  after(async () => {
    if (server) await new Promise((resolve) => server.close(resolve));
  });

  it('GET /api/health retourne OK et les compteurs seedés', async () => {
    const res = await req('/api/health');
    assert.equal(res.status, 200);
    assert.equal(res.body.success, true);
    assert.equal(res.body.data.magasins, 2);
    assert.ok(res.body.data.produits >= 10);
  });

  it('GET /api/auth/magasins est protégé (401 sans token) et /api/auth/config ne fuit pas de clients', async () => {
    const pubMags = await req('/api/auth/magasins');
    assert.equal(pubMags.status, 401);

    const cfg = await req('/api/auth/config');
    assert.equal(cfg.status, 200);
    assert.equal(typeof cfg.body.data.demo_mode, 'boolean');
  });

  it('Bloque les routes protégées sans token (401)', async () => {
    const res = await req('/api/dashboard/stats');
    assert.equal(res.status, 401);
  });

  it('Refuse un mauvais mot de passe (401)', async () => {
    const res = await req('/api/auth/login', {
      method: 'POST',
      body: { code_magasin: 'MAG001', email: 'admin@port.ci', mot_de_passe: 'mauvais' },
    });
    assert.equal(res.status, 401);
  });

  it('RBAC : vendeur ne peut pas créer un produit ni consulter utilisateurs (403)', async () => {
    const { access_token } = await loginAs('MAG001', 'vendeur@port.ci');

    const r1 = await req('/api/produits', {
      method: 'POST',
      token: access_token,
      body: { nom: 'Poisson Test', prix_vente: 1000 },
    });
    assert.equal(r1.status, 403);

    const r2 = await req('/api/utilisateurs', { token: access_token });
    assert.equal(r2.status, 403);
  });

  it('Vendeur : le prix catalogue serveur est imposé même si le client manipule prix_unit', async () => {
    const { access_token } = await loginAs('MAG001', 'vendeur@port.ci');
    const prods = await req('/api/produits?code=P001', { token: access_token });
    const thon  = prods.body.data.produits[0];
    assert.ok(thon);

    const stockAvant = thon.stock_actuel;
    const venteRes = await req('/api/ventes', {
      method: 'POST',
      token: access_token,
      body: {
        articles: [{ produit_id: thon.id, quantite: 2, prix_unit: 1 }], // tentative de prix manipulé à 1 FCFA
        mode_paiement: 'especes',
        client_nom: 'Test Intégrité',
      },
    });
    assert.equal(venteRes.status, 201);
    // Le total doit être 2 * thon.prix_vente (et NON 2 * 1)
    assert.equal(venteRes.body.data.totalTTC, thon.prix_vente * 2);

    const afterProd = await req('/api/produits?code=P001', { token: access_token });
    assert.equal(afterProd.body.data.produits[0].stock_actuel, stockAvant - 2);
  });

  it('Isolation multi-magasin : MAG002 ne voit ni les produits ni les ventes de MAG001', async () => {
    const mag1 = await loginAs('MAG001', 'admin@port.ci');
    const mag2 = await loginAs('MAG002', 'admin@marche.ci');

    const p1 = await req('/api/produits', { token: mag1.access_token });
    const p2 = await req('/api/produits', { token: mag2.access_token });

    const ids1 = new Set(p1.body.data.produits.map((p) => p.id));
    for (const prod of p2.body.data.produits) {
      assert.equal(ids1.has(prod.id), false);
    }

    // Tentative de vente d'un produit de MAG001 depuis MAG002 → rejetée
    const crossSale = await req('/api/ventes', {
      method: 'POST',
      token: mag2.access_token,
      body: { articles: [{ produit_id: p1.body.data.produits[0].id, quantite: 1 }] },
    });
    assert.equal(crossSale.status, 422);
  });

  it('Cycle complet : création vente, facture, annulation et restauration stock', async () => {
    const { access_token } = await loginAs('MAG001', 'admin@port.ci');
    const prods = await req('/api/produits?code=P002', { token: access_token });
    const carpe = prods.body.data.produits[0];
    const stockInit = carpe.stock_actuel;

    const vente = await req('/api/ventes', {
      method: 'POST',
      token: access_token,
      body: { articles: [{ produit_id: carpe.id, quantite: 3 }], mode_paiement: 'mobile_money' },
    });
    assert.equal(vente.status, 201);

    const facture = await req(`/api/ventes/${vente.body.data.venteId}/facture`, { token: access_token });
    assert.equal(facture.status, 200);
    assert.equal(facture.body.data.facture.details.length, 1);

    const cancel = await req(`/api/ventes/${vente.body.data.venteId}`, {
      method: 'DELETE',
      token: access_token,
    });
    assert.equal(cancel.status, 200);

    const prodsAfter = await req('/api/produits?code=P002', { token: access_token });
    assert.equal(prodsAfter.body.data.produits[0].stock_actuel, stockInit);
  });

  it('Approvisionnement + correction stock + mouvements', async () => {
    const { access_token } = await loginAs('MAG001', 'gerant@port.ci');
    const fourns = await req('/api/fournisseurs', { token: access_token });
    const prods  = await req('/api/produits?code=P004', { token: access_token });
    const crev   = prods.body.data.produits[0];
    const stock0 = crev.stock_actuel;

    const appro = await req('/api/approvisionnements', {
      method: 'POST',
      token: access_token,
      body: {
        fournisseur_id: fourns.body.data.fournisseurs[0].id,
        articles: [{ produit_id: crev.id, quantite: 10, prix_unitaire: 3200 }],
      },
    });
    assert.equal(appro.status, 201);

    const prods1 = await req('/api/produits?code=P004', { token: access_token });
    assert.equal(prods1.body.data.produits[0].stock_actuel, stock0 + 10);

    const corr = await req('/api/stock/correction', {
      method: 'POST',
      token: access_token,
      body: { produit_id: crev.id, nouvelle_quantite: 12, motif: 'Inventaire test' },
    });
    assert.equal(corr.status, 200);

    const mvts = await req(`/api/stock/mouvements?produit_id=${crev.id}`, { token: access_token });
    assert.equal(mvts.status, 200);
    assert.ok(mvts.body.data.mouvements.length >= 2);
  });

  it('Gérant ne peut pas créer un compte admin (garde escalade privilèges)', async () => {
    const { access_token } = await loginAs('MAG001', 'gerant@port.ci');
    const res = await req('/api/utilisateurs', {
      method: 'POST',
      token: access_token,
      body: { nom: 'Test', email: 'escalade@port.ci', mot_de_passe: 'password123', role: 'admin' },
    });
    assert.equal(res.status, 403);
  });

  it('Rapports mensuels & Export Excel (.xlsx) fonctionnels', async () => {
    const { access_token } = await loginAs('MAG001', 'admin@port.ci');
    const mois = new Date().toISOString().slice(0, 7);

    const rap = await req(`/api/rapports/mensuel?mois=${mois}`, { token: access_token });
    assert.equal(rap.status, 200);
    assert.ok(rap.body.data.resume.ca_total > 0);

    const xlsx = await req('/api/exports/excel?type=complet', { token: access_token });
    assert.equal(xlsx.status, 200);
    assert.ok(xlsx.headers.get('content-type').includes('spreadsheetml'));
    assert.ok(xlsx.body.byteLength > 1000);
  });

  it('Refresh token rotation & logout révoquent le token', async () => {
    const login = await loginAs('MAG001', 'admin@port.ci');
    const ref = await req('/api/auth/refresh', {
      method: 'POST',
      body: { refresh_token: login.refresh_token },
    });
    assert.equal(ref.status, 200);
    assert.ok(ref.body.data.access_token);

    const out = await req('/api/auth/logout', { method: 'POST', token: ref.body.data.access_token });
    assert.equal(out.status, 200);

    const refAfter = await req('/api/auth/refresh', {
      method: 'POST',
      body: { refresh_token: ref.body.data.refresh_token },
    });
    assert.equal(refAfter.status, 401);
  });

  it('Audit logs, magasins et CRUD fournisseurs fonctionnels', async () => {
    const { access_token } = await loginAs('MAG001', 'superadmin@poissonnerie.ci');

    const mags = await req('/api/magasins', { token: access_token });
    assert.equal(mags.status, 200);
    assert.equal(mags.body.data.magasins.length, 2);

    const createdFourn = await req('/api/fournisseurs', {
      method: 'POST',
      token: access_token,
      body: { nom: 'Fournisseur Test Vercel', ville: 'San-Pédro', email: 'test@fourn.ci' },
    });
    assert.equal(createdFourn.status, 201);

    const updFourn = await req(`/api/fournisseurs/${createdFourn.body.data.id}`, {
      method: 'PUT',
      token: access_token,
      body: { telephone: '+225 01 02 03 04' },
    });
    assert.equal(updFourn.status, 200);

    const delFourn = await req(`/api/fournisseurs/${createdFourn.body.data.id}`, {
      method: 'DELETE',
      token: access_token,
    });
    assert.equal(delFourn.status, 200);

    const logs = await req('/api/audit/logs?limit=20', { token: access_token });
    assert.equal(logs.status, 200);
    assert.ok(logs.body.data.logs.length >= 3);
  });

  it('Entrée Vercel api/index.js exporte une application Express valide', () => {
    const vercelApp = require('../../api/index');
    assert.equal(typeof vercelApp, 'function');
    assert.equal(typeof vercelApp.use, 'function');
  });

  it('Connexion SaaS unifiée : email + mot de passe résout automatiquement magasin et rôle', async () => {
    const v1 = await req('/api/auth/login', {
      method: 'POST',
      body: { email: 'vendeur@port.ci', mot_de_passe: 'password' },
    });
    assert.equal(v1.status, 200);
    assert.equal(v1.body.data.user.role, 'vendeur');
    assert.equal(v1.body.data.user.code_magasin, 'MAG001');

    const a2 = await req('/api/auth/login', {
      method: 'POST',
      body: { email: 'admin@marche.ci', mot_de_passe: 'password' },
    });
    assert.equal(a2.status, 200);
    assert.equal(a2.body.data.user.role, 'admin');
    assert.equal(a2.body.data.user.code_magasin, 'MAG002');
  });

  it('Super Admin peut se connecter sans magasin_id ou sur n\'importe quel magasin actif, pas un admin local', async () => {
    const superDirect = await req('/api/auth/login', {
      method: 'POST',
      body: { email: 'superadmin@poissonnerie.ci', mot_de_passe: 'password' },
    });
    assert.equal(superDirect.status, 200);
    assert.equal(superDirect.body.data.user.role, 'super_admin');

    const superMag2 = await loginAs('MAG002', 'superadmin@poissonnerie.ci');
    assert.equal(superMag2.user.code_magasin, 'MAG002');

    const adminWrongStore = await req('/api/auth/login', {
      method: 'POST',
      body: { code_magasin: 'MAG002', email: 'admin@port.ci', mot_de_passe: 'password' },
    });
    assert.equal(adminWrongStore.status, 401);
  });

  it('Onboarding client Super Admin : création magasin + admin initial + switch + isolation', async () => {
    const sup = await req('/api/auth/login', {
      method: 'POST',
      body: { email: 'superadmin@poissonnerie.ci', mot_de_passe: 'password' },
    });
    assert.equal(sup.status, 200);

    // 1. Créer un nouveau magasin client avec son admin initial
    const onboard = await req('/api/magasins', {
      method: 'POST',
      token: sup.body.data.access_token,
      body: {
        code_magasin: 'MAG003',
        nom: 'Poissonnerie Océan Bleu',
        ville: 'Bouaké',
        admin_initial: {
          nom: 'KOUASSI',
          prenom: 'Paul',
          email: 'admin@oceanbleu.ci',
          mot_de_passe: 'Client@2026',
          must_change_password: true,
        },
      },
    });
    assert.equal(onboard.status, 201);
    assert.equal(onboard.body.data.code_magasin, 'MAG003');
    assert.equal(onboard.body.data.admin_created.email, 'admin@oceanbleu.ci');

    // 2. Super Admin bascule son espace vers MAG003 et ajoute un vendeur au client
    const sw = await req('/api/auth/switch-magasin', {
      method: 'POST',
      token: sup.body.data.access_token,
      body: { magasin_id: onboard.body.data.id },
    });
    assert.equal(sw.status, 200);
    assert.equal(sw.body.data.user.code_magasin, 'MAG003');

    const vend = await req('/api/utilisateurs', {
      method: 'POST',
      token: sw.body.data.access_token,
      body: {
        magasin_id: onboard.body.data.id,
        nom: 'YAO',
        email: 'vendeur@oceanbleu.ci',
        mot_de_passe: 'Vendeur@2026',
        role: 'vendeur',
      },
    });
    assert.equal(vend.status, 201);

    // 3. Le nouvel admin client se connecte à MAG003 et est totalement isolé (0 produits)
    const clientLogin = await loginAs('MAG003', 'admin@oceanbleu.ci', 'Client@2026');
    assert.equal(clientLogin.must_change_password, true);
    const clientProds = await req('/api/produits', { token: clientLogin.access_token });
    assert.equal(clientProds.status, 200);
    assert.equal(clientProds.body.data.produits.length, 0);
  });
});
