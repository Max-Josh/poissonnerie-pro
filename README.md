# 🐟 Poissonnerie Pro — Projet complet unifié (Phase 1+2+3)

## Arborescence complète

```
poissonnerie/                                ← Dossier racine (WAMP/MAMP)
│
├── .htaccess                                ← Sécurité Apache
├── index.php                                ← Redirection login/dashboard
│
├── config/
│   ├── database.php                         ← getPDO() · constantes BDD · APP_URL
│   └── auth.php                             ← Session · rôles · jsonResponse() · helpers
│
├── sql/
│   └── database.sql                         ← 8 tables + index + données démo
│
├── views/
│   ├── login.php                            ← Page de connexion par magasin
│   └── dashboard.php                        ★ Interface complète (toutes fonctions)
│
├── assets/
│   ├── manifest.json                        ← PWA manifest (installation mobile)
│   ├── sw.js                                ← Service Worker (cache + push)
│   ├── css/                                 ← (styles additionnels si besoin)
│   ├── js/                                  ← (scripts additionnels si besoin)
│   └── icons/                               ← icônes PWA (72/96/128/192/512px)
│
├── api/
│   ├── auth/
│   │   ├── login.php                        ← POST Connexion par code magasin
│   │   └── logout.php                       ← Déconnexion session
│   │
│   ├── ventes/
│   │   ├── index.php                        ← GET/POST/DELETE Ventes + stock
│   │   ├── facture.php                      ← Facture HTML imprimable
│   │   └── facture_pdf.php                  ← Facture HTML/PDF
│   │
│   ├── produits/
│   │   └── index.php                        ← GET/POST/PUT/DELETE Produits
│   │
│   ├── approvisionnements/
│   │   └── index.php                        ← GET/POST Approvisionnements + stock
│   │
│   ├── stock/
│   │   ├── mouvements.php                   ← GET Historique mouvements
│   │   └── correction.php                   ← POST Correction manuelle stock
│   │
│   ├── dashboard/
│   │   └── stats.php                        ← GET KPIs · graphiques · alertes
│   │
│   ├── utilisateurs/
│   │   └── index.php                        ← GET/POST/PUT/DELETE Utilisateurs
│   │
│   ├── fournisseurs/
│   │   └── index.php                        ← GET/POST/PUT/DELETE Fournisseurs
│   │
│   ├── rapports/
│   │   └── mensuel.php                      ← GET Rapport JSON + HTML imprimable
│   │
│   ├── exports/
│   │   └── excel.php                        ← GET Export Excel/CSV (stock + ventes)
│   │
│   └── backup/
│       └── create.php                       ← GET Sauvegarde BDD SQL (.gz)
│
├── tests/
│   └── test_ventes_api.php                  ← 10 tests automatisés
│
└── csharp-api/                              ← API C# (optionnelle, port 5000)
    └── PoissonneriePro/
        ├── PoissonneriePro.csproj           ← Packages NuGet (tous)
        ├── Program.cs                       ← Démarrage unifié
        ├── appsettings.json                 ← Config MySQL · JWT · SMTP
        ├── Models/
        │   └── DomainModels.cs
        ├── DTOs/
        │   └── RequestDTOs.cs
        ├── Data/
        │   └── DatabaseService.cs
        ├── Services/
        │   ├── AuthService.cs               ← JWT login
        │   ├── PdfReportService.cs          ← QuestPDF
        │   ├── StockAlertService.cs         ← Alertes email auto
        │   ├── ExcelService.cs              ← Import/Export ClosedXML
        │   ├── KpisBroadcastService.cs      ← Push KPIs toutes les 30s
        │   └── SignalRNotifier.cs           ← (dans PoissonnerieHub.cs)
        ├── Controllers/
        │   ├── ApiControllers.cs            ← Auth, Dashboard, Produits, Rapports…
        │   └── ExcelController.cs           ← Export/Import Excel endpoints
        └── Hubs/
            └── PoissonnerieHub.cs           ← SignalR + ConnectionTracker
```

---

## Installation complète

### Étape 1 — Copier dans WAMP/MAMP

