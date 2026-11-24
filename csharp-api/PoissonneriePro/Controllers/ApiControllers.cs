// ============================================================
//  Controllers/ApiControllers.cs — Tous les contrôleurs
// ============================================================
using Microsoft.AspNetCore.Authorization;
using Microsoft.AspNetCore.Mvc;
using PoissonneriePro.Data;
using PoissonneriePro.DTOs;
using PoissonneriePro.Services;

namespace PoissonneriePro.Controllers;

// ---- Base controller ----
[ApiController]
[Authorize]
public abstract class BaseApiController : ControllerBase
{
    protected int MagasinId => AuthService.GetMagasinId(User);
    protected int UserId    => AuthService.GetUserId(User);
}

// ================================================================
//  AUTH
// ================================================================
[ApiController]
[Route("api/[controller]")]
public class AuthController : ControllerBase
{
    private readonly AuthService _auth;
    public AuthController(AuthService auth) => _auth = auth;

    /// <summary>Connexion par code magasin + email + mot de passe</summary>
    [HttpPost("login")]
    [AllowAnonymous]
    public async Task<IActionResult> Login([FromBody] LoginRequest req)
    {
        if (!ModelState.IsValid) return BadRequest(ModelState);
        var result = await _auth.LoginAsync(req);
        return result.Success ? Ok(result) : Unauthorized(result);
    }

    [HttpGet("me")]
    public IActionResult Me() => Ok(new {
        UserId    = AuthService.GetUserId(User),
        MagasinId = AuthService.GetMagasinId(User),
        Role      = User.FindFirst(System.Security.Claims.ClaimTypes.Role)?.Value,
    });
}

// ================================================================
//  DASHBOARD
// ================================================================
[Route("api/[controller]")]
public class DashboardController : BaseApiController
{
    private readonly DatabaseService _db;
    public DashboardController(DatabaseService db) => _db = db;

    /// <summary>Statistiques complètes du tableau de bord</summary>
    [HttpGet("stats")]
    public async Task<IActionResult> GetStats()
    {
        var stats = await _db.GetDashboardStatsAsync(MagasinId);
        return Ok(new ApiResponse<object>(true, "OK", stats));
    }
}

// ================================================================
//  PRODUITS
// ================================================================
[Route("api/[controller]")]
public class ProduitsController : BaseApiController
{
    private readonly DatabaseService _db;
    public ProduitsController(DatabaseService db) => _db = db;

    [HttpGet]
    public async Task<IActionResult> GetAll([FromQuery] string? q, [FromQuery] bool alerte = false)
        => Ok(await _db.GetProduitsAsync(MagasinId, q, alerte));

    [HttpGet("{id:int}")]
    public async Task<IActionResult> GetById(int id)
    {
        var p = await _db.GetProduitByIdAsync(id, MagasinId);
        return p is null ? NotFound() : Ok(p);
    }

    [HttpPost]
    [Authorize(Roles = "admin,gerant,super_admin")]
    public async Task<IActionResult> Create([FromBody] CreateProduitRequest req)
    {
        if (!ModelState.IsValid) return BadRequest(ModelState);
        // Déléguer à DatabaseService
        var id = await CreateProduitInDb(req);
        return CreatedAtAction(nameof(GetById), new { id }, new ApiResponse<object>(true, "Produit créé", new { id }));
    }

    [HttpPut("{id:int}")]
    [Authorize(Roles = "admin,gerant,super_admin")]
    public async Task<IActionResult> Update(int id, [FromBody] UpdateProduitRequest req)
    {
        if (id != req.Id) return BadRequest("ID incohérent");
        await UpdateProduitInDb(req);
        return Ok(new ApiResponse(true, "Produit mis à jour"));
    }

    [HttpDelete("{id:int}")]
    [Authorize(Roles = "admin,super_admin")]
    public async Task<IActionResult> Delete(int id)
    {
        await SoftDeleteProduit(id, MagasinId);
        return Ok(new ApiResponse(true, "Produit supprimé"));
    }

    [HttpPost("{id:int}/correction-stock")]
    [Authorize(Roles = "admin,gerant,super_admin")]
    public async Task<IActionResult> CorrectionStock(int id, [FromBody] CorrectionStockRequest req)
    {
        if (id != req.ProduitId) return BadRequest("ID incohérent");
        await CorrigerStockInDb(req, MagasinId, UserId);
        return Ok(new ApiResponse(true, "Stock corrigé"));
    }

