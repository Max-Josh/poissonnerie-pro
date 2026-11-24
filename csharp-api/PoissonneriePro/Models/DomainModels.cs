// ============================================================
//  Models/DomainModels.cs — Modèles du domaine métier
// ============================================================
namespace PoissonneriePro.Models;

// ---------- Magasin ----------
public class Magasin
{
    public int     Id           { get; set; }
    public string  CodeMagasin  { get; set; } = "";
    public string  Nom          { get; set; } = "";
    public string? Adresse      { get; set; }
    public string? Ville        { get; set; }
    public string? Telephone    { get; set; }
    public string? Email        { get; set; }
    public bool    Actif        { get; set; } = true;
    public DateTime CreatedAt   { get; set; }
}

// ---------- Utilisateur ----------
public class Utilisateur
{
    public int      Id          { get; set; }
    public int      MagasinId   { get; set; }
    public string   Nom         { get; set; } = "";
    public string?  Prenom      { get; set; }
    public string   Email       { get; set; } = "";
    public string   MotDePasse  { get; set; } = "";
    public string   Role        { get; set; } = "vendeur";
    public bool     Actif       { get; set; } = true;
    public DateTime? DernierLogin { get; set; }
    public DateTime CreatedAt   { get; set; }

    // Navigation (non mappée en BDD directement)
    public string?  MagasinNom   { get; set; }
    public string?  CodeMagasin  { get; set; }
}

// ---------- Produit ----------
public class Produit
{
    public int      Id             { get; set; }
    public int      MagasinId      { get; set; }
    public int?     CategorieId    { get; set; }
    public string?  CodeProduit    { get; set; }
    public string   Nom            { get; set; } = "";
    public string?  Description    { get; set; }
    public decimal  PrixAchat      { get; set; }
    public decimal  PrixVente      { get; set; }
    public decimal  StockActuel    { get; set; }
    public decimal  StockMinimum   { get; set; }
    public string   Unite          { get; set; } = "kg";
    public bool     Actif          { get; set; } = true;
    public DateTime UpdatedAt      { get; set; }

    // Navigation
    public string?  CategorieNom   { get; set; }
    public string?  Couleur        { get; set; }
    public bool     EnAlerte       => StockActuel <= StockMinimum;
}

// ---------- Vente ----------
public class Vente
{
    public int       Id             { get; set; }
    public int       MagasinId      { get; set; }
    public int       UtilisateurId  { get; set; }
    public string    NumeroFacture  { get; set; } = "";
    public string?   ClientNom      { get; set; }
    public string?   ClientTel      { get; set; }
    public DateTime  DateVente      { get; set; }
    public decimal   SousTotal      { get; set; }
    public decimal   Remise         { get; set; }
    public decimal   TotalTtc       { get; set; }
    public string    ModePaiement   { get; set; } = "especes";
    public string    Statut         { get; set; } = "validee";
    public string?   Notes          { get; set; }

    // Navigation
    public string?   VendeurNom     { get; set; }
    public List<VenteDetail> Details { get; set; } = new();
}

public class VenteDetail
{
    public int     Id            { get; set; }
    public int     VenteId       { get; set; }
    public int     ProduitId     { get; set; }
    public decimal Quantite      { get; set; }
    public decimal PrixUnitaire  { get; set; }
    public decimal RemiseLigne   { get; set; }
    public decimal SousTotal     { get; set; }

    // Navigation
    public string?  ProduitNom   { get; set; }
    public string?  Unite        { get; set; }
}

// ---------- Approvisionnement ----------
public class Approvisionnement
{
    public int      Id             { get; set; }
    public int      MagasinId      { get; set; }
    public int?     FournisseurId  { get; set; }
    public int      UtilisateurId  { get; set; }
    public string   NumeroBon      { get; set; } = "";
    public DateTime DateAppro      { get; set; }
    public decimal  Total          { get; set; }
    public string   Statut         { get; set; } = "recu";
    public string?  Notes          { get; set; }

    public string?  FournisseurNom { get; set; }
    public string?  AgentNom       { get; set; }
    public List<ApproDetail> Details { get; set; } = new();
}

public class ApproDetail
{
    public int     Id              { get; set; }
    public int     ApproId         { get; set; }
    public int     ProduitId       { get; set; }
    public decimal Quantite        { get; set; }
    public decimal PrixAchatUnit   { get; set; }
    public decimal SousTotal       { get; set; }
    public string? ProduitNom      { get; set; }
}

// ---------- Mouvement Stock ----------
public class MouvementStock
{
    public int      Id              { get; set; }
    public int      ProduitId       { get; set; }
    public int      MagasinId       { get; set; }
    public string   TypeMouvement   { get; set; } = "";
    public decimal  Quantite        { get; set; }
    public decimal? StockAvant      { get; set; }
    public decimal? StockApres      { get; set; }
    public int?     ReferenceId     { get; set; }
    public string?  ReferenceType   { get; set; }
    public int?     UtilisateurId   { get; set; }
    public DateTime DateMouvement   { get; set; }
    public string?  Notes           { get; set; }
    public string?  ProduitNom      { get; set; }
    public string?  Unite           { get; set; }
}

// ---------- Fournisseur ----------
public class Fournisseur
{
    public int      Id          { get; set; }
    public int      MagasinId   { get; set; }
    public string   Nom         { get; set; } = "";
    public string?  Contact     { get; set; }
    public string?  Telephone   { get; set; }
    public string?  Email       { get; set; }
    public string?  Adresse     { get; set; }
    public bool     Actif       { get; set; } = true;
    public DateTime CreatedAt   { get; set; }
}

// ---------- Stats Dashboard ----------
public class DashboardStats
{
    public decimal CaJour           { get; set; }
    public decimal CaMois           { get; set; }
    public decimal CaAnnee          { get; set; }
    public int     NbVentesJour     { get; set; }
    public int     NbProduits       { get; set; }
    public int     NbAlertes        { get; set; }
    public List<AlerteStock>      AlertesStock     { get; set; } = new();
    public List<TopProduit>       Top5Produits     { get; set; } = new();
    public List<CaParJour>        Ca30Jours        { get; set; } = new();
    public List<Vente>            DernieresVentes  { get; set; } = new();
    public List<VentesParCategorie> VentesParCategorie { get; set; } = new();
}

public record AlerteStock(int Id, string Nom, decimal StockActuel, decimal StockMinimum, string Unite);
public record TopProduit(string Nom, decimal QteTotale, decimal CaTotal);
public record CaParJour(string Jour, decimal Ca);
public record VentesParCategorie(string Categorie, decimal CaTotal, string Couleur);
