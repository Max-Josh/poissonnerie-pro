<?php
// ============================================================
//  index.php — Point d'entrée PHP (WAMP/MAMP)
// ============================================================
$dbConfig = __DIR__ . '/config/database.php';
if (!file_exists($dbConfig)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Configuration manquante : copiez config/database.example.php en config/database.php.\n";
    echo "Pour la version Cloud/Node.js (Vercel), exécutez : npm install && npm run build && npm start";
    exit;
}

require_once $dbConfig;
require_once __DIR__ . '/config/auth.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/views/dashboard.php');
} else {
    header('Location: ' . APP_URL . '/views/login.php');
}
exit;
