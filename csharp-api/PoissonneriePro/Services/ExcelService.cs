// ============================================================
//  Services/ExcelService.cs — Import / Export Excel
//  Utilise ClosedXML (ajouter au .csproj) :
//  <PackageReference Include="ClosedXML" Version="0.102.2" />
// ============================================================
using ClosedXML.Excel;
using PoissonneriePro.Data;
using PoissonneriePro.Models;
using MySql.Data.MySqlClient;

namespace PoissonneriePro.Services;

public class ExcelService
{
    private readonly DatabaseService _db;
    private readonly IConfiguration _config;
    private readonly ILogger<ExcelService> _logger;

    public ExcelService(DatabaseService db, IConfiguration config, ILogger<ExcelService> logger)
    {
        _db     = db;
        _config = config;
        _logger = logger;
    }

    // ================================================================
    //  EXPORT
    // ================================================================

    /// <summary>Export complet : Stock + Ventes + Approvisionnements</summary>
    public async Task<byte[]> ExportCompletAsync(int magasinId, DateTime dateDebut, DateTime dateFin)
    {
        using var wb = new XLWorkbook();
        wb.Properties.Author  = "Poissonnerie Pro";
        wb.Properties.Title   = "Export complet";
        wb.Properties.Subject = $"Magasin #{magasinId}";

        await AjouterFeuilleStockAsync(wb, magasinId);
        await AjouterFeuilleVentesAsync(wb, magasinId, dateDebut, dateFin);
        await AjouterFeuilleApprovisionnementAsync(wb, magasinId, dateDebut, dateFin);
        await AjouterFeuilleMouvementsAsync(wb, magasinId, dateDebut, dateFin);

        using var ms = new MemoryStream();
        wb.SaveAs(ms);
        return ms.ToArray();
    }

    /// <summary>Export du stock uniquement</summary>
    public async Task<byte[]> ExportStockAsync(int magasinId)
    {
        using var wb = new XLWorkbook();
        await AjouterFeuilleStockAsync(wb, magasinId);
        using var ms = new MemoryStream();
        wb.SaveAs(ms);
        return ms.ToArray();
    }

    /// <summary>Export des ventes sur une période</summary>
    public async Task<byte[]> ExportVentesAsync(int magasinId, DateTime dateDebut, DateTime dateFin)
    {
        using var wb = new XLWorkbook();
        await AjouterFeuilleVentesAsync(wb, magasinId, dateDebut, dateFin);
        using var ms = new MemoryStream();
        wb.SaveAs(ms);
        return ms.ToArray();
    }

