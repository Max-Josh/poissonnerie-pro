'use strict';
// ============================================================
//  src/seeds/demo.js – Données de démonstration réalistes
// ============================================================
const bcrypt = require('bcryptjs');

function isoDaysAgo(days, hour = 10) {
  const d = new Date(Date.now() - days * 86400000);
  d.setUTCHours(hour, (days * 17) % 55, 0, 0);
  return d.toISOString().replace('T', ' ').slice(0, 19);
}

function seedDemoData(db) {
  const passwordHash = bcrypt.hashSync('password', 10);

  db.transaction(() => {
    // 1. Magasins
    const m1 = db.prepare(`
      INSERT INTO magasins (code_magasin, nom, adresse, ville, telephone, email)
      VALUES (?, ?, ?, ?, ?, ?)
    `).run('MAG001', 'Poissonnerie du Port', 'Rue du Port, Zone Franche', 'San-Pédro', '+225 07 00 00 01', 'port@poissonnerie.ci').lastInsertRowid;

    const m2 = db.prepare(`
      INSERT INTO magasins (code_magasin, nom, adresse, ville, telephone, email)
      VALUES (?, ?, ?, ?, ?, ?)
    `).run('MAG002', 'Poissonnerie du Marché', 'Marché Central, Stand B4', 'Abidjan', '+225 07 00 00 02', 'marche@poissonnerie.ci').lastInsertRowid;

    // 2. Utilisateurs (mot de passe démo : password)
    const uSuper = db.prepare(`
      INSERT INTO utilisateurs (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'KOUAMÉ', 'Jean-Marc', 'superadmin@poissonnerie.ci', '+225 07 01 02 03', 'Directeur Général', passwordHash, 'super_admin').lastInsertRowid;

    const uAdmin1 = db.prepare(`
      INSERT INTO utilisateurs (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'KONÉ', 'Amadou', 'admin@port.ci', '+225 07 10 20 30', 'Administrateur Magasin', passwordHash, 'admin').lastInsertRowid;

    const uGerant1 = db.prepare(`
      INSERT INTO utilisateurs (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'TOURE', 'Mariam', 'gerant@port.ci', '+225 05 22 33 44', 'Gérante Stock & Caisse', passwordHash, 'gerant').lastInsertRowid;

    const uVendeur1 = db.prepare(`
      INSERT INTO utilisateurs (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'BAMBA', 'Fatouma', 'vendeur@port.ci', '+225 01 44 55 66', 'Caissière / Vendeuse', passwordHash, 'vendeur').lastInsertRowid;

    const uAdmin2 = db.prepare(`
      INSERT INTO utilisateurs (magasin_id, nom, prenom, email, telephone, poste, mot_de_passe, role)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    `).run(m2, 'DIALLO', 'Sekou', 'admin@marche.ci', '+225 07 77 88 99', 'Administrateur Marché', passwordHash, 'admin').lastInsertRowid;

    // 3. Catégories
    const cFrais  = db.prepare('INSERT INTO categories_produits (nom, couleur) VALUES (?, ?)').run('Poissons frais',  '#0ea5e9').lastInsertRowid;
    const cFume   = db.prepare('INSERT INTO categories_produits (nom, couleur) VALUES (?, ?)').run('Poissons fumés',  '#f97316').lastInsertRowid;
    const cMer    = db.prepare('INSERT INTO categories_produits (nom, couleur) VALUES (?, ?)').run('Fruits de mer',   '#8b5cf6').lastInsertRowid;
    const cSeche  = db.prepare('INSERT INTO categories_produits (nom, couleur) VALUES (?, ?)').run('Poissons séchés', '#84cc16').lastInsertRowid;
    const cCrusta = db.prepare('INSERT INTO categories_produits (nom, couleur) VALUES (?, ?)').run('Crustacés',       '#ec4899').lastInsertRowid;

    // 4. Produits MAG001 (10 produits variés dont 2 en alerte de stock)
    const produitsData = [
      [m1, cFrais,  'P001', 'Thon Albacore Frais',  1600, 2500, 84.5,  15, 'kg',    'Thon frais du jour débarqué au port'],
      [m1, cFrais,  'P002', 'Carpe Rouge Fraîche',  1100, 1800, 52.0,  10, 'kg',    'Carpe fraîche calibre moyen'],
      [m1, cFume,   'P003', 'Maquereau Fumé',        900, 1500, 28.0,   8, 'kg',    'Fumage traditionnel au bois'],
      [m1, cMer,    'P004', 'Crevettes Royales',    3400, 5500,  4.5,   6, 'kg',    'Crevettes fraîches gros calibre (alerte)'],
      [m1, cFrais,  'P005', 'Sardines Atlantique',   450,  900, 62.0,  12, 'kg',    'Lot sardines fraîches'],
      [m1, cSeche,  'P006', 'Capitaine Séché',      1400, 2400, 19.0,   5, 'kg',    'Filets séchés qualité export'],
      [m1, cCrusta, 'P007', 'Crabes de Lagune',     1800, 3200,  3.0,   5, 'kg',    'Crabes vivants (alerte)'],
      [m1, cFrais,  'P008', 'Dorade Grise',         1700, 2800, 36.0,   8, 'kg',    'Dorade sauvage entière'],
      [m1, cFume,   'P009', 'Silure Fumé',          1250, 2100, 24.0,   6, 'kg',    'Silure fumé entier'],
      [m1, cCrusta, 'P010', 'Langouste Vivante',    6500, 11000, 6.0,   2, 'piece', 'Pièce calibrée 500g+'],
      // Produits MAG002
      [m2, cFrais,  'M001', 'Tilapia Frais',         950, 1650, 70.0,  10, 'kg',    'Tilapia frais d\'élevage'],
      [m2, cCrusta, 'M002', 'Homard Atlantique',    5500, 9500,  4.0,   2, 'piece', 'Homard frais'],
      [m2, cFume,   'M003', 'Hareng Fumé',           700, 1300, 35.0,   8, 'kg',    'Hareng fumé doré'],
    ];

    const prodIdsM1 = [];
    const insertProd = db.prepare(`
      INSERT INTO produits (magasin_id, categorie_id, code_produit, nom, prix_achat, prix_vente, stock_actuel, stock_minimum, unite, description)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    `);

    for (const row of produitsData) {
      const id = insertProd.run(...row).lastInsertRowid;
      if (row[0] === m1) {
        prodIdsM1.push({ id, nom: row[3], prix_achat: row[4], prix_vente: row[5], stock: row[6] });
      }
    }

    // 5. Fournisseurs
    const f1 = db.prepare(`
      INSERT INTO fournisseurs (magasin_id, nom, contact, telephone, email, ville, adresse)
      VALUES (?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'Pêcheurs du Port', 'M. Ouattara', '+225 07 11 22 33', 'contact@pecheursport.ci', 'San-Pédro', 'Quai des Pêcheurs, Hangar 2').lastInsertRowid;

    const f2 = db.prepare(`
      INSERT INTO fournisseurs (magasin_id, nom, contact, telephone, email, ville, adresse)
      VALUES (?, ?, ?, ?, ?, ?, ?)
    `).run(m1, 'Marée Fraîche SARL', 'Mme Traoré', '+225 05 44 55 66', 'appro@mareefraiche.ci', 'San-Pédro', 'Zone Industrielle Sud').lastInsertRowid;

    db.prepare(`
      INSERT INTO fournisseurs (magasin_id, nom, contact, telephone, email, ville, adresse)
      VALUES (?, ?, ?, ?, ?, ?, ?)
    `).run(m2, 'Pêche Côtière CI', 'M. N\'Goran', '+225 07 77 88 99', 'ventes@pechecotiere.ci', 'Abidjan', 'Port de Pêche Vridi');

    // 6. Approvisionnements initiaux
    const bonDate = isoDaysAgo(12, 7);
    const approId = db.prepare(`
      INSERT INTO approvisionnements (magasin_id, fournisseur_id, utilisateur_id, numero_bon, numero_bon_fournisseur, date_appro, total, statut, notes)
      VALUES (?, ?, ?, ?, ?, ?, ?, 'recu', ?)
    `).run(m1, f1, uGerant1, 'BON-MAG001-INIT-01', 'BL-2026-441', bonDate, 240000, 'Livraison matinale du chalutier').lastInsertRowid;

    db.prepare(`
      INSERT INTO appro_details (appro_id, produit_id, quantite, prix_achat_unit, sous_total)
      VALUES (?, ?, ?, ?, ?)
    `).run(approId, prodIdsM1[0].id, 100, 1600, 160000);

    db.prepare(`
      INSERT INTO appro_details (appro_id, produit_id, quantite, prix_achat_unit, sous_total)
      VALUES (?, ?, ?, ?, ?)
    `).run(approId, prodIdsM1[1].id, 72.7, 1100, 80000);

    db.prepare(`
      INSERT INTO mouvements_stock (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres, reference_id, reference_type, utilisateur_id, date_mouvement, notes)
      VALUES (?, ?, 'entree', 100, 0, 100, ?, 'approvisionnement', ?, ?, 'Approvisionnement initial BON-MAG001-INIT-01')
    `).run(prodIdsM1[0].id, m1, approId, uGerant1, bonDate);

    // 7. Ventes réalistes sur les 21 derniers jours (incluant aujourd'hui) pour animer le tableau de bord
    const clients = [
      'Restaurant Le Rivage', 'Hôtel Baie des Sirènes', 'Mme Koffi', 'M. Yao Kouassi',
      'Maquis Chez Tantie', 'Client Comptoir', 'Traiteur Océan', 'M. Coulibaly'
    ];
    const modes = ['especes', 'mobile_money', 'carte', 'mobile_money', 'especes', 'virement'];
    const sellers = [uVendeur1, uAdmin1, uGerant1];

    const salesOffsets = [20, 18, 16, 14, 12, 10, 8, 6, 5, 4, 3, 2, 1, 0, 0];
    salesOffsets.forEach((daysAgo, idx) => {
      const pA = prodIdsM1[idx % 6];
      const pB = prodIdsM1[(idx + 2) % 8];
      const qA = 2 + (idx % 5);
      const qB = 1.5 + (idx % 3);
      const stA = Math.round(qA * pA.prix_vente);
      const stB = Math.round(qB * pB.prix_vente);
      const totalHT = stA + stB;
      const remise  = idx % 4 === 0 ? 500 : 0;
      const totalTTC = totalHT - remise;
      const dateStr = isoDaysAgo(daysAgo, 9 + (idx % 8));
      const numFact = `FAC-MAG001-${dateStr.slice(0, 10).replace(/-/g, '')}-${String(1001 + idx)}`;
      const sellerId = sellers[idx % sellers.length];

      const venteId = db.prepare(`
        INSERT INTO ventes (magasin_id, utilisateur_id, numero_facture, client_nom, total_ht, tva, total_ttc, remise, mode_paiement, statut, date_vente, created_at)
        VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, 'valide', ?, ?)
      `).run(
        m1, sellerId, numFact, clients[idx % clients.length],
        totalHT, totalTTC, remise, modes[idx % modes.length], dateStr, dateStr
      ).lastInsertRowid;

      db.prepare(`
        INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unit, remise_pct, sous_total)
        VALUES (?, ?, ?, ?, 0, ?)
      `).run(venteId, pA.id, qA, pA.prix_vente, stA);

      db.prepare(`
        INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unit, remise_pct, sous_total)
        VALUES (?, ?, ?, ?, 0, ?)
      `).run(venteId, pB.id, qB, pB.prix_vente, stB);

      db.prepare(`
        INSERT INTO mouvements_stock (produit_id, magasin_id, type_mouvement, quantite, stock_avant, stock_apres, reference_id, reference_type, utilisateur_id, date_mouvement, notes)
        VALUES (?, ?, 'sortie', ?, ?, ?, ?, 'vente', ?, ?, ?)
      `).run(pA.id, m1, qA, pA.stock + qA, pA.stock, venteId, sellerId, dateStr, `Vente ${numFact}`);
    });

    // Vente démo pour MAG002
    const m2Prod = db.prepare('SELECT id, prix_vente, stock_actuel FROM produits WHERE magasin_id = ? LIMIT 1').get(m2);
    if (m2Prod) {
      const dToday = isoDaysAgo(0, 10);
      const v2 = db.prepare(`
        INSERT INTO ventes (magasin_id, utilisateur_id, numero_facture, client_nom, total_ht, tva, total_ttc, remise, mode_paiement, statut, date_vente)
        VALUES (?, ?, 'FAC-MAG002-DEMO-01', 'Restaurant Abidjanais', ?, 0, ?, 0, 'mobile_money', 'valide', ?)
      `).run(m2, uAdmin2, m2Prod.prix_vente * 5, m2Prod.prix_vente * 5, dToday).lastInsertRowid;

      db.prepare(`
        INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unit, remise_pct, sous_total)
        VALUES (?, ?, 5, ?, 0, ?)
      `).run(v2, m2Prod.id, m2Prod.prix_vente, m2Prod.prix_vente * 5);
    }

    // 8. Audit log initial
    db.prepare(`
      INSERT INTO logs_actions (magasin_id, utilisateur_id, utilisateur_nom, role, action, entite, entite_nom, details, statut)
      VALUES (?, ?, 'KOUAMÉ Jean-Marc', 'super_admin', 'INITIALISATION', 'systeme', 'Poissonnerie Pro v3.1', ?, 'succes')
    `).run(m1, uSuper, JSON.stringify({ magasins: 2, produits: produitsData.length }));
  })();
}

module.exports = { seedDemoData };