    // ---- Méthodes SQL directes ----
    private async Task<int> CreateProduitInDb(CreateProduitRequest r)
    {
        using var conn = new MySql.Data.MySqlClient.MySqlConnection(
            HttpContext.RequestServices.GetRequiredService<IConfiguration>().GetConnectionString("DefaultConnection"));
        conn.Open();
        using var cmd = new MySql.Data.MySqlClient.MySqlCommand(@"
            INSERT INTO produits (magasin_id,categorie_id,code_produit,nom,description,prix_achat,prix_vente,stock_actuel,stock_minimum,unite)
            VALUES (@mid,@cat,@code,@nom,@desc,@pa,@pv,@stock,@smin,@unite)", conn);
        cmd.Parameters.AddWithValue("@mid",   MagasinId);
        cmd.Parameters.AddWithValue("@cat",   (object?)r.CategorieId ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@code",  (object?)r.CodeProduit ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@nom",   r.Nom);
        cmd.Parameters.AddWithValue("@desc",  (object?)r.Description ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@pa",    r.PrixAchat);
        cmd.Parameters.AddWithValue("@pv",    r.PrixVente);
        cmd.Parameters.AddWithValue("@stock", r.StockActuel);
        cmd.Parameters.AddWithValue("@smin",  r.StockMinimum);
        cmd.Parameters.AddWithValue("@unite", r.Unite);
        await cmd.ExecuteNonQueryAsync();
        return (int)cmd.LastInsertedId;
    }

    private async Task UpdateProduitInDb(UpdateProduitRequest r)
    {
        using var conn = new MySql.Data.MySqlClient.MySqlConnection(
            HttpContext.RequestServices.GetRequiredService<IConfiguration>().GetConnectionString("DefaultConnection"));
        conn.Open();
        using var cmd = new MySql.Data.MySqlClient.MySqlCommand(@"
            UPDATE produits SET categorie_id=@cat,code_produit=@code,nom=@nom,description=@desc,
            prix_achat=@pa,prix_vente=@pv,stock_minimum=@smin,unite=@unite
            WHERE id=@id AND magasin_id=@mid", conn);
        cmd.Parameters.AddWithValue("@id",   r.Id);
        cmd.Parameters.AddWithValue("@mid",  MagasinId);
        cmd.Parameters.AddWithValue("@cat",  (object?)r.CategorieId ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@code", (object?)r.CodeProduit ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@nom",  r.Nom);
        cmd.Parameters.AddWithValue("@desc", (object?)r.Description ?? DBNull.Value);
        cmd.Parameters.AddWithValue("@pa",   r.PrixAchat);
        cmd.Parameters.AddWithValue("@pv",   r.PrixVente);
        cmd.Parameters.AddWithValue("@smin", r.StockMinimum);
        cmd.Parameters.AddWithValue("@unite",r.Unite);
        await cmd.ExecuteNonQueryAsync();
    }

    private async Task SoftDeleteProduit(int id, int magasinId)
    {
        using var conn = new MySql.Data.MySqlClient.MySqlConnection(
            HttpContext.RequestServices.GetRequiredService<IConfiguration>().GetConnectionString("DefaultConnection"));
        conn.Open();
        using var cmd = new MySql.Data.MySqlClient.MySqlCommand(
            "UPDATE produits SET actif=0 WHERE id=@id AND magasin_id=@mid", conn);
        cmd.Parameters.AddWithValue("@id", id);
        cmd.Parameters.AddWithValue("@mid", magasinId);
        await cmd.ExecuteNonQueryAsync();
    }

    private async Task CorrigerStockInDb(CorrectionStockRequest req, int magasinId, int userId)
    {
        using var conn = new MySql.Data.MySqlClient.MySqlConnection(
            HttpContext.RequestServices.GetRequiredService<IConfiguration>().GetConnectionString("DefaultConnection"));
        conn.Open();
        // Lire stock actuel
        decimal stockAvant = 0;
        using (var sel = new MySql.Data.MySqlClient.MySqlCommand(
            "SELECT stock_actuel FROM produits WHERE id=@id AND magasin_id=@mid", conn))
        {
            sel.Parameters.AddWithValue("@id", req.ProduitId);
            sel.Parameters.AddWithValue("@mid", magasinId);
            var val = await sel.ExecuteScalarAsync();
            if (val != null) stockAvant = Convert.ToDecimal(val);
        }
        // Mettre à jour
        using var upd = new MySql.Data.MySqlClient.MySqlCommand(
            "UPDATE produits SET stock_actuel=@qty WHERE id=@id AND magasin_id=@mid", conn);
        upd.Parameters.AddWithValue("@qty", req.NouvelleQuantite);
        upd.Parameters.AddWithValue("@id",  req.ProduitId);
        upd.Parameters.AddWithValue("@mid", magasinId);
        await upd.ExecuteNonQueryAsync();
        // Log mouvement
        using var mvt = new MySql.Data.MySqlClient.MySqlCommand(@"
            INSERT INTO mouvements_stock (produit_id,magasin_id,type_mouvement,quantite,stock_avant,stock_apres,utilisateur_id,notes)
            VALUES (@pid,@mid,'correction',@qty,@avant,@apres,@uid,@notes)", conn);
        mvt.Parameters.AddWithValue("@pid",  req.ProduitId);
        mvt.Parameters.AddWithValue("@mid",  magasinId);
        mvt.Parameters.AddWithValue("@qty",  Math.Abs(req.NouvelleQuantite - stockAvant));
        mvt.Parameters.AddWithValue("@avant",stockAvant);
        mvt.Parameters.AddWithValue("@apres",req.NouvelleQuantite);
        mvt.Parameters.AddWithValue("@uid",  userId);
        mvt.Parameters.AddWithValue("@notes",(object?)req.Motif ?? DBNull.Value);
        await mvt.ExecuteNonQueryAsync();
    }
}

// ================================================================
//  RAPPORTS
// ================================================================
[Route("api/[controller]")]
public class RapportsController : BaseApiController
{
    private readonly DatabaseService _db;
    private readonly PdfReportService _pdf;
    private readonly IConfiguration _config;

    public RapportsController(DatabaseService db, PdfReportService pdf, IConfiguration config)
    { _db = db; _pdf = pdf; _config = config; }

    [HttpGet("mensuel/{annee:int}/{mois:int}")]
    public async Task<IActionResult> GetMensuel(int annee, int mois)
    {
        if (mois < 1 || mois > 12) return BadRequest("Mois invalide");
        var rapport = await _db.GetRapportMensuelAsync(MagasinId, annee, mois);
        return Ok(new ApiResponse<object>(true, "OK", rapport));
    }

    [HttpGet("mensuel/{annee:int}/{mois:int}/pdf")]
    public async Task<IActionResult> GetMensuelPdf(int annee, int mois)
    {
        if (mois < 1 || mois > 12) return BadRequest("Mois invalide");
        var rapport = await _db.GetRapportMensuelAsync(MagasinId, annee, mois);
        var nomMois  = new[] { "","Janvier","Février","Mars","Avril","Mai","Juin",
                                "Juillet","Août","Septembre","Octobre","Novembre","Décembre" };
        var magasin  = User.FindFirst("magasin_nom")?.Value ?? "Poissonnerie";
        var bytes    = _pdf.GenerateRapportMensuel(rapport, magasin);
        var filename = $"Rapport_{magasin}_{nomMois[mois]}_{annee}.pdf";
        return File(bytes, "application/pdf", filename);
    }

    [HttpGet("facture/{venteId:int}/pdf")]
    public async Task<IActionResult> GetFacturePdf(int venteId)
    {
        var vente = await _db.GetVenteWithDetailsAsync(venteId, MagasinId);
        if (vente is null) return NotFound("Vente introuvable");
        var magasin = User.FindFirst("magasin_nom")?.Value ?? "Poissonnerie";
        var bytes   = _pdf.GenerateFacture(vente, magasin);
        return File(bytes, "application/pdf", $"Facture_{vente.NumeroFacture}.pdf");
    }
}

// ================================================================
//  FOURNISSEURS
// ================================================================
[Route("api/[controller]")]
[Authorize(Roles = "admin,gerant,super_admin")]
public class FournisseursController : BaseApiController
{
    private readonly DatabaseService _db;
    public FournisseursController(DatabaseService db) => _db = db;

    [HttpGet]
    public async Task<IActionResult> GetAll()
        => Ok(await _db.GetFournisseursAsync(MagasinId));
}

// ================================================================
//  UTILISATEURS
// ================================================================
[Route("api/[controller]")]
[Authorize(Roles = "admin,super_admin")]
public class UtilisateursController : BaseApiController
{
    private readonly DatabaseService _db;
    public UtilisateursController(DatabaseService db) => _db = db;

    [HttpGet]
    public async Task<IActionResult> GetAll()
        => Ok(await _db.GetUtilisateursAsync(MagasinId));
}