    // ---- Feuille Stock ----
    private async Task AjouterFeuilleStockAsync(XLWorkbook wb, int magasinId)
    {
        var produits = await _db.GetProduitsAsync(magasinId);
        var ws       = wb.Worksheets.Add("Stock actuel");

        // Titre
        var titre = ws.Cell(1, 1);
        titre.Value = "INVENTAIRE STOCK — Poissonnerie Pro";
        titre.Style.Font.Bold     = true;
        titre.Style.Font.FontSize = 14;
        titre.Style.Font.FontColor = XLColor.FromHtml("#0c4a6e");
        ws.Range(1, 1, 1, 9).Merge();

        // Sous-titre date
        ws.Cell(2, 1).Value = $"Généré le {DateTime.Now:dd/MM/yyyy HH:mm}";
        ws.Cell(2, 1).Style.Font.FontColor = XLColor.FromHtml("#64748b");
        ws.Range(2, 1, 2, 9).Merge();

        // En-têtes
        var headers = new[] { "Code", "Produit", "Catégorie", "Unité", "Stock actuel",
                               "Seuil minimum", "Prix achat", "Prix vente", "Statut" };
        for (int c = 0; c < headers.Length; c++)
        {
            var cell = ws.Cell(4, c + 1);
            cell.Value = headers[c];
            cell.Style.Fill.BackgroundColor = XLColor.FromHtml("#0c4a6e");
            cell.Style.Font.FontColor       = XLColor.White;
            cell.Style.Font.Bold            = true;
            cell.Style.Alignment.Horizontal = XLAlignmentHorizontalValues.Center;
        }

        // Données
        int row = 5;
        foreach (var p in produits)
        {
            var statut = p.StockActuel <= 0 ? "RUPTURE" :
                         p.StockActuel <= p.StockMinimum ? "ALERTE" : "OK";

            ws.Cell(row, 1).Value = p.CodeProduit ?? "";
            ws.Cell(row, 2).Value = p.Nom;
            ws.Cell(row, 3).Value = p.CategorieNom ?? "";
            ws.Cell(row, 4).Value = p.Unite;
            ws.Cell(row, 5).Value = (double)p.StockActuel;
            ws.Cell(row, 6).Value = (double)p.StockMinimum;
            ws.Cell(row, 7).Value = (double)p.PrixAchat;
            ws.Cell(row, 8).Value = (double)p.PrixVente;
            ws.Cell(row, 9).Value = statut;

            // Couleur selon statut
            var couleurStatut = statut switch {
                "RUPTURE" => XLColor.FromHtml("#fee2e2"),
                "ALERTE"  => XLColor.FromHtml("#fef3c7"),
                _         => XLColor.FromHtml("#dcfce7"),
            };
            ws.Range(row, 1, row, 9).Style.Fill.BackgroundColor =
                row % 2 == 0 ? XLColor.FromHtml("#f8fafc") : XLColor.White;
            ws.Cell(row, 9).Style.Fill.BackgroundColor = couleurStatut;
            ws.Cell(row, 9).Style.Font.Bold = statut != "OK";

            // Format monétaire
            ws.Cell(row, 7).Style.NumberFormat.Format = "#,##0\" FCFA\"";
            ws.Cell(row, 8).Style.NumberFormat.Format = "#,##0\" FCFA\"";

            row++;
        }

        // Total en bas
        ws.Cell(row, 1).Value = "TOTAL";
        ws.Cell(row, 1).Style.Font.Bold = true;
        ws.Cell(row, 5).FormulaA1 = $"SUM(E5:E{row - 1})";
        ws.Cell(row, 5).Style.Font.Bold = true;
        ws.Range(row, 1, row, 9).Style.Fill.BackgroundColor = XLColor.FromHtml("#e0f2fe");

        // Freeze et auto-fit
        ws.SheetView.FreezeRows(4);
        ws.Columns().AdjustToContents();
        ws.Column(2).Width = Math.Min(ws.Column(2).Width, 40); // max 40

        // Filtre automatique
        ws.Range(4, 1, row - 1, 9).SetAutoFilter();
    }

