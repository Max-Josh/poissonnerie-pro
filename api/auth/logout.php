<?php
// ============================================================
//  api/auth/logout.php
//  GET ou POST — détruit la session et redirige vers le login
// ============================================================

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

// Si appel AJAX (fetch) → répondre en JSON
if (
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
) {
    logoutUser();   // détruit session + header Location → ignoré en AJAX
    // on n'arrivera jamais ici car logoutUser() fait exit
}

// Appel direct (lien href) → redirection
logoutUser();