| Environnement | Chemin |
|---|---|
| WAMP (Windows) | `C:\wamp64\www\poissonnerie\` |
| MAMP (macOS)   | `/Applications/MAMP/htdocs/poissonnerie/` |
| XAMPP          | `C:\xampp\htdocs\poissonnerie\` |

### Étape 2 — Importer la base de données

1. Ouvrir **phpMyAdmin** → `http://localhost/phpmyadmin`
2. Onglet **Importer** → sélectionner `sql/database.sql` → **Exécuter**

### Étape 3 — Configurer `config/database.php`

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'poissonnerie_db');
define('DB_USER', 'root');
define('DB_PASS', '');        // WAMP: vide | MAMP: 'root'
define('DB_PORT', 3306);      // WAMP: 3306 | MAMP: 8889
define('APP_URL', 'http://localhost/poissonnerie');
```

> **MAMP** : changer aussi le DSN dans `getPDO()` :
> `"mysql:host=localhost;port=8889;dbname=..."`

### Étape 4 — Tester l'installation

```
http://localhost/poissonnerie/tests/test_ventes_api.php
```
✅ Tous les tests verts = prêt !

### Étape 5 — Se connecter

| Code magasin | Email | Mot de passe | Rôle |
|---|---|---|---|
| `MAG001` | `admin@port.ci`    | `password` | Admin |
| `MAG001` | `vendeur@port.ci`  | `password` | Vendeur |
| `MAG002` | `admin@marche.ci`  | `password` | Admin |

---

## API C# (optionnelle — fonctionnalités avancées)

### Prérequis
- .NET 8 SDK : https://dotnet.microsoft.com/download/dotnet/8

### Démarrage

```bash
cd csharp-api/PoissonneriePro
dotnet restore
dotnet run
# → http://localhost:5000
# → http://localhost:5000/swagger
```

### Configurer `appsettings.json`

```json
{
  "ConnectionStrings": {
    "DefaultConnection": "Server=localhost;Port=3306;Database=poissonnerie_db;Uid=root;Pwd=;"
  },
  "Email": {
    "SmtpHost": "smtp.gmail.com",
    "SmtpPort": 587,
    "From": "votre@gmail.com",
    "Password": "MOT_DE_PASSE_APPLICATION_GMAIL"
  }
}
```

### Ce que l'API C# ajoute (si démarrée)

| Fonctionnalité | Sans C# | Avec C# |
|---|---|---|
| Alertes stock email | ❌ | ✅ Automatique toutes les 30 min |
| Facturation PDF | HTML navigateur | ✅ PDF QuestPDF professionnel |
| Export Excel | CSV basique | ✅ Excel multi-feuilles formaté |
| Import Excel | ❌ | ✅ Import produits en masse |
| Temps réel | Polling 60s | ✅ Push SignalR instantané |
| JWT (mobile) | ❌ | ✅ Token stateless |

---

## Fonctionnalités par page

| Page | Fonctionnalités |
|---|---|
| **Tableau de bord** | KPIs (CA jour/mois, ventes, alertes) · Graphique 30j · Top 5 produits · Alertes stock · Exports |
| **Nouvelle vente** | Sélection produits · Panier · Remise · Mode paiement · Validation · Facture |
| **Historique** | Filtres dates · Facture par vente · Annulation vente |
| **Produits** | Liste + recherche · Ajout/modification · Correction stock manuelle · Alertes visuelles |
| **Approvisionnements** | Historique · Nouvel approvisionnement (MAJ stock automatique) |
| **Mouvements stock** | Historique complet (entrées · sorties · corrections · retours) |
| **Rapports** | KPIs mensuels · Top produits · Par vendeur · Par mode paiement · Export HTML |
| **Fournisseurs** | CRUD complet · Nb commandes · CA total |
| **Utilisateurs** | CRUD · Rôles · Statut actif/inactif · Changement MDP |

---

## Comptes démo et rôles

| Rôle | Ventes | Annuler vente | Produits | Appros | Utilisateurs |
|---|:---:|:---:|:---:|:---:|:---:|
| Vendeur     | ✅ | ❌ | ❌ | ❌ | ❌ |
| Gérant      | ✅ | ✅ | ✅ | ✅ | ❌ |
| Admin       | ✅ | ✅ | ✅ | ✅ | ✅ |
| Super Admin | ✅ | ✅ | ✅ | ✅ | ✅ |

---

*Poissonnerie Pro v3.0 — PHP 7.4+ · MySQL 5.7+ · WAMP/MAMP · C# ASP.NET Core 8 (optionnel)*
