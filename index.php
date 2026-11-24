<?php

header('Content-Type: application/json');
//require_once __DIR__ . '/../../config/database.php';
//require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
requireLogin();

$method = $_SERVER['REQUEST_METHOD'];
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

try {
    switch ($method) {

        // ============================================================
        // GET — Liste des utilisateurs du magasin
        // ============================================================
        case 'GET':
            $stmt = $pdo->prepare("
                SELECT id, nom, prenom, email, role, actif, dernier_login
                FROM utilisateurs
                WHERE magasin_id = ?
                ORDER BY nom ASC
            ");
            $stmt->execute([$_SESSION['magasin_id']]);
            $utilisateurs = $stmt->fetchAll();

            echo json_encode([
                'success' => true,
                'data'    => ['utilisateurs' => $utilisateurs]
            ]);
            break;

        // ============================================================
        // POST — Créer un nouvel utilisateur
        // ============================================================
        case 'POST':
            // Vérification des champs obligatoires
            $nom          = trim($body['nom'] ?? '');
            $prenom       = trim($body['prenom'] ?? '');
            $email        = trim($body['email'] ?? '');
            $role         = $body['role'] ?? 'vendeur';
            $mot_de_passe = $body['mot_de_passe'] ?? '';

            if (!$nom || !$email || !$mot_de_passe) {
                echo json_encode(['success' => false, 'message' => 'Nom, email et mot de passe sont obligatoires']);
                exit;
            }

            if (strlen($mot_de_passe) < 6) {
                echo json_encode(['success' => false, 'message' => 'Le mot de passe doit faire au moins 6 caractères']);
                exit;
            }

            // Vérifier que l'email n'existe pas déjà dans ce magasin
            $check = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = ? AND magasin_id = ?");
            $check->execute([$email, $_SESSION['id']]);
            if ($check->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Cet email est déjà utilisé dans ce magasin']);
                exit;
            }

            // Insertion
            $stmt = $pdo->prepare("
                INSERT INTO utilisateurs (magasin_id, nom, prenom, email, mot_de_passe, role, actif, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ");
            $stmt->execute([
                $_SESSION['magasin_id'],
                $nom,
                $prenom,
                $email,
                password_hash($mot_de_passe, PASSWORD_DEFAULT),
                $role
            ]);

            echo json_encode([
                'success' => true,
                'message' => 'Utilisateur créé avec succès',
                'data'    => ['id' => $pdo->lastInsertId()]
            ]);
            break;

        // ============================================================
        // PUT — Modifier un utilisateur existant
        // ============================================================
        case 'PUT':
            $id     = intval($body['id'] ?? 0);
            $nom    = trim($body['nom'] ?? '');
            $prenom = trim($body['prenom'] ?? '');
            $email  = trim($body['email'] ?? '');
            $role   = $body['role'] ?? 'vendeur';
            $actif  = intval($body['actif'] ?? 1);
            $mot_de_passe = $body['mot_de_passe'] ?? '';

            if (!$id || !$nom || !$email) {
                echo json_encode(['success' => false, 'message' => 'Données incomplètes']);
                exit;
            }

            // Vérifier que l'utilisateur appartient bien à ce magasin
            $check = $pdo->prepare("SELECT id FROM utilisateurs WHERE id = ? AND magasin_id = ?");
            $check->execute([$id, $_SESSION['magasin_id']]);
            if (!$check->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Utilisateur introuvable']);
                exit;
            }

            // Mise à jour avec ou sans mot de passe
            if ($mot_de_passe && strlen($mot_de_passe) >= 6) {
                $stmt = $pdo->prepare("
                    UPDATE utilisateurs
                    SET nom = ?, prenom = ?, email = ?, role = ?, actif = ?, mot_de_passe = ?
                    WHERE id = ? AND magasin_id = ?
                ");
                $stmt->execute([
                    $nom, $prenom, $email, $role, $actif,
                    password_hash($mot_de_passe, PASSWORD_DEFAULT),
                    $id, $_SESSION['magasin_id']
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE utilisateurs
                    SET nom = ?, prenom = ?, email = ?, role = ?, actif = ?
                    WHERE id = ? AND magasin_id = ?
                ");
                $stmt->execute([$nom, $prenom, $email, $role, $actif, $id, $_SESSION['magasin_id']]);
            }

            echo json_encode([
                'success' => true,
                'message' => 'Utilisateur mis à jour avec succès'
            ]);
            break;

        // ============================================================
        // DELETE — Désactiver un utilisateur
        // ============================================================
        case 'DELETE':
            $id = intval($body['id'] ?? 0);

            if (!$id) {
                echo json_encode(['success' => false, 'message' => 'ID manquant']);
                exit;
            }

            // Empêcher de se désactiver soi-même
            if ($id === intval($_SESSION['user_id'])) {
                echo json_encode(['success' => false, 'message' => 'Vous ne pouvez pas vous désactiver vous-même']);
                exit;
            }

            $stmt = $pdo->prepare("
                UPDATE utilisateurs SET actif = 0
                WHERE id = ? AND magasin_id = ?
            ");
            $stmt->execute([$id, $_SESSION['magasin_id']]);

            echo json_encode([
                'success' => true,
                'message' => 'Utilisateur désactivé avec succès'
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erreur serveur : ' . $e->getMessage()]);
}