    // ---- Feuille Ventes ----
    private async Task AjouterFeuilleVentesAsync(XLWorkbook wb, int magasinId, DateTime d1, DateTime d2)
    {
        var ventes = await _db.GetVentesAsync(magasinId, d1, d2, 5000);
        var ws     = wb.Worksheets.Add("Ventes");

        ws.Cell(1, 1).Value = $"VENTES du {d1:dd/MM/yyyy} au {d2:dd/MM/yyyy}";
        ws.Cell(1, 1).Style.Font.Bold = true;
        ws.Cell(1, 1).Style.Font.FontSize = 13;
        ws.Cell(1, 1).Style.Font.FontColor = XLColor.FromHtml("#0c4a6e");
        ws.Range(1, 1, 1, 8).Merge();

        var headers = new[] { "N° Facture", "Date", "Client", "Sous-total", "Remise %", "Total TTC", "Mode paiement", "Vendeur" };
        for (int c = 0; c < headers.Length; c++)
        {
            var cell = ws.Cell(3, c + 1);
            cell.Value = headers[c];
            cell.Style.Fill.BackgroundColor = XLColor.FromHtml("#0c4a6e");
            cell.Style.Font.FontColor       = XLColor.White;
            cell.Style.Font.Bold            = true;
        }

        int row = 4;
        foreach (var v in ventes)
        {
            ws.Cell(row, 1).Value = v.NumeroFacture;
            ws.Cell(row, 2).Value = v.DateVente;
            ws.Cell(row, 2).Style.NumberFormat.Format = "dd/mm/yyyy hh:mm";
            ws.Cell(row, 3).Value = v.ClientNom ?? "Client de passage";
            ws.Cell(row, 4).Value = (double)v.SousTotal;
            ws.Cell(row, 5).Value = (double)v.Remise;
            ws.Cell(row, 6).Value = (double)v.TotalTtc;
            ws.Cell(row, 7).Value = v.ModePaiement.Replace("_", " ");
            ws.Cell(row, 8).Value = v.VendeurNom ?? "";

            ws.Cell(row, 4).Style.NumberFormat.Format = "#,##0\" FCFA\"";
            ws.Cell(row, 6).Style.NumberFormat.Format = "#,##0\" FCFA\"";
            ws.Cell(row, 5).Style.NumberFormat.Format = "0.00\"%\"";

            if (row % 2 == 0)
                ws.Range(row, 1, row, 8).Style.Fill.BackgroundColor = XLColor.FromHtml("#f8fafc");
            row++;
        }

        // Ligne totaux
        ws.Cell(row, 3).Value = "TOTAL";
        ws.Cell(row, 3).Style.Font.Bold = true;
        ws.Cell(row, 6).FormulaA1 = $"SUM(F4:F{row - 1})";
        ws.Cell(row, 6).Style.Font.Bold = true;
        ws.Cell(row, 6).Style.NumberFormat.Format = "#,##0\" FCFA\"";
        ws.Range(row, 1, row, 8).Style.Fill.BackgroundColor = XLColor.FromHtml("#e0f2fe");

        ws.SheetView.FreezeRows(3);
        ws.Columns().AdjustToContents();
        ws.Range(3, 1, row - 1, 8).SetAutoFilter();
    }

    // ---- Feuille Approvisionnements ----
    private async Task AjouterFeuilleApprovisionnementAsync(XLWorkbook wb, int magasinId, DateTime d1, DateTime d2)
    {
        var connStr = _config.GetConnectionString("DefaultConnection")!;
        await using var conn = new MySqlConnection(connStr);
        await conn.OpenAsync();

        using var cmd = new MySqlCommand(@"
            SELECT a.numero_bon, a.date_appro, f.nom AS fournisseur,
                   a.total, a.statut, u.nom AS agent,
                   GROUP_CONCAT(CONCAT(p.nom,' ×',ad.quantite,' ',p.unite) SEPARATOR '; ') AS articles
            FROM approvisionnements a
            LEFT JOIN fournisseurs f ON f.id=a.fournisseur_id
            JOIN utilisateurs u ON u.id=a.utilisateur_id
            LEFT JOIN appro_details ad ON ad.appro_id=a.id
            LEFT JOIN produits p ON p.id=ad.produit_id
            WHERE a.magasin_id=@mid
              AND DATE(a.date_appro) BETWEEN @d1 AND @d2
            GROUP BY a.id
            ORDER BY a.date_appro DESC", conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        cmd.Parameters.AddWithValue("@d1", d1.ToString("yyyy-MM-dd"));
        cmd.Parameters.AddWithValue("@d2", d2.ToString("yyyy-MM-dd"));

        var ws = wb.Worksheets.Add("Approvisionnements");
        ws.Cell(1, 1).Value = "APPROVISIONNEMENTS";
        ws.Cell(1, 1).Style.Font.Bold = true;
        ws.Cell(1, 1).Style.Font.FontSize = 13;
        ws.Cell(1, 1).Style.Font.FontColor = XLColor.FromHtml("#0c4a6e");
        ws.Range(1, 1, 1, 7).Merge();

        var headers = new[] { "N° Bon", "Date", "Fournisseur", "Articles", "Total", "Statut", "Agent" };
        for (int c = 0; c < headers.Length; c++) {
            ws.Cell(3, c + 1).Value = headers[c];
            ws.Cell(3, c + 1).Style.Fill.BackgroundColor = XLColor.FromHtml("#f97316");
            ws.Cell(3, c + 1).Style.Font.FontColor = XLColor.White;
            ws.Cell(3, c + 1).Style.Font.Bold = true;
        }

        int row = 4;
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync()) {
            ws.Cell(row, 1).Value = r["numero_bon"].ToString();
            ws.Cell(row, 2).Value = r.GetDateTime("date_appro");
            ws.Cell(row, 2).Style.NumberFormat.Format = "dd/mm/yyyy";
            ws.Cell(row, 3).Value = r["fournisseur"]?.ToString() ?? "—";
            ws.Cell(row, 4).Value = r["articles"]?.ToString() ?? "";
            ws.Cell(row, 5).Value = Convert.ToDouble(r["total"]);
            ws.Cell(row, 5).Style.NumberFormat.Format = "#,##0\" FCFA\"";
            ws.Cell(row, 6).Value = r["statut"].ToString();
            ws.Cell(row, 7).Value = r["agent"].ToString();
            if (row % 2 == 0) ws.Range(row, 1, row, 7).Style.Fill.BackgroundColor = XLColor.FromHtml("#f8fafc");
            row++;
        }
        ws.SheetView.FreezeRows(3);
        ws.Columns().AdjustToContents();
        ws.Column(4).Width = 50;
    }

