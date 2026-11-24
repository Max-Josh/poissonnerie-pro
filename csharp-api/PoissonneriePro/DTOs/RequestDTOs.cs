// ============================================================
//  DTOs/RequestDTOs.cs — Objets de transfert de données
// ============================================================
using System.ComponentModel.DataAnnotations;

namespace PoissonneriePro.DTOs;

// ---- Auth ----
public record LoginRequest(
    [Required] string CodeMagasin,
    [Required][EmailAddress] string Email,
    [Required] string MotDePasse
);

public record LoginResponse(
    bool Success,
    string Message,
    string? Token,
    UserInfo? User
);

public record UserInfo(
    int Id,
    string NomComplet,
    string Role,
    string MagasinNom,
    string CodeMagasin,
    int MagasinId
);

// ---- Produit ----
public record CreateProduitRequest(
    [Required][MaxLength(150)] string Nom,
    int? CategorieId,
    string? CodeProduit,
    string? Description,
    decimal PrixAchat,
    [Required] decimal PrixVente,
    decimal StockActuel,
    decimal StockMinimum,
    string Unite = "kg"
);

public record UpdateProduitRequest(
    [Required] int Id,
    [Required] string Nom,
    int? CategorieId,
    string? CodeProduit,
    string? Description,
    decimal PrixAchat,
    [Required] decimal PrixVente,
    decimal StockMinimum,
    string Unite = "kg"
);

// ---- Vente ----
public record CreateVenteRequest(
    [Required][MinLength(1)] List<ArticleVente> Articles,
    string? ClientNom,
    string? ClientTel,
    string ModePaiement = "especes",
    decimal Remise = 0,
    string? Notes = null
);

public record ArticleVente(
    [Required] int ProduitId,
    [Required][Range(0.001, double.MaxValue)] decimal Quantite,
    [Required] decimal PrixUnitaire
);

// ---- Approvisionnement ----
public record CreateApproRequest(
    [Required][MinLength(1)] List<ArticleAppro> Articles,
    int? FournisseurId,
    string? Notes = null
);

public record ArticleAppro(
    [Required] int ProduitId,
    [Required][Range(0.001, double.MaxValue)] decimal Quantite,
    [Required] decimal PrixAchatUnit
);

// ---- Utilisateur ----
public record CreateUtilisateurRequest(
    [Required] string Nom,
    string? Prenom,
    [Required][EmailAddress] string Email,
    [Required][MinLength(6)] string MotDePasse,
    string Role = "vendeur"
);

public record UpdateUtilisateurRequest(
    [Required] int Id,
    [Required] string Nom,
    string? Prenom,
    [Required] string Email,
    string Role,
    bool Actif
);

// ---- Fournisseur ----
public record CreateFournisseurRequest(
    [Required] string Nom,
    string? Contact,
    string? Telephone,
    string? Email,
    string? Adresse
);

// ---- Stock correction ----
public record CorrectionStockRequest(
    [Required] int ProduitId,
    [Required] decimal NouvelleQuantite,
    string? Motif
);

// ---- Réponse générique ----
public record ApiResponse<T>(bool Success, string Message, T? Data = default);
public record ApiResponse(bool Success, string Message);
