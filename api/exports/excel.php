<?php
// ============================================================
//  api/exports/excel.php — Export Excel via PHP (PhpSpreadsheet)
//  Installation : composer require phpoffice/phpspreadsheet
//  Fonctionne sans C# — solution 100% PHP
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

// PhpSpreadsheet doit être installé via Composer
// Si non disponible, on génère un CSV en fallback
$hasSpreadsheet = class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet');

requireLogin();

$pdo       = getPDO();
$magasinId = getMagasinId();
$type      = $_GET['type']  ?? 'stock';
$debut     = $_GET['debut'] ?? date('Y-m-01');
$fin       = $_GET['fin']   ?? date('Y-m-d');

// ---- Si PhpSpreadsheet n'est pas installé → CSV ----
if (!$hasSpreadsheet || ($_GET['format'] ?? '') === 'csv') {
    exportCSV($pdo, $magasinId, $type, $debut, $fin);
    exit;
}

// ============================================================
//  EXPORT EXCEL avec PhpSpreadsheet
// ============================================================
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

$spreadsheet = new Spreadsheet();
$spreadsheet->getProperties()
    ->setCreator('Poissonnerie Pro')
    ->setTitle("Export {$type}")
    ->setSubject("Magasin #{$magasinId}");

switch ($type) {
    case 'stock':
        buildSheetStock($spreadsheet->getActiveSheet(), $pdo, $magasinId);
        $filename = "Stock_" . date('Ymd') . ".xlsx";
        break;
    case 'ventes':
        buildSheetVentes($spreadsheet->getActiveSheet(), $pdo, $magasinId, $debut, $fin);
        $filename = "Ventes_{$debut}_{$fin}.xlsx";
        break;
    case 'complet':
        buildSheetStock($spreadsheet->getActiveSheet()->setTitle('Stock'), $pdo, $magasinId);
        $sheet2 = $spreadsheet->createSheet()->setTitle('Ventes');
        buildSheetVentes($sheet2, $pdo, $magasinId, $debut, $fin);
        $filename = "Export_complet_{$debut}_{$fin}.xlsx";
        break;
    default:
        jsonResponse(false, 'Type inconnu', [], 400);
}

$writer = new Xlsx($spreadsheet);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache');
$writer->save('php://output');
exit;

// ============================================================
//  FONCTIONS DE CONSTRUCTION
// ============================================================

function buildSheetStock($sheet, PDO $pdo, int $magasinId): void {
    $headerStyle = [
        'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0C4A6E']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
    ];
    $altStyle = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']]];
    $okStyle  = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCFCE7']]];
    $warnStyle= ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']]];
    $errStyle = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEE2E2']]];

    $sheet->setTitle('Stock actuel');
    $sheet->setCellValue('A1', '🐟 INVENTAIRE STOCK — Poissonnerie Pro');
    $sheet->mergeCells('A1:I1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0C4A6E');

    $sheet->setCellValue('A2', 'Généré le ' . date('d/m/Y H:i'));
    $sheet->mergeCells('A2:I2');

    $headers = ['Code', 'Produit', 'Catégorie', 'Unité', 'Stock actuel', 'Seuil min.', 'Prix achat', 'Prix vente', 'Statut'];
    foreach ($headers as $i => $h) {
        $sheet->setCellValueByColumnAndRow($i + 1, 4, $h);
    }
    $sheet->getStyle('A4:I4')->applyFromArray($headerStyle);
    $sheet->setAutoFilter('A4:I4');
    $sheet->freezePane('A5');

    $produits = $pdo->prepare("
        SELECT p.*, c.nom AS cat FROM produits p
        LEFT JOIN categories_produits c ON c.id=p.categorie_id
        WHERE p.magasin_id=? AND p.actif=1 ORDER BY p.nom
    ");
    $produits->execute([$magasinId]);

    $row = 5;
    foreach ($produits as $p) {
        $statut = $p['stock_actuel'] <= 0 ? 'RUPTURE' : ($p['stock_actuel'] <= $p['stock_minimum'] ? 'ALERTE' : 'OK');
        $sheet->setCellValueByColumnAndRow(1, $row, $p['code_produit'] ?? '');
        $sheet->setCellValueByColumnAndRow(2, $row, $p['nom']);
        $sheet->setCellValueByColumnAndRow(3, $row, $p['cat'] ?? '');
        $sheet->setCellValueByColumnAndRow(4, $row, $p['unite']);
        $sheet->setCellValueByColumnAndRow(5, $row, (float)$p['stock_actuel']);
        $sheet->setCellValueByColumnAndRow(6, $row, (float)$p['stock_minimum']);
        $sheet->setCellValueByColumnAndRow(7, $row, (float)$p['prix_achat']);
        $sheet->setCellValueByColumnAndRow(8, $row, (float)$p['prix_vente']);
        $sheet->setCellValueByColumnAndRow(9, $row, $statut);

        if ($row % 2 === 0) $sheet->getStyle("A{$row}:I{$row}")->applyFromArray($altStyle);
        $statusStyle = $statut === 'OK' ? $okStyle : ($statut === 'ALERTE' ? $warnStyle : $errStyle);
        $sheet->getStyle("I{$row}")->applyFromArray($statusStyle);
        $sheet->getStyle("G{$row}:H{$row}")->getNumberFormat()->setFormatCode('#,##0" FCFA"');
        $row++;
    }

    foreach (range('A', 'I') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);
    $sheet->getColumnDimension('B')->setWidth(min(40, $sheet->getColumnDimension('B')->getWidth()));
}

