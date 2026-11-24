// ============================================================
//  Services/PdfReportService.cs — Génération PDF avec QuestPDF
// ============================================================
using QuestPDF.Fluent;
using QuestPDF.Helpers;
using QuestPDF.Infrastructure;
using PoissonneriePro.Models;

namespace PoissonneriePro.Services;

public class PdfReportService
{
    public PdfReportService()
    {
        // Licence QuestPDF (gratuit pour usage communautaire)
        QuestPDF.Settings.License = LicenseType.Community;
    }

    // ---- Rapport mensuel PDF ----
    public byte[] GenerateRapportMensuel(RapportMensuel rapport, string magasinNom)
    {
        var nomMois = new[] { "", "Janvier","Février","Mars","Avril","Mai","Juin",
                               "Juillet","Août","Septembre","Octobre","Novembre","Décembre" };

        return Document.Create(container =>
        {
            container.Page(page =>
            {
                page.Size(PageSizes.A4);
                page.Margin(2, Unit.Centimetre);
                page.DefaultTextStyle(t => t.FontFamily("Arial").FontSize(10));

                // ---- EN-TÊTE ----
                page.Header().Column(col =>
                {
                    col.Item().Row(row =>
                    {
                        row.RelativeItem().Column(c =>
                        {
                            c.Item().Text($"🐟 {magasinNom}")
                                .FontSize(18).Bold().FontColor("#0c4a6e");
                            c.Item().Text("Rapport mensuel d'activité")
                                .FontSize(11).FontColor("#64748b");
                        });
                        row.ConstantItem(150).AlignRight().Column(c =>
                        {
                            c.Item().Text($"{nomMois[rapport.Mois]} {rapport.Annee}")
                                .FontSize(14).Bold().FontColor("#0ea5e9");
                            c.Item().Text($"Généré le {DateTime.Now:dd/MM/yyyy HH:mm}")
                                .FontSize(9).FontColor("#94a3b8");
                        });
                    });
                    col.Item().PaddingTop(8).LineHorizontal(1).LineColor("#0ea5e9");
                });

                // ---- CONTENU ----
                page.Content().PaddingTop(16).Column(col =>
                {
                    // KPIs
                    col.Item().Row(row =>
                    {
                        KpiBox(row, "Chiffre d'affaires", FormatFcfa(rapport.CaTotal), "#0c4a6e");
                        KpiBox(row, "Nb de ventes",       rapport.NbVentes.ToString(), "#0ea5e9");
                        KpiBox(row, "Coût approvisionnements", FormatFcfa(rapport.CoutAppros), "#f97316");
                        KpiBox(row, "Bénéfice estimé",    FormatFcfa(rapport.BeneficeEstime),
                            rapport.BeneficeEstime >= 0 ? "#22c55e" : "#ef4444");
                    });

                    col.Item().PaddingTop(20).Text("Top 10 produits vendus")
                        .FontSize(13).Bold().FontColor("#0c4a6e");

                    // Tableau top produits
                    col.Item().PaddingTop(8).Table(table =>
                    {
                        table.ColumnsDefinition(c =>
                        {
                            c.ConstantColumn(25);
                            c.RelativeColumn(3);
                            c.RelativeColumn(2);
                            c.RelativeColumn(2);
                        });

                        // Header
                        TableHeader(table, "#", "Produit", "Qté vendue", "CA Total");

                        for (int i = 0; i < rapport.TopProduits.Count; i++)
                        {
                            var p = rapport.TopProduits[i];
                            var bg = i % 2 == 0 ? "#f8fafc" : "#ffffff";
                            TableRow(table, bg,
                                (i + 1).ToString(),
                                p.Nom,
                                $"{p.QteTotale:F2} {p.Unite}",
                                FormatFcfa(p.CaTotal));
                        }
                    });

                    col.Item().PaddingTop(20).Text("Activité quotidienne")
                        .FontSize(13).Bold().FontColor("#0c4a6e");

                    col.Item().PaddingTop(8).Table(table =>
                    {
                        table.ColumnsDefinition(c =>
                        {
                            c.RelativeColumn(2);
                            c.RelativeColumn(1);
                            c.RelativeColumn(2);
                        });
                        TableHeader(table, "Date", "Nb ventes", "CA journalier");
                        for (int i = 0; i < rapport.VentesParJour.Count; i++)
                        {
                            var j = rapport.VentesParJour[i];
                            var bg = i % 2 == 0 ? "#f8fafc" : "#ffffff";
                            TableRow(table, bg,
                                DateTime.Parse(j.Jour).ToString("dd/MM/yyyy"),
                                j.NbVentes.ToString(),
                                FormatFcfa(j.Ca));
                        }
                    });
                });

                // ---- PIED DE PAGE ----
                page.Footer().AlignCenter().Text(t =>
                {
                    t.Span("Poissonnerie Pro ").FontColor("#94a3b8");
                    t.Span("• Page ").FontColor("#94a3b8");
                    t.CurrentPageNumber().FontColor("#94a3b8");
                    t.Span(" / ").FontColor("#94a3b8");
                    t.TotalPages().FontColor("#94a3b8");
                });
            });
        }).GeneratePdf();
    }

