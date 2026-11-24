// ============================================================
//  Controllers/ExcelController.cs — Import / Export Excel
// ============================================================
using Microsoft.AspNetCore.Authorization;
using Microsoft.AspNetCore.Mvc;
using PoissonneriePro.Services;

namespace PoissonneriePro.Controllers;

[ApiController]
[Route("api/[controller]")]
[Authorize]
public class ExcelController : BaseApiController
{
    private readonly ExcelService _excel;

    public ExcelController(ExcelService excel) => _excel = excel;

    // ================================================================
    //  EXPORTS
    // ================================================================

    /// <summary>Export complet (stock + ventes + appros + mouvements)</summary>
    [HttpGet("export/complet")]
    public async Task<IActionResult> ExportComplet(
        [FromQuery] string? debut = null,
        [FromQuery] string? fin   = null)
    {
        var d1 = debut != null ? DateTime.Parse(debut) : DateTime.Today.AddMonths(-1);
        var d2 = fin   != null ? DateTime.Parse(fin)   : DateTime.Today;

        var bytes    = await _excel.ExportCompletAsync(MagasinId, d1, d2);
        var filename = $"Export_complet_{d1:yyyyMMdd}_{d2:yyyyMMdd}.xlsx";
        return File(bytes,
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            filename);
    }

    /// <summary>Export stock uniquement</summary>
    [HttpGet("export/stock")]
    public async Task<IActionResult> ExportStock()
    {
        var bytes    = await _excel.ExportStockAsync(MagasinId);
        var filename = $"Stock_{DateTime.Today:yyyyMMdd}.xlsx";
        return File(bytes,
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            filename);
    }

    /// <summary>Export ventes sur une période</summary>
    [HttpGet("export/ventes")]
    public async Task<IActionResult> ExportVentes(
        [FromQuery] string? debut = null,
        [FromQuery] string? fin   = null)
    {
        var d1 = debut != null ? DateTime.Parse(debut) : new DateTime(DateTime.Today.Year, DateTime.Today.Month, 1);
        var d2 = fin   != null ? DateTime.Parse(fin)   : DateTime.Today;

        var bytes    = await _excel.ExportVentesAsync(MagasinId, d1, d2);
        var filename = $"Ventes_{d1:yyyyMMdd}_{d2:yyyyMMdd}.xlsx";
        return File(bytes,
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            filename);
    }

    /// <summary>Télécharger le modèle d'import</summary>
    [HttpGet("import/template")]
    public IActionResult DownloadTemplate()
    {
        var bytes = _excel.GenerateImportTemplate();
        return File(bytes,
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
            "modele_import_produits.xlsx");
    }

    // ================================================================
    //  IMPORTS
    // ================================================================

    /// <summary>Import produits depuis Excel</summary>
    [HttpPost("import/produits")]
    [Authorize(Roles = "admin,gerant,super_admin")]
    [RequestSizeLimit(10 * 1024 * 1024)] // 10 MB max
    public async Task<IActionResult> ImportProduits(IFormFile file)
    {
        if (file == null || file.Length == 0)
            return BadRequest(new { Success = false, Message = "Fichier requis" });

        var ext = Path.GetExtension(file.FileName).ToLower();
        if (ext != ".xlsx" && ext != ".xls")
            return BadRequest(new { Success = false, Message = "Format .xlsx ou .xls requis" });

        await using var stream = file.OpenReadStream();
        var result = await _excel.ImportProduitsAsync(stream, MagasinId);

        return Ok(new {
            result.Success,
            Message  = result.Success
                ? $"Import réussi : {result.Importes} produit(s) importé(s)"
                : $"Import partiel : {result.Importes} importé(s), {result.Ignores} ignoré(s)",
            result.Importes,
            result.Ignores,
            result.Erreurs,
        });
    }
}
