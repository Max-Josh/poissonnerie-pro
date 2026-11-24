// ============================================================
//  Hubs/PoissonnerieHub.cs — Hub SignalR temps réel
//  Diffuse les mises à jour de stock, ventes et alertes
//  en temps réel vers tous les clients connectés du magasin
// ============================================================
using Microsoft.AspNetCore.Authorization;
using Microsoft.AspNetCore.SignalR;
using PoissonneriePro.Services;

namespace PoissonneriePro.Hubs;

[Authorize]
public class PoissonnerieHub : Hub
{
    private readonly ILogger<PoissonnerieHub> _logger;
    private readonly ConnectionTracker _tracker;

    public PoissonnerieHub(ILogger<PoissonnerieHub> logger, ConnectionTracker tracker)
    {
        _logger = logger;
        _tracker = tracker;
    }

    // ---- Connexion ----
    public override async Task OnConnectedAsync()
    {
        var magasinId = AuthService.GetMagasinId(Context.User!);
        var userId    = AuthService.GetUserId(Context.User!);
        var group     = $"magasin_{magasinId}";

        await Groups.AddToGroupAsync(Context.ConnectionId, group);
        _tracker.AddConnection(Context.ConnectionId, magasinId, userId);

        _logger.LogInformation("Client connecté : {connId} → groupe {group}", Context.ConnectionId, group);

        // Notifier le reste du groupe
        await Clients.OthersInGroup(group).SendAsync("UserConnected", new {
            UserId    = userId,
            ConnectedAt = DateTime.Now,
            TotalUsers  = _tracker.GetConnectionCount(magasinId),
        });

        await base.OnConnectedAsync();
    }

    // ---- Déconnexion ----
    public override async Task OnDisconnectedAsync(Exception? exception)
    {
        var magasinId = AuthService.GetMagasinId(Context.User!);
        var group     = $"magasin_{magasinId}";

        _tracker.RemoveConnection(Context.ConnectionId);
        await Groups.RemoveFromGroupAsync(Context.ConnectionId, group);

        await Clients.Group(group).SendAsync("UserDisconnected", new {
            TotalUsers = _tracker.GetConnectionCount(magasinId),
        });

        await base.OnDisconnectedAsync(exception);
    }

    // ---- Rejoindre le tableau de bord (pour les notifications ciblées) ----
    public async Task JoinDashboard()
    {
        var magasinId = AuthService.GetMagasinId(Context.User!);
        await Groups.AddToGroupAsync(Context.ConnectionId, $"dashboard_{magasinId}");
    }

    // ---- Ping / Heartbeat ----
    public Task Ping() => Clients.Caller.SendAsync("Pong", DateTime.UtcNow);
}

// ============================================================
//  Services/SignalRNotifier.cs — Service d'envoi de notifications
// ============================================================
namespace PoissonneriePro.Services;

/// <summary>
/// Service injectable pour envoyer des notifications temps réel
/// depuis n'importe quel autre service (VenteService, StockAlertService…)
/// </summary>
public class SignalRNotifier
{
    private readonly IHubContext<PoissonneriePro.Hubs.PoissonnerieHub> _hub;
    private readonly ILogger<SignalRNotifier> _logger;

    public SignalRNotifier(
        IHubContext<PoissonneriePro.Hubs.PoissonnerieHub> hub,
        ILogger<SignalRNotifier> logger)
    {
        _hub = hub;
        _logger = logger;
    }

    /// <summary>Diffuse une nouvelle vente à tous les clients du magasin</summary>
    public async Task NotifyNouvelleVente(int magasinId, object venteData)
    {
        await _hub.Clients.Group($"magasin_{magasinId}")
            .SendAsync("NouvelleVente", venteData);
        _logger.LogDebug("NouvelleVente diffusée → magasin {id}", magasinId);
    }

    /// <summary>Diffuse une mise à jour de stock</summary>
    public async Task NotifyStockMisAJour(int magasinId, int produitId, decimal nouveauStock, string produitNom)
    {
        await _hub.Clients.Group($"magasin_{magasinId}")
            .SendAsync("StockMisAJour", new {
                ProduitId   = produitId,
                ProduitNom  = produitNom,
                NouveauStock= nouveauStock,
                Timestamp   = DateTime.Now,
            });
    }

    /// <summary>Envoie une alerte de stock faible</summary>
    public async Task NotifyAlerteStock(int magasinId, object alerte)
    {
        await _hub.Clients.Group($"magasin_{magasinId}")
            .SendAsync("AlerteStock", alerte);
    }

    /// <summary>Diffuse une mise à jour des KPIs du dashboard</summary>
    public async Task NotifyKpisUpdate(int magasinId, object kpis)
    {
        await _hub.Clients.Group($"dashboard_{magasinId}")
            .SendAsync("KpisUpdate", kpis);
    }

    /// <summary>Notification générique (toast)</summary>
    public async Task NotifyToast(int magasinId, string type, string message)
    {
        // type : "success" | "warning" | "error" | "info"
        await _hub.Clients.Group($"magasin_{magasinId}")
            .SendAsync("Toast", new { Type = type, Message = message, At = DateTime.Now });
    }
}

// ============================================================
//  Services/ConnectionTracker.cs — Suivi des connexions actives
// ============================================================
namespace PoissonneriePro.Services;

public class ConnectionTracker
{
    private readonly Dictionary<string, (int MagasinId, int UserId)> _connections = new();
    private readonly object _lock = new();

    public void AddConnection(string connId, int magasinId, int userId)
    {
        lock (_lock) _connections[connId] = (magasinId, userId);
    }

    public void RemoveConnection(string connId)
    {
        lock (_lock) _connections.Remove(connId);
    }

    public int GetConnectionCount(int magasinId)
    {
        lock (_lock) return _connections.Values.Count(c => c.MagasinId == magasinId);
    }

    public IEnumerable<int> GetConnectedUsers(int magasinId)
    {
        lock (_lock) return _connections.Values
            .Where(c => c.MagasinId == magasinId)
            .Select(c => c.UserId)
            .Distinct()
            .ToList();
    }
}
