// ============================================================
//  Data/DatabaseService.cs — Accès à la base de données MySQL
// ============================================================
using MySql.Data.MySqlClient;
using PoissonneriePro.Models;
using System.Data;

namespace PoissonneriePro.Data;

public class DatabaseService
{
    private readonly string _connectionString;
    private readonly ILogger<DatabaseService> _logger;

    public DatabaseService(IConfiguration config, ILogger<DatabaseService> logger)
    {
        _connectionString = config.GetConnectionString("DefaultConnection")
            ?? throw new InvalidOperationException("ConnectionString manquante");
        _logger = logger;
    }

    public MySqlConnection GetConnection()
    {
        var conn = new MySqlConnection(_connectionString);
        conn.Open();
        return conn;
    }

    // ----------------------------------------------------------------
    //  PRODUITS
    // ----------------------------------------------------------------
    public async Task<List<Produit>> GetProduitsAsync(int magasinId, string? search = null, bool alerteOnly = false)
    {
        using var conn = GetConnection();
        var sql = @"
            SELECT p.*, c.nom AS categorie_nom, c.couleur
            FROM produits p
            LEFT JOIN categories_produits c ON c.id = p.categorie_id
            WHERE p.magasin_id = @mid AND p.actif = 1";

        if (!string.IsNullOrWhiteSpace(search))
            sql += " AND (p.nom LIKE @q OR p.code_produit LIKE @q)";
        if (alerteOnly)
            sql += " AND p.stock_actuel <= p.stock_minimum";
        sql += " ORDER BY p.nom";

        using var cmd = new MySqlCommand(sql, conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        if (!string.IsNullOrWhiteSpace(search))
            cmd.Parameters.AddWithValue("@q", $"%{search}%");

        var list = new List<Produit>();
        using var reader = await cmd.ExecuteReaderAsync();
        while (await reader.ReadAsync())
            list.Add(MapProduit(reader));
        return list;
    }

    public async Task<Produit?> GetProduitByIdAsync(int id, int magasinId)
    {
        using var conn = GetConnection();
        using var cmd = new MySqlCommand(
            "SELECT p.*, c.nom AS categorie_nom, c.couleur FROM produits p LEFT JOIN categories_produits c ON c.id=p.categorie_id WHERE p.id=@id AND p.magasin_id=@mid AND p.actif=1",
            conn);
        cmd.Parameters.AddWithValue("@id", id);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        using var r = await cmd.ExecuteReaderAsync();
        return await r.ReadAsync() ? MapProduit(r) : null;
    }

    private static Produit MapProduit(IDataReader r) => new()
    {
        Id           = r.GetInt32("id"),
        MagasinId    = r.GetInt32("magasin_id"),
        CategorieId  = r["categorie_id"] as int?,
        CodeProduit  = r["code_produit"] as string,
        Nom          = r.GetString("nom"),
        Description  = r["description"] as string,
        PrixAchat    = r.GetDecimal("prix_achat"),
        PrixVente    = r.GetDecimal("prix_vente"),
        StockActuel  = r.GetDecimal("stock_actuel"),
        StockMinimum = r.GetDecimal("stock_minimum"),
        Unite        = r.GetString("unite"),
        CategorieNom = r["categorie_nom"] as string,
        Couleur      = r["couleur"] as string,
    };

    // ----------------------------------------------------------------
    //  VENTES
    // ----------------------------------------------------------------
    public async Task<List<Vente>> GetVentesAsync(int magasinId, DateTime dateDebut, DateTime dateFin, int limit = 100)
    {
        using var conn = GetConnection();
        using var cmd = new MySqlCommand(@"
            SELECT v.*, u.nom AS vendeur_nom
            FROM ventes v JOIN utilisateurs u ON u.id=v.utilisateur_id
            WHERE v.magasin_id=@mid
              AND DATE(v.date_vente) BETWEEN @d1 AND @d2
              AND v.statut != 'brouillon'
            ORDER BY v.date_vente DESC LIMIT @lim", conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        cmd.Parameters.AddWithValue("@d1",  dateDebut.ToString("yyyy-MM-dd"));
        cmd.Parameters.AddWithValue("@d2",  dateFin.ToString("yyyy-MM-dd"));
        cmd.Parameters.AddWithValue("@lim", limit);

        var list = new List<Vente>();
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync())
            list.Add(MapVente(r));
        return list;
    }

    public async Task<Vente?> GetVenteWithDetailsAsync(int id, int magasinId)
    {
        using var conn = GetConnection();
        Vente? vente = null;

        // Vente principale
        using (var cmd = new MySqlCommand(@"
            SELECT v.*, m.nom AS magasin_nom, m.adresse, m.ville, m.telephone AS mag_tel,
                   u.nom AS vendeur_nom
            FROM ventes v
            JOIN magasins m ON m.id=v.magasin_id
            JOIN utilisateurs u ON u.id=v.utilisateur_id
            WHERE v.id=@id AND v.magasin_id=@mid", conn))
        {
            cmd.Parameters.AddWithValue("@id",  id);
            cmd.Parameters.AddWithValue("@mid", magasinId);
            using var r = await cmd.ExecuteReaderAsync();
            if (await r.ReadAsync()) vente = MapVente(r);
        }
        if (vente is null) return null;

        // Détails
        using (var cmd = new MySqlCommand(@"
            SELECT vd.*, p.nom AS produit_nom, p.unite
            FROM vente_details vd JOIN produits p ON p.id=vd.produit_id
            WHERE vd.vente_id=@vid", conn))
        {
            cmd.Parameters.AddWithValue("@vid", id);
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                vente.Details.Add(new VenteDetail {
                    Id           = r.GetInt32("id"),
                    VenteId      = r.GetInt32("vente_id"),
                    ProduitId    = r.GetInt32("produit_id"),
                    Quantite     = r.GetDecimal("quantite"),
                    PrixUnitaire = r.GetDecimal("prix_unitaire"),
                    SousTotal    = r.GetDecimal("sous_total"),
                    ProduitNom   = r["produit_nom"] as string,
                    Unite        = r["unite"] as string,
                });
        }
        return vente;
    }

    private static Vente MapVente(IDataReader r) => new()
    {
        Id            = r.GetInt32("id"),
        MagasinId     = r.GetInt32("magasin_id"),
        UtilisateurId = r.GetInt32("utilisateur_id"),
        NumeroFacture = r.GetString("numero_facture"),
        ClientNom     = r["client_nom"] as string,
        ClientTel     = r["client_tel"] as string,
        DateVente     = r.GetDateTime("date_vente"),
        SousTotal     = r.GetDecimal("sous_total"),
        Remise        = r.GetDecimal("remise"),
        TotalTtc      = r.GetDecimal("total_ttc"),
        ModePaiement  = r.GetString("mode_paiement"),
        Statut        = r.GetString("statut"),
        VendeurNom    = r["vendeur_nom"] as string,
    };

    // ----------------------------------------------------------------
    //  DASHBOARD STATS
    // ----------------------------------------------------------------
    public async Task<DashboardStats> GetDashboardStatsAsync(int magasinId)
    {
        using var conn = GetConnection();
        var today      = DateTime.Today;
        var monthStart = new DateTime(today.Year, today.Month, 1);

        var stats = new DashboardStats();

        // CA jour
        stats.CaJour = await ScalarAsync<decimal>(conn,
            "SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=@mid AND DATE(date_vente)=@d AND statut='validee'",
            ("@mid", magasinId), ("@d", today.ToString("yyyy-MM-dd")));

        // CA mois
        stats.CaMois = await ScalarAsync<decimal>(conn,
            "SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=@mid AND DATE(date_vente) BETWEEN @d1 AND @d2 AND statut='validee'",
            ("@mid", magasinId), ("@d1", monthStart.ToString("yyyy-MM-dd")), ("@d2", today.ToString("yyyy-MM-dd")));

        // CA année
        stats.CaAnnee = await ScalarAsync<decimal>(conn,
            "SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=@mid AND YEAR(date_vente)=@y AND statut='validee'",
            ("@mid", magasinId), ("@y", today.Year));

        // Nb ventes jour
        stats.NbVentesJour = await ScalarAsync<int>(conn,
            "SELECT COUNT(*) FROM ventes WHERE magasin_id=@mid AND DATE(date_vente)=@d AND statut='validee'",
            ("@mid", magasinId), ("@d", today.ToString("yyyy-MM-dd")));

        // Alertes stock
        using (var cmd = new MySqlCommand(@"
            SELECT id, nom, stock_actuel, stock_minimum, unite
            FROM produits WHERE magasin_id=@mid AND actif=1 AND stock_actuel <= stock_minimum
            ORDER BY (stock_actuel - stock_minimum) ASC LIMIT 15", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                stats.AlertesStock.Add(new AlerteStock(
                    r.GetInt32("id"), r.GetString("nom"),
                    r.GetDecimal("stock_actuel"), r.GetDecimal("stock_minimum"),
                    r.GetString("unite")));
        }
        stats.NbAlertes = stats.AlertesStock.Count;

        // Top 5 produits
        using (var cmd = new MySqlCommand(@"
            SELECT p.nom, SUM(vd.quantite) AS qte, SUM(vd.sous_total) AS ca
            FROM vente_details vd
            JOIN produits p ON p.id=vd.produit_id
            JOIN ventes v ON v.id=vd.vente_id
            WHERE v.magasin_id=@mid AND DATE(v.date_vente) BETWEEN @d1 AND @d2 AND v.statut='validee'
            GROUP BY p.id, p.nom ORDER BY qte DESC LIMIT 5", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            cmd.Parameters.AddWithValue("@d1", monthStart.ToString("yyyy-MM-dd"));
            cmd.Parameters.AddWithValue("@d2", today.ToString("yyyy-MM-dd"));
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                stats.Top5Produits.Add(new TopProduit(r.GetString("nom"), r.GetDecimal("qte"), r.GetDecimal("ca")));
        }

        // CA 30 jours
        using (var cmd = new MySqlCommand(@"
            SELECT DATE(date_vente) AS jour, COALESCE(SUM(total_ttc),0) AS ca
            FROM ventes WHERE magasin_id=@mid AND date_vente >= DATE_SUB(NOW(),INTERVAL 30 DAY) AND statut='validee'
            GROUP BY DATE(date_vente) ORDER BY jour ASC", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                stats.Ca30Jours.Add(new CaParJour(r["jour"].ToString()!, r.GetDecimal("ca")));
        }

        // Ventes par catégorie
        using (var cmd = new MySqlCommand(@"
            SELECT COALESCE(c.nom,'Non catégorisé') AS cat, SUM(vd.sous_total) AS ca, COALESCE(c.couleur,'#94a3b8') AS couleur
            FROM vente_details vd
            JOIN produits p ON p.id=vd.produit_id
            JOIN ventes v ON v.id=vd.vente_id
            LEFT JOIN categories_produits c ON c.id=p.categorie_id
            WHERE v.magasin_id=@mid AND DATE(v.date_vente) BETWEEN @d1 AND @d2 AND v.statut='validee'
            GROUP BY c.id, c.nom, c.couleur ORDER BY ca DESC", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            cmd.Parameters.AddWithValue("@d1", monthStart.ToString("yyyy-MM-dd"));
            cmd.Parameters.AddWithValue("@d2", today.ToString("yyyy-MM-dd"));
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                stats.VentesParCategorie.Add(new VentesParCategorie(r.GetString("cat"), r.GetDecimal("ca"), r.GetString("couleur")));
        }

        return stats;
    }

    // ----------------------------------------------------------------
    //  FOURNISSEURS
    // ----------------------------------------------------------------
    public async Task<List<Fournisseur>> GetFournisseursAsync(int magasinId)
    {
        using var conn = GetConnection();
        using var cmd = new MySqlCommand(
            "SELECT * FROM fournisseurs WHERE magasin_id=@mid AND actif=1 ORDER BY nom", conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        var list = new List<Fournisseur>();
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync())
            list.Add(new Fournisseur {
                Id        = r.GetInt32("id"),
                MagasinId = r.GetInt32("magasin_id"),
                Nom       = r.GetString("nom"),
                Contact   = r["contact"] as string,
                Telephone = r["telephone"] as string,
                Email     = r["email"] as string,
                Adresse   = r["adresse"] as string,
                Actif     = r.GetBoolean("actif"),
            });
        return list;
    }

    // ----------------------------------------------------------------
    //  UTILISATEURS
    // ----------------------------------------------------------------
    public async Task<List<Utilisateur>> GetUtilisateursAsync(int magasinId)
    {
        using var conn = GetConnection();
        using var cmd = new MySqlCommand(
            "SELECT u.*, m.nom AS magasin_nom, m.code_magasin FROM utilisateurs u JOIN magasins m ON m.id=u.magasin_id WHERE u.magasin_id=@mid ORDER BY u.nom",
            conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        var list = new List<Utilisateur>();
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync())
            list.Add(new Utilisateur {
                Id          = r.GetInt32("id"),
                MagasinId   = r.GetInt32("magasin_id"),
                Nom         = r.GetString("nom"),
                Prenom      = r["prenom"] as string,
                Email       = r.GetString("email"),
                Role        = r.GetString("role"),
                Actif       = r.GetBoolean("actif"),
                MagasinNom  = r["magasin_nom"] as string,
                CodeMagasin = r["code_magasin"] as string,
            });
        return list;
    }

    // ----------------------------------------------------------------
    //  RAPPORT MENSUEL
    // ----------------------------------------------------------------
    public async Task<RapportMensuel> GetRapportMensuelAsync(int magasinId, int annee, int mois)
    {
        using var conn = GetConnection();
        var debut = new DateTime(annee, mois, 1);
        var fin   = debut.AddMonths(1).AddDays(-1);

        var rapport = new RapportMensuel { Annee = annee, Mois = mois };

        rapport.CaTotal = await ScalarAsync<decimal>(conn,
            "SELECT COALESCE(SUM(total_ttc),0) FROM ventes WHERE magasin_id=@mid AND DATE(date_vente) BETWEEN @d1 AND @d2 AND statut='validee'",
            ("@mid", magasinId), ("@d1", debut.ToString("yyyy-MM-dd")), ("@d2", fin.ToString("yyyy-MM-dd")));

        rapport.NbVentes = await ScalarAsync<int>(conn,
            "SELECT COUNT(*) FROM ventes WHERE magasin_id=@mid AND DATE(date_vente) BETWEEN @d1 AND @d2 AND statut='validee'",
            ("@mid", magasinId), ("@d1", debut.ToString("yyyy-MM-dd")), ("@d2", fin.ToString("yyyy-MM-dd")));

        rapport.CoutAppros = await ScalarAsync<decimal>(conn,
            "SELECT COALESCE(SUM(total),0) FROM approvisionnements WHERE magasin_id=@mid AND DATE(date_appro) BETWEEN @d1 AND @d2 AND statut='recu'",
            ("@mid", magasinId), ("@d1", debut.ToString("yyyy-MM-dd")), ("@d2", fin.ToString("yyyy-MM-dd")));

        rapport.BeneficeEstime = rapport.CaTotal - rapport.CoutAppros;

        // Ventes par jour
        using (var cmd = new MySqlCommand(@"
            SELECT DATE(date_vente) AS jour, COUNT(*) AS nb, SUM(total_ttc) AS ca
            FROM ventes WHERE magasin_id=@mid AND DATE(date_vente) BETWEEN @d1 AND @d2 AND statut='validee'
            GROUP BY DATE(date_vente) ORDER BY jour", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            cmd.Parameters.AddWithValue("@d1", debut.ToString("yyyy-MM-dd"));
            cmd.Parameters.AddWithValue("@d2", fin.ToString("yyyy-MM-dd"));
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                rapport.VentesParJour.Add(new VenteJour(
                    r["jour"].ToString()!, r.GetInt32("nb"), r.GetDecimal("ca")));
        }

        // Top produits du mois
        using (var cmd = new MySqlCommand(@"
            SELECT p.nom, SUM(vd.quantite) AS qte, SUM(vd.sous_total) AS ca, p.unite
            FROM vente_details vd JOIN produits p ON p.id=vd.produit_id JOIN ventes v ON v.id=vd.vente_id
            WHERE v.magasin_id=@mid AND DATE(v.date_vente) BETWEEN @d1 AND @d2 AND v.statut='validee'
            GROUP BY p.id, p.nom, p.unite ORDER BY ca DESC LIMIT 10", conn))
        {
            cmd.Parameters.AddWithValue("@mid", magasinId);
            cmd.Parameters.AddWithValue("@d1", debut.ToString("yyyy-MM-dd"));
            cmd.Parameters.AddWithValue("@d2", fin.ToString("yyyy-MM-dd"));
            using var r = await cmd.ExecuteReaderAsync();
            while (await r.ReadAsync())
                rapport.TopProduits.Add(new RapportProduit(
                    r.GetString("nom"), r.GetDecimal("qte"), r.GetDecimal("ca"), r.GetString("unite")));
        }

        return rapport;
    }

    // ----------------------------------------------------------------
    //  Utilitaire
    // ----------------------------------------------------------------
    private static async Task<T> ScalarAsync<T>(MySqlConnection conn, string sql, params (string, object)[] parms)
    {
        using var cmd = new MySqlCommand(sql, conn);
        foreach (var (k, v) in parms) cmd.Parameters.AddWithValue(k, v);
        var result = await cmd.ExecuteScalarAsync();
        return (T)Convert.ChangeType(result ?? default(T)!, typeof(T));
    }
}

// ---------- Modèles rapport ----------
public class RapportMensuel
{
    public int     Annee           { get; set; }
    public int     Mois            { get; set; }
    public decimal CaTotal         { get; set; }
    public int     NbVentes        { get; set; }
    public decimal CoutAppros      { get; set; }
    public decimal BeneficeEstime  { get; set; }
    public List<VenteJour>      VentesParJour { get; set; } = new();
    public List<RapportProduit> TopProduits   { get; set; } = new();
}
public record VenteJour(string Jour, int NbVentes, decimal Ca);
public record RapportProduit(string Nom, decimal QteTotale, decimal CaTotal, string Unite);