    // ---- Facture PDF ----
    public byte[] GenerateFacture(Vente vente, string magasinNom, string? magasinAdresse = null)
    {
        return Document.Create(container =>
        {
            container.Page(page =>
            {
                page.Size(PageSizes.A5);
                page.Margin(1.5f, Unit.Centimetre);
                page.DefaultTextStyle(t => t.FontFamily("Arial").FontSize(10));

                page.Content().Column(col =>
                {
                    // En-tête
                    col.Item().Row(row =>
                    {
                        row.RelativeItem().Column(c =>
                        {
                            c.Item().Text($"🐟 {magasinNom}").FontSize(16).Bold().FontColor("#0c4a6e");
                            if (!string.IsNullOrEmpty(magasinAdresse))
                                c.Item().Text(magasinAdresse).FontSize(9).FontColor("#64748b");
                        });
                        row.ConstantItem(130).AlignRight().Column(c =>
                        {
                            c.Item().Background("#0c4a6e").Padding(8).Column(inner =>
                            {
                                inner.Item().Text("FACTURE").FontSize(11).Bold().FontColor("#ffffff").AlignCenter();
                                inner.Item().Text(vente.NumeroFacture).FontSize(9).FontColor("#7dd3fc").AlignCenter();
                            });
                            c.Item().Text(vente.DateVente.ToString("dd/MM/yyyy HH:mm"))
                                .FontSize(9).FontColor("#64748b").AlignRight();
                        });
                    });

                    col.Item().PaddingVertical(10).LineHorizontal(0.5f).LineColor("#e2e8f0");

                    // Infos client
                    if (!string.IsNullOrEmpty(vente.ClientNom))
                    {
                        col.Item().Row(row =>
                        {
                            row.RelativeItem().Column(c =>
                            {
                                c.Item().Text("Client").FontSize(9).FontColor("#94a3b8").Bold();
                                c.Item().Text(vente.ClientNom).FontSize(10);
                                if (!string.IsNullOrEmpty(vente.ClientTel))
                                    c.Item().Text(vente.ClientTel).FontSize(9).FontColor("#64748b");
                            });
                            row.RelativeItem().AlignRight().Column(c =>
                            {
                                c.Item().Text("Vendeur").FontSize(9).FontColor("#94a3b8").Bold();
                                c.Item().Text(vente.VendeurNom ?? "").FontSize(10);
                            });
                        });
                        col.Item().PaddingVertical(8).LineHorizontal(0.5f).LineColor("#e2e8f0");
                    }

                    // Tableau articles
                    col.Item().Table(table =>
                    {
                        table.ColumnsDefinition(c =>
                        {
                            c.RelativeColumn(3);
                            c.RelativeColumn(1);
                            c.RelativeColumn(2);
                            c.RelativeColumn(2);
                        });
                        TableHeader(table, "Produit", "Qté", "Prix unit.", "Sous-total");
                        foreach (var d in vente.Details)
                        {
                            TableRow(table, "#ffffff",
                                d.ProduitNom ?? "",
                                $"{d.Quantite:F2} {d.Unite}",
                                $"{d.PrixUnitaire:N0} FCFA",
                                $"{d.SousTotal:N0} FCFA");
                        }
                    });

                    // Totaux
                    col.Item().PaddingTop(12).AlignRight().Column(c =>
                    {
                        c.Item().Row(r =>
                        {
                            r.RelativeItem().Text("Sous-total").FontColor("#64748b");
                            r.ConstantItem(120).AlignRight().Text($"{vente.SousTotal:N0} FCFA");
                        });
                        if (vente.Remise > 0)
                            c.Item().Row(r =>
                            {
                                r.RelativeItem().Text($"Remise ({vente.Remise:F0}%)").FontColor("#dc2626");
                                r.ConstantItem(120).AlignRight()
                                    .Text($"-{vente.SousTotal * vente.Remise / 100:N0} FCFA").FontColor("#dc2626");
                            });
                        c.Item().LineHorizontal(1).LineColor("#0c4a6e");
                        c.Item().Row(r =>
                        {
                            r.RelativeItem().Text("TOTAL TTC").Bold().FontSize(13).FontColor("#0c4a6e");
                            r.ConstantItem(120).AlignRight()
                                .Text($"{vente.TotalTtc:N0} FCFA").Bold().FontSize(13).FontColor("#0c4a6e");
                        });
                        c.Item().PaddingTop(6).Text($"Paiement : {vente.ModePaiement.Replace("_", " ").ToUpper()}")
                            .FontSize(9).FontColor("#64748b");
                    });

                    col.Item().PaddingTop(20).AlignCenter()
                        .Text("Merci de votre achat !").FontColor("#94a3b8").FontSize(9);
                });
            });
        }).GeneratePdf();
    }

    // ---- Helpers ----
    private static string FormatFcfa(decimal v) => $"{v:N0} FCFA";

    private static void KpiBox(RowDescriptor row, string label, string value, string color)
    {
        row.RelativeItem().Border(0.5f).BorderColor("#e2e8f0").Padding(12).Column(c =>
        {
            c.Item().Text(label).FontSize(9).FontColor("#64748b");
            c.Item().Text(value).FontSize(14).Bold().FontColor(color);
        });
    }

    private static void TableHeader(TableDescriptor table, params string[] headers)
    {
        foreach (var h in headers)
            table.Header(hdr => hdr.Cell().Background("#0c4a6e").Padding(8)
                .Text(h).FontColor("#ffffff").Bold().FontSize(10));
    }

    private static void TableRow(TableDescriptor table, string bg, params string[] cells)
    {
        foreach (var cell in cells)
            table.Cell().Background(bg).BorderBottom(0.5f).BorderColor("#e2e8f0").Padding(8).Text(cell);
    }
}
