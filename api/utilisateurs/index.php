<?php
// ============================================================
//  api/utilisateurs/index.php — CRUD Utilisateurs PROTÉGÉ
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();
requireRole(['admin', 'gerant', 'super_admin']);

$pdo       = getPDO();
$method    = $_SERVER['REQUEST_METHOD'];
$role      = $_SESSION['role'] ?? '';
$userId    = (int)$_SESSION['user_id'];
$magasinId = getMagasinId();

switch ($method) {

    // ── GET : liste des utilisateurs ──────────────────────────
    case 'GET':
        try {
            // ✅ Super admin voit tous les magasins
            // Admin/Gérant voient uniquement leur magasin
            if ($role === 'super_admin') {
                $stmt = $pdo->prepare("
                    SELECT u.id, u.nom, u.prenom, u.email, u.role,
                           u.telephone, u.poste, u.actif,
                           u.dernier_login, u.created_at,
                           u.must_change_password,
                           m.nom AS magasin_nom
                    FROM utilisateurs u
                    JOIN magasins m ON m.id = u.magasin_id
                    ORDER BY m.nom, u.nom
                ");
                $stmt->execute();
            } else {
                $stmt = $pdo->prepare("
                    SELECT u.id, u.nom, u.prenom, u.email, u.role,
                           u.telephone, u.poste, u.actif,
                           u.dernier_login, u.created_at,
                           u.must_change_password,
                           m.nom AS magasin_nom
                    FROM utilisateurs u
                    JOIN magasins m ON m.id = u.magasin_id
                    WHERE u.magasin_id = ?
                    ORDER BY u.nom
                ");
                $stmt->execute([$magasinId]);
            }

            jsonResponse(true, 'OK', ['utilisateurs' => $stmt->fetchAll()]);

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── POST : créer un utilisateur ───────────────────────────
    case 'POST':
        try {
            // ✅ Gérant ne peut créer que des vendeurs
            $body   = json_decode(file_get_contents('php://input'), true);
            $nom    = trim($body['nom']     ?? '');
            $email  = trim($body['email']   ?? '');
            $mdp    = $body['mot_de_passe'] ?? '';
            $roleNew= $body['role']         ?? 'vendeur';

            if ($role === 'gerant' && !in_array($roleNew, ['vendeur'])) {
                logAction('CREATION', 'utilisateur', null, $email, [
                    'raison'      => 'Gérant ne peut créer que des vendeurs',
                    'role_tente'  => $roleNew,
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : un gérant ne peut créer que des vendeurs.', [], 403);
            }

            // ✅ Admin ne peut pas créer de super_admin
            if ($role === 'admin' && $roleNew === 'super_admin') {
                logAction('CREATION', 'utilisateur', null, $email, [
                    'raison'     => 'Admin ne peut pas créer un super_admin',
                    'role_tente' => $roleNew,
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : vous ne pouvez pas créer un super administrateur.', [], 403);
            }

            if (!$nom)            jsonResponse(false, 'Le nom est obligatoire', [], 422);
            if (!$email)          jsonResponse(false, "L'email est obligatoire", [], 422);
            if (strlen($mdp) < 6) jsonResponse(false, 'Mot de passe trop court (min 6)', [], 422);

            // Vérifier email unique
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE email = ? AND magasin_id = ?");
            $stmt->execute([$email, $magasinId]);
            if ($stmt->fetchColumn() > 0)
                jsonResponse(false, 'Cet email est déjà utilisé', [], 422);

            // ✅ must_change_password = 1 par défaut
            $stmt = $pdo->prepare("
                INSERT INTO utilisateurs
                    (magasin_id, nom, prenom, email, mot_de_passe,
                     role, telephone, poste, actif, must_change_password, created_at)
                VALUES (?,?,?,?,?,?,?,?,1,1,NOW())
            ");
            $stmt->execute([
                $magasinId, $nom,
                trim($body['prenom']    ?? '') ?: null,
                $email,
                password_hash($mdp, PASSWORD_DEFAULT),
                $roleNew,
                trim($body['telephone'] ?? '') ?: null,
                trim($body['poste']     ?? '') ?: null,
            ]);
            $newId = $pdo->lastInsertId();

            // ✅ Log création
            logAction('CREATION', 'utilisateur', $newId, "$nom ($email)", [
                'role'  => $roleNew,
                'poste' => $body['poste'] ?? null,
            ]);

            jsonResponse(true, 'Utilisateur créé', ['id' => $newId], 201);

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── PUT : modifier un utilisateur ─────────────────────────
    case 'PUT':
        try {
            $body  = json_decode(file_get_contents('php://input'), true);
            $id    = intval($body['id']    ?? 0);
            $nom   = trim($body['nom']     ?? '');
            $email = trim($body['email']   ?? '');

            if (!$id)    jsonResponse(false, 'ID manquant', [], 422);
            if (!$nom)   jsonResponse(false, 'Le nom est obligatoire', [], 422);
            if (!$email) jsonResponse(false, "L'email est obligatoire", [], 422);

            // Récupérer l'utilisateur cible
            $check = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ? AND magasin_id = ?");
            $check->execute([$id, $magasinId]);
            $cible = $check->fetch();
            if (!$cible) jsonResponse(false, 'Utilisateur introuvable', [], 404);

            // ✅ RÈGLE : Gérant ne peut modifier que les vendeurs
            if ($role === 'gerant' && $cible['role'] !== 'vendeur') {
                logAction('MODIFICATION', 'utilisateur', $id, $cible['nom'], [
                    'raison' => 'Gérant ne peut modifier que les vendeurs',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : un gérant ne peut modifier que les vendeurs.', [], 403);
            }

            // ✅ RÈGLE : Personne ne peut modifier un super_admin sauf lui-même ou un super_admin
            if ($cible['role'] === 'super_admin' && $role !== 'super_admin' && $id !== $userId) {
                logAction('MODIFICATION', 'utilisateur', $id, $cible['nom'], [
                    'raison' => 'Modification super_admin interdite',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : vous ne pouvez pas modifier un super administrateur.', [], 403);
            }

            // Vérifier email unique
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs WHERE email = ? AND magasin_id = ? AND id != ?");
            $stmt->execute([$email, $magasinId, $id]);
            if ($stmt->fetchColumn() > 0)
                jsonResponse(false, 'Cet email est déjà utilisé', [], 422);

            $actif   = isset($body['actif']) ? intval($body['actif']) : $cible['actif'];
            $roleNew = $body['role'] ?? $cible['role'];

            // ✅ RÈGLE : Admin ne peut pas promouvoir en super_admin
            if ($role === 'admin' && $roleNew === 'super_admin') {
                jsonResponse(false, 'Accès refusé : vous ne pouvez pas attribuer le rôle super administrateur.', [], 403);
            }

            if (!empty($body['mot_de_passe'])) {
                if (strlen($body['mot_de_passe']) < 6)
                    jsonResponse(false, 'Mot de passe trop court (min 6)', [], 422);

                // ✅ Changement de mdp par admin → must_change_password = 1
                $stmt = $pdo->prepare("
                    UPDATE utilisateurs
                    SET nom=?, prenom=?, email=?, mot_de_passe=?,
                        role=?, telephone=?, poste=?, actif=?,
                        must_change_password=1, updated_at=NOW()
                    WHERE id=? AND magasin_id=?
                ");
                $stmt->execute([
                    $nom,
                    trim($body['prenom']    ?? '') ?: null,
                    $email,
                    password_hash($body['mot_de_passe'], PASSWORD_DEFAULT),
                    $roleNew,
                    trim($body['telephone'] ?? '') ?: null,
                    trim($body['poste']     ?? '') ?: null,
                    $actif, $id, $magasinId,
                ]);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE utilisateurs
                    SET nom=?, prenom=?, email=?,
                        role=?, telephone=?, poste=?, actif=?,
                        updated_at=NOW()
                    WHERE id=? AND magasin_id=?
                ");
                $stmt->execute([
                    $nom,
                    trim($body['prenom']    ?? '') ?: null,
                    $email,
                    $roleNew,
                    trim($body['telephone'] ?? '') ?: null,
                    trim($body['poste']     ?? '') ?: null,
                    $actif, $id, $magasinId,
                ]);
            }

            // ✅ Log modification
            logAction('MODIFICATION', 'utilisateur', $id, "$nom ($email)", [
                'avant' => [
                    'nom'   => $cible['nom'],
                    'role'  => $cible['role'],
                    'actif' => $cible['actif'],
                ],
                'apres' => [
                    'nom'   => $nom,
                    'role'  => $roleNew,
                    'actif' => $actif,
                ],
                'mdp_change' => !empty($body['mot_de_passe']),
            ]);

            jsonResponse(true, 'Utilisateur mis à jour');

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── DELETE : désactiver un utilisateur ────────────────────
    case 'DELETE':
        try {
            $body = json_decode(file_get_contents('php://input'), true);
            $id   = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ RÈGLE 1 : Impossible de désactiver son propre compte
            if ($id === $userId) {
                logAction('DESACTIVATION', 'utilisateur', $id, null, [
                    'raison' => 'Auto-désactivation interdite',
                ], 'bloque');
                jsonResponse(false, 'Vous ne pouvez pas désactiver votre propre compte.', [], 403);
            }

            // Récupérer l'utilisateur cible
            $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ? AND magasin_id = ?");
            $stmt->execute([$id, $magasinId]);
            $cible = $stmt->fetch();
            if (!$cible) jsonResponse(false, 'Utilisateur introuvable', [], 404);

            // ✅ RÈGLE 2 : Gérant ne peut désactiver que les vendeurs
            if ($role === 'gerant' && $cible['role'] !== 'vendeur') {
                logAction('DESACTIVATION', 'utilisateur', $id, $cible['nom'], [
                    'raison' => 'Gérant ne peut désactiver que les vendeurs',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : un gérant ne peut désactiver que les vendeurs.', [], 403);
            }

            // ✅ RÈGLE 3 : Personne ne peut désactiver un super_admin
            if ($cible['role'] === 'super_admin' && $role !== 'super_admin') {
                logAction('DESACTIVATION', 'utilisateur', $id, $cible['nom'], [
                    'raison' => 'Désactivation super_admin interdite',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : vous ne pouvez pas désactiver un super administrateur.', [], 403);
            }

            // ✅ Vérifier les dépendances
            $deps = verifierDependances('utilisateur', $id);

            // ✅ RÈGLE 4 : Super Admin → suppression définitive possible
            $supprimer = filter_var($body['suppression_definitive'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($role === 'super_admin' && $supprimer) {
                if (!empty($deps)) {
                    logAction('SUPPRESSION_DEFINITIVE', 'utilisateur', $id, $cible['nom'], [
                        'raison'      => 'Dépendances bloquantes',
                        'dependances' => $deps,
                    ], 'bloque');
                    jsonResponse(false,
                        'Suppression impossible : ' . implode(', ', $deps) .
                        '. Désactivez le compte à la place.',
                        ['dependances' => $deps],
                        403
                    );
                }

                // Suppression définitive
                $pdo->prepare("DELETE FROM utilisateurs WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, $magasinId]);

                logAction('SUPPRESSION_DEFINITIVE', 'utilisateur', $id, $cible['nom'], [
                    'role'  => $cible['role'],
                    'email' => $cible['email'],
                ]);

                jsonResponse(true, 'Utilisateur supprimé définitivement');
            }

            // ✅ Par défaut → désactivation (soft delete)
            $pdo->prepare("UPDATE utilisateurs SET actif = 0, updated_at = NOW() WHERE id = ? AND magasin_id = ?")
                ->execute([$id, $magasinId]);

            logAction('DESACTIVATION', 'utilisateur', $id, $cible['nom'], [
                'role'        => $cible['role'],
                'email'       => $cible['email'],
                'dependances' => $deps,
            ]);

            jsonResponse(true, 'Utilisateur désactivé');

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    default:
        jsonResponse(false, 'Méthode non autorisée', [], 405);
        break;
}




