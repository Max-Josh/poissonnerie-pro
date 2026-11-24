// ============================================================
//  Services/StockAlertService.cs — Alertes automatiques stock
//  Service en arrière-plan qui vérifie les alertes et envoie emails
// ============================================================
using MailKit.Net.Smtp;
using MailKit.Security;
using MimeKit;
using PoissonneriePro.Data;
using PoissonneriePro.Models;

namespace PoissonneriePro.Services;

public class StockAlertService : BackgroundService
{
    private readonly IServiceScopeFactory _scopeFactory;
    private readonly IConfiguration _config;
    private readonly ILogger<StockAlertService> _logger;

    public StockAlertService(IServiceScopeFactory scopeFactory,
        IConfiguration config, ILogger<StockAlertService> logger)
    {
        _scopeFactory = scopeFactory;
        _config = config;
        _logger = logger;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        var intervalMin = _config.GetValue<int>("StockAlert:CheckIntervalMinutes", 30);
        _logger.LogInformation("Service alertes stock démarré (intervalle : {min} min)", intervalMin);

        while (!stoppingToken.IsCancellationRequested)
        {
            try
            {
                await CheckAndSendAlertsAsync();
            }
            catch (Exception ex)
            {
                _logger.LogError(ex, "Erreur lors de la vérification des alertes stock");
            }
            await Task.Delay(TimeSpan.FromMinutes(intervalMin), stoppingToken);
        }
    }

    private async Task CheckAndSendAlertsAsync()
    {
        if (!_config.GetValue<bool>("StockAlert:EnableEmailAlerts"))
        {
            _logger.LogDebug("Alertes email désactivées");
            return;
        }

        using var scope = _scopeFactory.CreateScope();
        var db = scope.ServiceProvider.GetRequiredService<DatabaseService>();

        // Récupérer tous les magasins actifs
        var magasins = await GetMagasinsActifsAsync();
        int totalAlertes = 0;

        foreach (var magasin in magasins)
        {
            var produits = await db.GetProduitsAsync(magasin.Id, alerteOnly: true);
            if (produits.Count == 0) continue;

            totalAlertes += produits.Count;
            _logger.LogWarning("Magasin {nom} : {n} produit(s) en alerte stock", magasin.Nom, produits.Count);

            if (!string.IsNullOrEmpty(magasin.Email))
            {
                await SendAlertEmailAsync(magasin, produits);
            }
        }

        if (totalAlertes > 0)
            _logger.LogWarning("Total : {n} alerte(s) de stock détectée(s)", totalAlertes);
        else
            _logger.LogInformation("Vérification stock : aucune alerte");
    }

    private async Task<List<Magasin>> GetMagasinsActifsAsync()
    {
        // Récupérer les magasins depuis la BDD
        using var scope = _scopeFactory.CreateScope();
        var config = scope.ServiceProvider.GetRequiredService<IConfiguration>();
        var connStr = config.GetConnectionString("DefaultConnection")!;

        await using var conn = new MySql.Data.MySqlClient.MySqlConnection(connStr);
        await conn.OpenAsync();
        using var cmd = new MySql.Data.MySqlClient.MySqlCommand(
            "SELECT id, nom, email FROM magasins WHERE actif=1", conn);
        var list = new List<Magasin>();
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync())
            list.Add(new Magasin {
                Id    = r.GetInt32("id"),
                Nom   = r.GetString("nom"),
                Email = r["email"] as string,
            });
        return list;
    }

    private async Task SendAlertEmailAsync(Magasin magasin, List<Produit> produits)
    {
        try
        {
            var message = new MimeMessage();
            message.From.Add(new MailboxAddress("Poissonnerie Pro", _config["Email:From"]));
            message.To.Add(MailboxAddress.Parse(magasin.Email));
            message.Subject = $"⚠️ Alerte stock — {magasin.Nom} — {produits.Count} produit(s)";

            var body = BuildEmailBody(magasin, produits);
            message.Body = new TextPart("html") { Text = body };

            using var smtp = new SmtpClient();
            await smtp.ConnectAsync(
                _config["Email:SmtpHost"],
                _config.GetValue<int>("Email:SmtpPort", 587),
                SecureSocketOptions.StartTls);
            await smtp.AuthenticateAsync(_config["Email:From"], _config["Email:Password"]);
            await smtp.SendAsync(message);
            await smtp.DisconnectAsync(true);

            _logger.LogInformation("Email d'alerte envoyé à {email} pour {magasin}",
                magasin.Email, magasin.Nom);
        }
        catch (Exception ex)
        {
            _logger.LogError(ex, "Échec envoi email alerte pour {magasin}", magasin.Nom);
        }
    }

    private static string BuildEmailBody(Magasin magasin, List<Produit> produits)
    {
        var rows = string.Join("", produits.Select(p => $@"
            <tr>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;font-weight:600'>{p.Nom}</td>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#dc2626;font-family:monospace'>
                    {p.StockActuel:F2} {p.Unite}
                </td>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0;font-family:monospace'>
                    {p.StockMinimum:F2} {p.Unite}
                </td>
                <td style='padding:10px 14px;border-bottom:1px solid #e2e8f0'>
                    {(p.StockActuel <= 0 ? "<span style='color:#dc2626;font-weight:700'>RUPTURE</span>" :
                                           "<span style='color:#f59e0b;font-weight:700'>FAIBLE</span>")}
                </td>
            </tr>"));

        return $@"<!DOCTYPE html><html><body style='font-family:sans-serif;background:#f0f9ff;margin:0;padding:20px'>
        <div style='max-width:600px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,0.1)'>
            <div style='background:#0c4a6e;padding:24px 30px'>
                <h1 style='color:#fff;margin:0;font-size:20px'>⚠️ Alerte stock — {magasin.Nom}</h1>
                <p style='color:rgba(255,255,255,0.7);margin:6px 0 0;font-size:14px'>
                    {produits.Count} produit(s) nécessitent un réapprovisionnement urgent
                </p>
            </div>
            <div style='padding:24px 30px'>
                <table style='width:100%;border-collapse:collapse'>
                    <thead>
                        <tr style='background:#f8fafc'>
                            <th style='padding:10px 14px;text-align:left;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.5px'>Produit</th>
                            <th style='padding:10px 14px;text-align:left;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.5px'>Stock actuel</th>
                            <th style='padding:10px 14px;text-align:left;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.5px'>Seuil min.</th>
                            <th style='padding:10px 14px;text-align:left;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.5px'>Statut</th>
                        </tr>
                    </thead>
                    <tbody>{rows}</tbody>
                </table>
                <p style='margin-top:24px;padding:14px;background:#fef3c7;border-radius:8px;font-size:13px;color:#92400e'>
                    📦 Pensez à effectuer vos commandes auprès de vos fournisseurs dès que possible.
                </p>
            </div>
            <div style='padding:16px 30px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center'>
                Poissonnerie Pro — Système de gestion automatique
            </div>
        </div></body></html>";
    }
}
