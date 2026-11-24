

<?php
// ============================================================
//  api/auth/login.php
//  Authentification — redirige vers change_password si nécessaire
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Méthode non autorisée', [], 405);
}

$body         = json_decode(file_get_contents('php://input'), true);
$magasin_id   = intval($body['magasin_id']   ?? 0);
$email        = trim($body['email']           ?? '');
$mot_de_passe = $body['mot_de_passe']         ?? '';

if (!$magasin_id || !$email || !$mot_de_passe) {
    jsonResponse(false, 'Tous les champs sont obligatoires', [], 422);
}

$pdo = getPDO();

try {
    // 1. Vérifier que le magasin existe et est actif
    $stmt = $pdo->prepare("SELECT * FROM magasins WHERE id = ? AND actif = 1");
    $stmt->execute([$magasin_id]);
    $magasin = $stmt->fetch();

    if (!$magasin) {
        jsonResponse(false, 'Magasin introuvable ou inactif', [], 404);
    }

    // 2. Vérifier l'utilisateur dans ce magasin
    $stmt = $pdo->prepare("
        SELECT u.*, m.nom AS magasin_nom, m.code_magasin
        FROM utilisateurs u
        JOIN magasins m ON m.id = u.magasin_id
        WHERE u.email = ? AND u.magasin_id = ? AND u.actif = 1
    ");
    $stmt->execute([$email, $magasin['id']]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($mot_de_passe, $user['mot_de_passe'])) {
        jsonResponse(false, 'Email ou mot de passe incorrect', [], 401);
    }

    // 3. Initialiser la session
    loginUser($user);

    // ✅ 4. Stocker le flag must_change_password en session
    $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);

    // 5. Mettre à jour le dernier login
    $pdo->prepare("UPDATE utilisateurs SET dernier_login = NOW() WHERE id = ?")
        ->execute([$user['id']]);

    // 6. Log connexion (non bloquant)
    try {
        $pdo->prepare("
            INSERT INTO connexions (utilisateur_id, magasin_id, ip_address, user_agent, statut)
            VALUES (?, ?, ?, ?, 'succes')
        ")->execute([
            $user['id'], $magasin_id,
            $_SERVER['REMOTE_ADDR']     ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);
    } catch (Exception $e) { /* non bloquant */ }

    // ✅ 7. Redirection selon must_change_password
    $redirect = ($user['must_change_password'] ?? 0)
        ? APP_URL . '/views/change_password_view.php'
        : APP_URL . '/views/dashboard.php';

    jsonResponse(true, 'Connexion réussie — ' . $magasin['nom'], [
        'redirect'             => $redirect,
        'must_change_password' => (bool)($user['must_change_password'] ?? 0),
    ]);

} catch (Exception $e) {
    jsonResponse(false, 'Erreur serveur : ' . $e->getMessage(), [], 500);
}