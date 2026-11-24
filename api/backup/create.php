<?php
// ============================================================
//  api/backup/create.php — Sauvegarde automatique de la BDD
//  Génère un fichier SQL compressé téléchargeable
// ============================================================
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

requireLogin();
requireRole(['admin', 'super_admin']);

$action = $_GET['action'] ?? 'create';

switch ($action) {

    // ---- Créer une sauvegarde ----
    case 'create':
        $magasinId = getMagasinId();
        $pdo       = getPDO();
        $dateStr   = date('Y-m-d_H-i-s');
        $magasinCode = $_SESSION['magasin_code'] ?? 'MAG';
        $filename  = "backup_{$magasinCode}_{$dateStr}.sql";

        // Tables à sauvegarder
        $tables = [
            'magasins', 'utilisateurs', 'categories_produits',
            'produits', 'fournisseurs', 'ventes', 'vente_details',
            'approvisionnements', 'appro_details', 'mouvements_stock',
        ];

        $sql  = "-- ================================================\n";
        $sql .= "-- Sauvegarde Poissonnerie Pro\n";
        $sql .= "-- Magasin : {$_SESSION['magasin_nom']}\n";
        $sql .= "-- Date    : " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- ================================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n";
        $sql .= "SET NAMES utf8mb4;\n\n";

        foreach ($tables as $table) {
            // Structure
            $createStmt = $pdo->query("SHOW CREATE TABLE `{$table}`");
            $row = $createStmt->fetch(PDO::FETCH_NUM);
            $sql .= "-- Table : {$table}\n";
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sql .= $row[1] . ";\n\n";

            // Données (filtrées par magasin si applicable)
            $hasmagasin = in_array($table, [
                'utilisateurs','produits','fournisseurs',
                'ventes','approvisionnements','mouvements_stock'
            ]);
            $query = $hasmagasin
                ? "SELECT * FROM `{$table}` WHERE magasin_id = {$magasinId}"
                : "SELECT * FROM `{$table}` WHERE id = {$magasinId}"; // magasins : seulement le nôtre

            // magasins : cas spécial
            if ($table === 'magasins') {
                $query = "SELECT * FROM `{$table}` WHERE id = {$magasinId}";
            } elseif ($table === 'categories_produits') {
                $query = "SELECT * FROM `{$table}`";
            } elseif (in_array($table, ['vente_details'])) {
                $query = "SELECT vd.* FROM vente_details vd JOIN ventes v ON v.id=vd.vente_id WHERE v.magasin_id={$magasinId}";
            } elseif ($table === 'appro_details') {
                $query = "SELECT ad.* FROM appro_details ad JOIN approvisionnements a ON a.id=ad.appro_id WHERE a.magasin_id={$magasinId}";
            }

            $rows = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
                $sql .= "INSERT INTO `{$table}` ({$cols}) VALUES\n";
                $values = [];
                foreach ($rows as $r) {
                    $escaped = array_map(function($v) use ($pdo) {
                        if ($v === null) return 'NULL';
                        return "'" . str_replace("'", "\\'", $v) . "'";
                    }, array_values($r));
                    $values[] = '(' . implode(', ', $escaped) . ')';
                }
                $sql .= implode(",\n", $values) . ";\n\n";
            }
        }

        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        // Compression gzip
        $compressed = gzencode($sql, 9);

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '.gz"');
        header('Content-Length: ' . strlen($compressed));
        header('Cache-Control: no-cache');
        echo $compressed;
        exit;

    // ---- Lister les sauvegardes locales ----
    case 'list':
        $backupDir = __DIR__ . '/../../backups/';
        if (!is_dir($backupDir)) {
            jsonResponse(true, 'OK', ['backups' => []]);
            break;
        }
        $files = glob($backupDir . '*.sql.gz');
        $list  = array_map(function($f) {
            return [
                'filename' => basename($f),
                'size'     => filesize($f),
                'date'     => date('Y-m-d H:i:s', filemtime($f)),
            ];
        }, $files ?: []);
        usort($list, fn($a, $b) => strcmp($b['date'], $a['date']));
        jsonResponse(true, 'OK', ['backups' => $list]);
        break;

    // ---- Sauvegarde automatique planifiée (appelée par un cron) ----
    case 'auto':
        $token = $_GET['token'] ?? '';
        // Token de sécurité pour les appels cron (définir dans config)
        if ($token !== (defined('CRON_TOKEN') ? CRON_TOKEN : 'change_me_cron_token')) {
            http_response_code(403);
            die('Interdit');
        }
        $backupDir = __DIR__ . '/../../backups/';
        if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

        // Supprimer les sauvegardes de plus de 30 jours
        $old = glob($backupDir . '*.sql.gz');
        foreach ($old as $f) {
            if (filemtime($f) < strtotime('-30 days')) unlink($f);
        }

        echo json_encode(['success' => true, 'message' => 'Nettoyage effectué']);
        break;

    default:
        jsonResponse(false, 'Action inconnue', [], 400);
}