    // ---- Feuille Mouvements ----
    private async Task AjouterFeuilleMouvementsAsync(XLWorkbook wb, int magasinId, DateTime d1, DateTime d2)
    {
        var connStr = _config.GetConnectionString("DefaultConnection")!;
        await using var conn = new MySqlConnection(connStr);
        await conn.OpenAsync();

        using var cmd = new MySqlCommand(@"
            SELECT ms.date_mouvement, p.nom AS produit, ms.type_mouvement,
                   ms.quantite, p.unite, ms.stock_avant, ms.stock_apres,
                   ms.reference_type, ms.reference_id, ms.notes, u.nom AS agent
            FROM mouvements_stock ms
            JOIN produits p ON p.id=ms.produit_id
            LEFT JOIN utilisateurs u ON u.id=ms.utilisateur_id
            WHERE ms.magasin_id=@mid
              AND DATE(ms.date_mouvement) BETWEEN @d1 AND @d2
            ORDER BY ms.date_mouvement DESC
            LIMIT 10000", conn);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        cmd.Parameters.AddWithValue("@d1", d1.ToString("yyyy-MM-dd"));
        cmd.Parameters.AddWithValue("@d2", d2.ToString("yyyy-MM-dd"));

        var ws = wb.Worksheets.Add("Mouvements stock");
        ws.Cell(1, 1).Value = "MOUVEMENTS DE STOCK";
        ws.Cell(1, 1).Style.Font.Bold = true;
        ws.Cell(1, 1).Style.Font.FontSize = 13;
        ws.Cell(1, 1).Style.Font.FontColor = XLColor.FromHtml("#0c4a6e");
        ws.Range(1, 1, 1, 11).Merge();

        var headers = new[] { "Date", "Produit", "Type", "Quantité", "Unité",
                               "Stock avant", "Stock après", "Réf. type", "Réf. ID", "Notes", "Agent" };
        for (int c = 0; c < headers.Length; c++) {
            ws.Cell(3, c + 1).Value = headers[c];
            ws.Cell(3, c + 1).Style.Fill.BackgroundColor = XLColor.FromHtml("#0c4a6e");
            ws.Cell(3, c + 1).Style.Font.FontColor = XLColor.White;
            ws.Cell(3, c + 1).Style.Font.Bold = true;
        }

        int row = 4;
        var colors = new Dictionary<string, string> {
            ["entree"]     = "#dcfce7",
            ["sortie"]     = "#fee2e2",
            ["correction"] = "#fef3c7",
            ["retour"]     = "#e0f2fe",
        };
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync()) {
            var type = r["type_mouvement"].ToString()!;
            ws.Cell(row, 1).Value = r.GetDateTime("date_mouvement");
            ws.Cell(row, 1).Style.NumberFormat.Format = "dd/mm/yyyy hh:mm";
            ws.Cell(row, 2).Value = r["produit"].ToString();
            ws.Cell(row, 3).Value = type;
            ws.Cell(row, 4).Value = Convert.ToDouble(r["quantite"]);
            ws.Cell(row, 5).Value = r["unite"].ToString();
            ws.Cell(row, 6).Value = r["stock_avant"] == DBNull.Value ? "" : Convert.ToDouble(r["stock_avant"]).ToString("F3");
            ws.Cell(row, 7).Value = r["stock_apres"] == DBNull.Value ? "" : Convert.ToDouble(r["stock_apres"]).ToString("F3");
            ws.Cell(row, 8).Value = r["reference_type"]?.ToString() ?? "";
            ws.Cell(row, 9).Value = r["reference_id"] == DBNull.Value ? "" : r["reference_id"].ToString();
            ws.Cell(row, 10).Value = r["notes"]?.ToString() ?? "";
            ws.Cell(row, 11).Value = r["agent"]?.ToString() ?? "";

            if (colors.TryGetValue(type, out var bg))
                ws.Cell(row, 3).Style.Fill.BackgroundColor = XLColor.FromHtml(bg);
            if (row % 2 == 0 && !colors.ContainsKey(type))
                ws.Range(row, 1, row, 11).Style.Fill.BackgroundColor = XLColor.FromHtml("#f8fafc");
            row++;
        }
        ws.SheetView.FreezeRows(3);
        ws.Columns().AdjustToContents();
    }

