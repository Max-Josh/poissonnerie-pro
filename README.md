# 🐟 Poissonnerie Pro — Gestion Multi-Magasins & POS

Application complète de gestion de poissonnerie (Caisse POS, Stocks en temps réel, Approvisionnements, Fournisseurs, Rapports mensuels, Export Excel `.xlsx`, RBAC & Journal d'audit), prête pour **Vercel** et **GitHub**.

---

## Architecture & Déploiement Cloud (Vercel)

- **Frontend** : Vite + Design System Océan (mode clair/sombre, responsive mobile, PWA, graphiques Chart.js, factures imprimables) dans `frontend/`.
- **Backend** : API REST Express (`backend/src/app.js`) exposée sur Vercel via `api/index.js` et `vercel.json`.
- **Base de données** : SQLite WebAssembly (`sql.js`) avec initialisation et données de démonstration automatiques (fonctionne immédiatement sur Vercel `/tmp` et en local dans `data/poissonnerie.db`).
- **Sécurité** :
  - Authentification JWT (`access_token` + `refresh_token` rotatif hashé en SHA-256) et hashage `bcryptjs`
  - Contrôle d'accès par rôle (`super_admin`, `admin`, `gerant`, `vendeur`) avec gardes anti-escalade de privilèges
  - Isolation stricte des données par magasin (`magasin_id` issu du JWT)
  - Intégrité des prix côté serveur (les vendeurs ne peuvent pas falsifier le prix unitaire)
  - En-têtes `helmet`, CSP, CORS restreint, rate-limiting sur `/api` et `/api/auth/login`
  - Journal d'audit (`logs_actions`)

### Démarrer en local (Node.js 20+)

```bash
npm install
npm run build
npm test
npm start
# → http://localhost:3000
```

### Comptes de démonstration (mot de passe : `password`)

| Magasin | Email | Rôle |
|---|---|---|
| `MAG001` (Port) | `admin@port.ci` | Admin |
| `MAG001` (Port) | `gerant@port.ci` | Gérant |
| `MAG001` (Port) | `vendeur@port.ci` | Vendeur |
| `MAG002` (Marché) | `admin@marche.ci` | Admin |
| `MAG001` (Port) | `superadmin@poissonnerie.ci` | Super Admin |

### Variables d'environnement recommandées sur Vercel

- `JWT_SECRET` (secret fort >= 32 caractères)
- `JWT_REFRESH_SECRET` (secret fort >= 32 caractères)
- `NODE_ENV=production`

---

## Hébergement local PHP / MySQL (WAMP / MAMP / XAMPP — héritage)

Les fichiers PHP/MySQL historiques restent disponibles dans `views/`, `api/*.php`, `config/`, `sql/database.sql` (et `csharp-api/` pour l'API .NET optionnelle).

1. Copier `config/database.example.php` vers `config/database.php` et renseigner vos identifiants MySQL.
2. Importer `sql/database.sql` dans phpMyAdmin.
3. Ouvrir `http://localhost/POISSONNERIE/`.
