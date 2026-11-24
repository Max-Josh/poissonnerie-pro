// ============================================================
//  Services/KpisBroadcastService.cs
//  Diffuse les KPIs du dashboard toutes les 30 secondes
//  à tous les clients sur la page tableau de bord
// ============================================================
using PoissonneriePro.Data;

namespace PoissonneriePro.Services;

public class KpisBroadcastService : BackgroundService
{
    private readonly IServiceScopeFactory _scopeFactory;
    private readonly ILogger<KpisBroadcastService> _logger;
    private readonly ConnectionTracker _tracker;

    public KpisBroadcastService(
        IServiceScopeFactory scopeFactory,
        ILogger<KpisBroadcastService> logger,
        ConnectionTracker tracker)
    {
        _scopeFactory = scopeFactory;
        _logger       = logger;
        _tracker      = tracker;
    }

    protected override async Task ExecuteAsync(CancellationToken stoppingToken)
    {
        _logger.LogInformation("KpisBroadcastService démarré (intervalle 30s)");

        // Attendre que l'app soit prête
        await Task.Delay(TimeSpan.FromSeconds(10), stoppingToken);

        while (!stoppingToken.IsCancellationRequested)
        {
            try { await BroadcastAllMagasinsAsync(); }
            catch (Exception ex) { _logger.LogError(ex, "Erreur KPI broadcast"); }

            await Task.Delay(TimeSpan.FromSeconds(30), stoppingToken);
        }
    }

    private async Task BroadcastAllMagasinsAsync()
    {
        // Obtenir les magasins qui ont des clients connectés
        using var scope    = _scopeFactory.CreateScope();
        var db             = scope.ServiceProvider.GetRequiredService<DatabaseService>();
        var notifier       = scope.ServiceProvider.GetRequiredService<SignalRNotifier>();
        var connStr        = scope.ServiceProvider.GetRequiredService<IConfiguration>()
                                .GetConnectionString("DefaultConnection")!;

        // Récupérer les magasins actifs depuis la BDD
        var magasins = await GetActiveMagasinIdsAsync(connStr);

        foreach (var magasinId in magasins)
        {
            // Inutile de calculer si personne n'est connecté
            if (_tracker.GetConnectionCount(magasinId) == 0) continue;

            var stats = await db.GetDashboardStatsAsync(magasinId);
            await notifier.NotifyKpisUpdate(magasinId, new {
                CaJour        = stats.CaJour,
                CaMois        = stats.CaMois,
                NbVentesJour  = stats.NbVentesJour,
                NbAlertes     = stats.NbAlertes,
                Timestamp     = DateTime.Now,
            });
        }
    }

    private static async Task<List<int>> GetActiveMagasinIdsAsync(string connStr)
    {
        await using var conn = new MySql.Data.MySqlClient.MySqlConnection(connStr);
        await conn.OpenAsync();
        using var cmd = new MySql.Data.MySqlClient.MySqlCommand(
            "SELECT id FROM magasins WHERE actif=1", conn);
        var ids = new List<int>();
        using var r = await cmd.ExecuteReaderAsync();
        while (await r.ReadAsync()) ids.Add(r.GetInt32(0));
        return ids;
    }
}