    // ================================================================
    //  IMPORT
    // ================================================================

    public record ImportResult(bool Success, int Importes, int Ignores, List<string> Erreurs);

    /// <summary>Import de produits depuis Excel</summary>
    public async Task<ImportResult> ImportProduitsAsync(Stream excelStream, int magasinId)
    {
        var erreurs = new List<string>();
        int importes = 0, ignores = 0;

        using var wb = new XLWorkbook(excelStream);
        var ws = wb.Worksheets.FirstOrDefault()
            ?? throw new Exception("Classeur Excel vide");

        var connStr = _config.GetConnectionString("DefaultConnection")!;
        await using var conn = new MySqlConnection(connStr);
        await conn.OpenAsync();

        // Trouver la ligne d'en-tête (cherche "Produit" ou "Nom")
        int headerRow = 1;
        for (int r = 1; r <= Math.Min(5, ws.LastRowUsed()?.RowNumber() ?? 1); r++) {
            var v = ws.Cell(r, 1).GetString().ToLower();
            if (v.Contains("produit") || v.Contains("nom") || v.Contains("code")) {
                headerRow = r + 1; break;
            }
        }

        // Mapper les colonnes
        var colMap = DetectColumns(ws, headerRow - 1);

        int lastRow = ws.LastRowUsed()?.RowNumber() ?? headerRow;

        for (int row = headerRow; row <= lastRow; row++)
        {
            try
            {
                var nom = colMap.TryGetValue("nom", out int nomCol)
                    ? ws.Cell(row, nomCol).GetString().Trim() : "";
                if (string.IsNullOrEmpty(nom)) { ignores++; continue; }

                var code     = colMap.TryGetValue("code", out int codeCol) ? ws.Cell(row, codeCol).GetString().Trim() : null;
                var prixV    = colMap.TryGetValue("prix_vente", out int pvCol) ? ParseDecimal(ws.Cell(row, pvCol).GetString()) : 0;
                var prixA    = colMap.TryGetValue("prix_achat", out int paCol) ? ParseDecimal(ws.Cell(row, paCol).GetString()) : 0;
                var stock    = colMap.TryGetValue("stock", out int stCol)      ? ParseDecimal(ws.Cell(row, stCol).GetString()) : 0;
                var seuil    = colMap.TryGetValue("seuil", out int seCol)      ? ParseDecimal(ws.Cell(row, seCol).GetString()) : 0;
                var unite    = colMap.TryGetValue("unite", out int unCol)      ? ws.Cell(row, unCol).GetString().Trim() : "kg";

                if (prixV <= 0) { erreurs.Add($"Ligne {row} : prix de vente invalide pour \"{nom}\""); ignores++; continue; }

                // Vérifier si produit existe (par code ou nom)
                string? existingCheck = !string.IsNullOrEmpty(code)
                    ? "SELECT id FROM produits WHERE code_produit=@code AND magasin_id=@mid"
                    : "SELECT id FROM produits WHERE nom=@nom AND magasin_id=@mid";
                using var chk = new MySqlCommand(existingCheck, conn);
                if (!string.IsNullOrEmpty(code)) chk.Parameters.AddWithValue("@code", code);
                else chk.Parameters.AddWithValue("@nom", nom);
                chk.Parameters.AddWithValue("@mid", magasinId);
                var existing = await chk.ExecuteScalarAsync();

                if (existing != null)
                {
                    // Mettre à jour le prix et le stock
                    using var upd = new MySqlCommand(@"
                        UPDATE produits SET prix_vente=@pv, prix_achat=@pa,
                               stock_actuel=@stock, stock_minimum=@seuil
                        WHERE id=@id AND magasin_id=@mid", conn);
                    upd.Parameters.AddWithValue("@pv",    prixV);
                    upd.Parameters.AddWithValue("@pa",    prixA);
                    upd.Parameters.AddWithValue("@stock", stock);
                    upd.Parameters.AddWithValue("@seuil", seuil);
                    upd.Parameters.AddWithValue("@id",    existing);
                    upd.Parameters.AddWithValue("@mid",   magasinId);
                    await upd.ExecuteNonQueryAsync();
                }
                else
                {
                    // Insérer nouveau produit
                    using var ins = new MySqlCommand(@"
                        INSERT INTO produits (magasin_id,code_produit,nom,prix_achat,prix_vente,stock_actuel,stock_minimum,unite)
                        VALUES (@mid,@code,@nom,@pa,@pv,@stock,@seuil,@unite)", conn);
                    ins.Parameters.AddWithValue("@mid",   magasinId);
                    ins.Parameters.AddWithValue("@code",  (object?)code ?? DBNull.Value);
                    ins.Parameters.AddWithValue("@nom",   nom);
                    ins.Parameters.AddWithValue("@pa",    prixA);
                    ins.Parameters.AddWithValue("@pv",    prixV);
                    ins.Parameters.AddWithValue("@stock", stock);
                    ins.Parameters.AddWithValue("@seuil", seuil);
                    ins.Parameters.AddWithValue("@unite", unite);
                    await ins.ExecuteNonQueryAsync();
                }
                importes++;
            }
            catch (Exception ex)
            {
                erreurs.Add($"Ligne {row} : {ex.Message}");
                ignores++;
                _logger.LogWarning("Import ligne {row} : {msg}", row, ex.Message);
            }
        }

        return new ImportResult(erreurs.Count == 0, importes, ignores, erreurs);
    }

    /// <summary>Génère un modèle Excel vide pour l'import de produits</summary>
    public byte[] GenerateImportTemplate()
    {
        using var wb = new XLWorkbook();
        var ws = wb.Worksheets.Add("Produits - Import");

        // En-tête instructif
        ws.Cell(1, 1).Value = "MODÈLE D'IMPORT PRODUITS — Poissonnerie Pro";
        ws.Cell(1, 1).Style.Font.Bold = true;
        ws.Cell(1, 1).Style.Font.FontSize = 13;
        ws.Cell(1, 1).Style.Font.FontColor = XLColor.FromHtml("#0c4a6e");
        ws.Range(1, 1, 1, 8).Merge();

        ws.Cell(2, 1).Value = "⚠️ Ne pas modifier les noms des colonnes. Les colonnes Prix achat, Stock et Seuil sont optionnelles.";
        ws.Cell(2, 1).Style.Font.FontColor = XLColor.FromHtml("#dc2626");
        ws.Range(2, 1, 2, 8).Merge();

        // En-têtes colonnes
        var headers = new[] {
            ("Code produit", "code"),
            ("Nom *",        "nom"),
            ("Prix vente *", "prix_vente"),
            ("Prix achat",   "prix_achat"),
            ("Stock initial","stock"),
            ("Seuil alerte", "seuil"),
            ("Unité",        "unite"),
            ("Catégorie",    "categorie"),
        };
        for (int i = 0; i < headers.Length; i++) {
            var cell = ws.Cell(4, i + 1);
            cell.Value = headers[i].Item1;
            cell.Style.Fill.BackgroundColor = XLColor.FromHtml("#0c4a6e");
            cell.Style.Font.FontColor = XLColor.White;
            cell.Style.Font.Bold = true;
            // Commentaire technique
            cell.CreateComment().AddText(headers[i].Item2);
        }

        // Exemples
        ws.Cell(5, 1).Value = "P001";
        ws.Cell(5, 2).Value = "Thon Frais";
        ws.Cell(5, 3).Value = 2500;
        ws.Cell(5, 4).Value = 1500;
        ws.Cell(5, 5).Value = 50;
        ws.Cell(5, 6).Value = 10;
        ws.Cell(5, 7).Value = "kg";
        ws.Cell(5, 8).Value = "Poissons frais";

        ws.Cell(6, 1).Value = "P002";
        ws.Cell(6, 2).Value = "Crevettes";
        ws.Cell(6, 3).Value = 5500;
        ws.Cell(6, 4).Value = 3000;
        ws.Cell(6, 5).Value = 15;
        ws.Cell(6, 6).Value = 3;
        ws.Cell(6, 7).Value = "kg";
        ws.Cell(6, 8).Value = "Crustacés";

        // Style ligne exemple
        ws.Range(5, 1, 6, 8).Style.Fill.BackgroundColor = XLColor.FromHtml("#f0f9ff");

        // Validation unité
        var unites = ws.Range("G5:G1000");
        unites.SetDataValidation().List("\"kg,g,piece,lot,litre\"");

        ws.Columns().AdjustToContents();
        ws.SheetView.FreezeRows(4);

        using var ms = new MemoryStream();
        wb.SaveAs(ms);
        return ms.ToArray();
    }

    // ---- Helpers ----
    private static Dictionary<string, int> DetectColumns(IXLWorksheet ws, int headerRow)
    {
        var map = new Dictionary<string, int>();
        var keyMap = new Dictionary<string, string[]> {
            ["nom"]        = new[] { "nom", "produit", "article", "désignation" },
            ["code"]       = new[] { "code", "ref", "référence" },
            ["prix_vente"] = new[] { "prix vente", "prix de vente", "vente", "pv" },
            ["prix_achat"] = new[] { "prix achat", "prix d'achat", "achat", "pa" },
            ["stock"]      = new[] { "stock", "quantité", "qte", "qty" },
            ["seuil"]      = new[] { "seuil", "minimum", "min" },
            ["unite"]      = new[] { "unité", "unite", "unit" },
        };

        int lastCol = ws.LastColumnUsed()?.ColumnNumber() ?? 1;
        for (int col = 1; col <= lastCol; col++)
        {
            var header = ws.Cell(headerRow, col).GetString().ToLower().Trim();
            foreach (var (key, aliases) in keyMap)
                if (aliases.Any(a => header.Contains(a)) && !map.ContainsKey(key))
                    map[key] = col;
        }
        return map;
    }

    private static decimal ParseDecimal(string s)
    {
        s = s.Replace(" ", "").Replace("FCFA", "").Replace(",", ".").Trim();
        return decimal.TryParse(s, System.Globalization.NumberStyles.Any,
            System.Globalization.CultureInfo.InvariantCulture, out var v) ? v : 0;
    }
}
