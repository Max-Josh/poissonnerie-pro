// ============================================================
//  Services/AuthService.cs — Authentification JWT
// ============================================================
using System.IdentityModel.Tokens.Jwt;
using System.Security.Claims;
using System.Text;
using Microsoft.IdentityModel.Tokens;
using MySql.Data.MySqlClient;
using PoissonneriePro.DTOs;
using PoissonneriePro.Models;

namespace PoissonneriePro.Services;

public class AuthService
{
    private readonly IConfiguration _config;
    private readonly string _connStr;
    private readonly ILogger<AuthService> _logger;

    public AuthService(IConfiguration config, ILogger<AuthService> logger)
    {
        _config = config;
        _logger = logger;
        _connStr = config.GetConnectionString("DefaultConnection")!;
    }

    public async Task<LoginResponse> LoginAsync(LoginRequest request)
    {
        await using var conn = new MySqlConnection(_connStr);
        await conn.OpenAsync();

        using var cmd = new MySqlCommand(@"
            SELECT u.*, m.nom AS magasin_nom, m.code_magasin, m.actif AS magasin_actif
            FROM utilisateurs u
            JOIN magasins m ON m.id = u.magasin_id
            WHERE u.email = @email
              AND m.code_magasin = @code
              AND u.actif = 1
            LIMIT 1", conn);
        cmd.Parameters.AddWithValue("@email", request.Email.Trim().ToLower());
        cmd.Parameters.AddWithValue("@code",  request.CodeMagasin.Trim().ToUpper());

        await using var reader = await cmd.ExecuteReaderAsync();
        if (!await reader.ReadAsync())
            return new LoginResponse(false, "Identifiants incorrects ou magasin introuvable", null, null);

        var user = new Utilisateur
        {
            Id          = reader.GetInt32("id"),
            MagasinId   = reader.GetInt32("magasin_id"),
            Nom         = reader.GetString("nom"),
            Prenom      = reader["prenom"] as string,
            Email       = reader.GetString("email"),
            MotDePasse  = reader.GetString("mot_de_passe"),
            Role        = reader.GetString("role"),
            MagasinNom  = reader["magasin_nom"] as string,
            CodeMagasin = reader["code_magasin"] as string,
        };
        var magasinActif = reader.GetBoolean("magasin_actif");
        await reader.CloseAsync();

        if (!magasinActif)
            return new LoginResponse(false, "Ce magasin est désactivé", null, null);

        // Vérifier le mot de passe (BCrypt)
        if (!BCryptVerify(request.MotDePasse, user.MotDePasse))
            return new LoginResponse(false, "Mot de passe incorrect", null, null);

        // Mise à jour dernier login
        using var upd = new MySqlCommand("UPDATE utilisateurs SET dernier_login=NOW() WHERE id=@id", conn);
        upd.Parameters.AddWithValue("@id", user.Id);
        await upd.ExecuteNonQueryAsync();

        var token = GenerateJwtToken(user);

        return new LoginResponse(true, "Connexion réussie", token,
            new UserInfo(user.Id, $"{user.Nom} {user.Prenom}".Trim(), user.Role,
                         user.MagasinNom!, user.CodeMagasin!, user.MagasinId));
    }

    private string GenerateJwtToken(Utilisateur user)
    {
        var key       = new SymmetricSecurityKey(Encoding.UTF8.GetBytes(_config["Jwt:Key"]!));
        var creds     = new SigningCredentials(key, SecurityAlgorithms.HmacSha256);
        var expiresH  = int.Parse(_config["Jwt:ExpiresInHours"] ?? "8");

        var claims = new[]
        {
            new Claim(ClaimTypes.NameIdentifier, user.Id.ToString()),
            new Claim(ClaimTypes.Email,          user.Email),
            new Claim(ClaimTypes.Role,           user.Role),
            new Claim("magasin_id",              user.MagasinId.ToString()),
            new Claim("magasin_nom",             user.MagasinNom ?? ""),
            new Claim("code_magasin",            user.CodeMagasin ?? ""),
        };

        var token = new JwtSecurityToken(
            issuer:    _config["Jwt:Issuer"],
            audience:  _config["Jwt:Audience"],
            claims:    claims,
            expires:   DateTime.UtcNow.AddHours(expiresH),
            signingCredentials: creds
        );
        return new JwtSecurityTokenHandler().WriteToken(token);
    }

    // BCrypt simplifié — en production utiliser BCrypt.Net-Next
    private static bool BCryptVerify(string plain, string hash)
    {
        try { return BCrypt.Net.BCrypt.Verify(plain, hash); }
        catch { return false; }
    }

    // Extraire magasin_id depuis le token
    public static int GetMagasinId(ClaimsPrincipal user)
        => int.Parse(user.FindFirstValue("magasin_id") ?? "0");

    public static int GetUserId(ClaimsPrincipal user)
        => int.Parse(user.FindFirstValue(ClaimTypes.NameIdentifier) ?? "0");
}