function buildSheetVentes($sheet, PDO $pdo, int $magasinId, string $debut, string $fin): void {
    $sheet->setTitle('Ventes');
    $sheet->setCellValue('A1', "VENTES du {$debut} au {$fin}");
    $sheet->mergeCells('A1:H1');
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('0C4A6E');

    $headers = ['N° Facture','Date','Client','Sous-total','Remise %','Total TTC','Mode paiement','Vendeur'];
    foreach ($headers as $i => $h) {
        $sheet->setCellValueByColumnAndRow($i + 1, 3, $h);
    }
    $sheet->getStyle('A3:H3')->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0C4A6E']],
    ]);
    $sheet->setAutoFilter('A3:H3');
    $sheet->freezePane('A4');

    $stmt = $pdo->prepare("
        SELECT v.*, u.nom AS vendeur_nom FROM ventes v
        JOIN utilisateurs u ON u.id=v.utilisateur_id
        WHERE v.magasin_id=? AND DATE(v.date_vente) BETWEEN ? AND ? AND v.statut='validee'
        ORDER BY v.date_vente DESC LIMIT 50000
    ");
    $stmt->execute([$magasinId, $debut, $fin]);

    $row = 4; $total = 0;
    while ($v = $stmt->fetch()) {
        $sheet->setCellValueByColumnAndRow(1, $row, $v['numero_facture']);
        $sheet->setCellValueByColumnAndRow(2, $row, $v['date_vente']);
        $sheet->getStyleByColumnAndRow(2, $row)->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
        $sheet->setCellValueByColumnAndRow(3, $row, $v['client_nom'] ?: 'Client de passage');
        $sheet->setCellValueByColumnAndRow(4, $row, (float)$v['sous_total']);
        $sheet->setCellValueByColumnAndRow(5, $row, (float)$v['remise']);
        $sheet->setCellValueByColumnAndRow(6, $row, (float)$v['total_ttc']);
        $sheet->setCellValueByColumnAndRow(7, $row, str_replace('_', ' ', $v['mode_paiement']));
        $sheet->setCellValueByColumnAndRow(8, $row, $v['vendeur_nom']);
        $sheet->getStyleByColumnAndRow(4, $row)->getNumberFormat()->setFormatCode('#,##0" FCFA"');
        $sheet->getStyleByColumnAndRow(6, $row)->getNumberFormat()->setFormatCode('#,##0" FCFA"');
        if ($row % 2 === 0)
            $sheet->getStyle("A{$row}:H{$row}")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID,'startColor' => ['rgb' => 'F8FAFC']]]);
        $total += (float)$v['total_ttc'];
        $row++;
    }
    // Total
    $sheet->setCellValueByColumnAndRow(3, $row, 'TOTAL');
    $sheet->setCellValueByColumnAndRow(6, $row, $total);
    $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
        'font' => ['bold' => true],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E0F2FE']],
    ]);
    $sheet->getStyleByColumnAndRow(6, $row)->getNumberFormat()->setFormatCode('#,##0" FCFA"');

    foreach (range('A', 'H') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);
}

// ============================================================
//  FALLBACK CSV (si PhpSpreadsheet non installé)
// ============================================================
function exportCSV(PDO $pdo, int $magasinId, string $type, string $debut, string $fin): void {
    header('Content-Type: text/csv; charset=utf-8');

    if ($type === 'stock') {
        header('Content-Disposition: attachment; filename="stock_' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8
        fputcsv($out, ['Code','Produit','Catégorie','Unité','Stock actuel','Seuil min.','Prix achat','Prix vente','Statut'], ';');
        $stmt = $pdo->prepare("
            SELECT p.*, c.nom AS cat FROM produits p
            LEFT JOIN categories_produits c ON c.id=p.categorie_id
            WHERE p.magasin_id=? AND p.actif=1 ORDER BY p.nom
        ");
        $stmt->execute([$magasinId]);
        while ($p = $stmt->fetch()) {
            $statut = $p['stock_actuel'] <= 0 ? 'RUPTURE' : ($p['stock_actuel'] <= $p['stock_minimum'] ? 'ALERTE' : 'OK');
            fputcsv($out, [$p['code_produit'] ?? '', $p['nom'], $p['cat'] ?? '', $p['unite'],
                $p['stock_actuel'], $p['stock_minimum'], $p['prix_achat'], $p['prix_vente'], $statut], ';');
        }
        fclose($out);
    } else {
        header('Content-Disposition: attachment; filename="ventes_' . $debut . '_' . $fin . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($out, ['N° Facture','Date','Client','Sous-total','Remise %','Total TTC','Mode paiement','Vendeur'], ';');
        $stmt = $pdo->prepare("
            SELECT v.*, u.nom AS vendeur_nom FROM ventes v
            JOIN utilisateurs u ON u.id=v.utilisateur_id
            WHERE v.magasin_id=? AND DATE(v.date_vente) BETWEEN ? AND ? AND v.statut='validee'
            ORDER BY v.date_vente DESC
        ");
        $stmt->execute([$magasinId, $debut, $fin]);
        while ($v = $stmt->fetch()) {
            fputcsv($out, [$v['numero_facture'], $v['date_vente'], $v['client_nom'] ?? 'Client de passage',
                $v['sous_total'], $v['remise'], $v['total_ttc'],
                str_replace('_', ' ', $v['mode_paiement']), $v['vendeur_nom']], ';');
        }
        fclose($out);
    }
}
