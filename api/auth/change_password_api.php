<?php
// ============================================================
//  api/auth/change_password.php
//  Permet à un utilisateur de changer son propre mot de passe
// ============================================================
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Méthode non autorisée', [], 405);
}

$body        = json_decode(file_get_contents('php://input'), true);
$ancien      = $body['ancien_mot_de_passe'] ?? '';
$nouveau     = $body['nouveau_mot_de_passe'] ?? '';
$confirmation= $body['confirmation']         ?? '';
$userId      = (int) $_SESSION['user_id'];

// ── Validations ───────────────────────────────────────────────
if (!$ancien || !$nouveau || !$confirmation)
    jsonResponse(false, 'Tous les champs sont obligatoires', [], 422);

if (strlen($nouveau) < 6)
    jsonResponse(false, 'Le nouveau mot de passe doit contenir au moins 6 caractères', [], 422);

if ($nouveau !== $confirmation)
    jsonResponse(false, 'Les mots de passe ne correspondent pas', [], 422);

if ($ancien === $nouveau)
    jsonResponse(false, 'Le nouveau mot de passe doit être différent de l\'ancien', [], 422);

$pdo = getPDO();

try {
    // Récupérer le hash actuel
    $stmt = $pdo->prepare("SELECT mot_de_passe FROM utilisateurs WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user)
        jsonResponse(false, 'Utilisateur introuvable', [], 404);

    // Vérifier l'ancien mot de passe
    if (!password_verify($ancien, $user['mot_de_passe']))
        jsonResponse(false, 'Ancien mot de passe incorrect', [], 401);

    // Mettre à jour + désactiver le flag must_change_password
    $stmt = $pdo->prepare("
        UPDATE utilisateurs
        SET mot_de_passe        = ?,
            must_change_password = 0,
            updated_at           = NOW()
        WHERE id = ?
    ");
    $stmt->execute([
        password_hash($nouveau, PASSWORD_DEFAULT),
        $userId,
    ]);

    // Mettre à jour la session
    $_SESSION['must_change_password'] = 0;

    jsonResponse(true, 'Mot de passe mis à jour avec succès');

} catch (Exception $e) {
    jsonResponse(false, 'Erreur serveur : ' . $e->getMessage(), [], 500);
}
