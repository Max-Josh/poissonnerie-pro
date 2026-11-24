<?php
// ============================================================
//  api/magasins/index.php — CRUD Magasins PROTÉGÉ
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pdo       = getPDO();
$method    = $_SERVER['REQUEST_METHOD'];
$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$role      = $_SESSION['role'] ?? '';
$magasinId = getMagasinId();

try {
    switch ($method) {

        // ── GET : liste ou détail ─────────────────────────────
        case 'GET':
            // Super admin voit tout, les autres voient leur magasin
            if ($role === 'super_admin') {
                $stmt = $pdo->query("
                    SELECT m.*,
                           COUNT(DISTINCT u.id) AS nb_utilisateurs,
                           COUNT(DISTINCT p.id) AS nb_produits
                    FROM magasins m
                    LEFT JOIN utilisateurs u ON u.magasin_id = m.id AND u.actif = 1
                    LEFT JOIN produits     p ON p.magasin_id = m.id AND p.actif = 1
                    GROUP BY m.id
                    ORDER BY m.nom ASC
                ");
            } else {
                $stmt = $pdo->prepare("
                    SELECT m.*,
                           COUNT(DISTINCT u.id) AS nb_utilisateurs,
                           COUNT(DISTINCT p.id) AS nb_produits
                    FROM magasins m
                    LEFT JOIN utilisateurs u ON u.magasin_id = m.id AND u.actif = 1
                    LEFT JOIN produits     p ON p.magasin_id = m.id AND p.actif = 1
                    WHERE m.id = ?
                    GROUP BY m.id
                ");
                $stmt->execute([$magasinId]);
            }

            jsonResponse(true, 'OK', ['magasins' => $stmt->fetchAll()]);
            break;

        // ── POST : créer un magasin ───────────────────────────
        case 'POST':
            // ✅ Seul super_admin peut créer un magasin
            if ($role !== 'super_admin') {
                logAction('CREATION', 'magasin', null, null, [
                    'raison' => 'Seul le super_admin peut créer un magasin',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : seul le super administrateur peut créer un magasin.', [], 403);
            }

            $nom = trim($body['nom'] ?? '');
            if (!$nom) jsonResponse(false, 'Le nom est obligatoire', [], 422);

            // Générer un code unique
            do {
                $code = 'MAG' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
                $check = $pdo->prepare("SELECT COUNT(*) FROM magasins WHERE code_magasin = ?");
                $check->execute([$code]);
            } while ($check->fetchColumn() > 0);

            $stmt = $pdo->prepare("
                INSERT INTO magasins
                    (nom, code_magasin, ville, responsable, telephone, email, adresse, actif, created_at)
                VALUES (?,?,?,?,?,?,?,1,NOW())
            ");
            $stmt->execute([
                $nom, $code,
                trim($body['ville']       ?? '') ?: null,
                trim($body['responsable'] ?? '') ?: null,
                trim($body['telephone']   ?? '') ?: null,
                trim($body['email']       ?? '') ?: null,
                trim($body['adresse']     ?? '') ?: null,
            ]);
            $newId = $pdo->lastInsertId();

            // ✅ Log création
            logAction('CREATION', 'magasin', $newId, "$nom ($code)", [
                'ville'       => $body['ville']       ?? null,
                'responsable' => $body['responsable'] ?? null,
            ]);

            jsonResponse(true, 'Magasin créé', [
                'id'   => $newId,
                'code' => $code,
            ], 201);
            break;

        // ── PUT : modifier un magasin ─────────────────────────
        case 'PUT':
            // ✅ Seuls admin et super_admin peuvent modifier
            if (!in_array($role, ['admin', 'super_admin'])) {
                logAction('MODIFICATION', 'magasin', intval($body['id'] ?? 0), null, [
                    'raison' => 'Rôle insuffisant',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : rôle insuffisant pour modifier un magasin.', [], 403);
            }

            $id = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ Admin ne peut modifier que son propre magasin
            if ($role === 'admin' && $id !== $magasinId) {
                logAction('MODIFICATION', 'magasin', $id, null, [
                    'raison' => 'Admin ne peut modifier que son propre magasin',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : vous ne pouvez modifier que votre propre magasin.', [], 403);
            }

            // Récupérer l'ancien état
            $check = $pdo->prepare("SELECT * FROM magasins WHERE id = ?");
            $check->execute([$id]);
            $ancien = $check->fetch();
            if (!$ancien) jsonResponse(false, 'Magasin introuvable', [], 404);

            $nom   = trim($body['nom'] ?? '');
            $actif = intval($body['actif'] ?? 1);

            // ✅ Admin ne peut pas désactiver son propre magasin
            if ($role === 'admin' && $id === $magasinId && $actif === 0) {
                logAction('MODIFICATION', 'magasin', $id, $ancien['nom'], [
                    'raison' => 'Admin ne peut pas désactiver son propre magasin',
                ], 'bloque');
                jsonResponse(false, 'Vous ne pouvez pas désactiver votre propre magasin.', [], 403);
            }

            $stmt = $pdo->prepare("
                UPDATE magasins
                SET nom         = ?, ville       = ?, responsable = ?,
                    telephone   = ?, email       = ?, adresse     = ?,
                    actif       = ?, updated_at  = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $nom,
                trim($body['ville']       ?? '') ?: null,
                trim($body['responsable'] ?? '') ?: null,
                trim($body['telephone']   ?? '') ?: null,
                trim($body['email']       ?? '') ?: null,
                trim($body['adresse']     ?? '') ?: null,
                $actif, $id,
            ]);

            // Mettre à jour la session si c'est le magasin courant
            if ($id === $magasinId) {
                $m = $pdo->prepare("SELECT nom, code_magasin FROM magasins WHERE id = ?");
                $m->execute([$id]);
                $mag = $m->fetch();
                if ($mag) {
                    $_SESSION['magasin_nom']  = $mag['nom'];
                    $_SESSION['magasin_code'] = $mag['code_magasin'];
                }
            }

            // ✅ Log modification
            logAction('MODIFICATION', 'magasin', $id, $nom, [
                'avant' => [
                    'nom'         => $ancien['nom'],
                    'ville'       => $ancien['ville'],
                    'responsable' => $ancien['responsable'],
                    'actif'       => $ancien['actif'],
                ],
                'apres' => [
                    'nom'         => $nom,
                    'ville'       => $body['ville']       ?? null,
                    'responsable' => $body['responsable'] ?? null,
                    'actif'       => $actif,
                ],
            ]);

            jsonResponse(true, 'Magasin mis à jour');
            break;

        // ── DELETE : désactiver / supprimer un magasin ────────
        case 'DELETE':
            $id = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ RÈGLE 1 : Seul super_admin peut désactiver
            if ($role !== 'super_admin') {
                logAction('SUPPRESSION', 'magasin', $id, null, [
                    'raison' => 'Seul super_admin peut désactiver un magasin',
                ], 'bloque');
                jsonResponse(false, 'Accès refusé : seul le super administrateur peut désactiver un magasin.', [], 403);
            }

            // ✅ RÈGLE 2 : Impossible de désactiver le magasin courant
            if ($id === $magasinId) {
                logAction('SUPPRESSION', 'magasin', $id, null, [
                    'raison' => 'Désactivation magasin courant interdite',
                ], 'bloque');
                jsonResponse(false, 'Impossible de désactiver le magasin sur lequel vous êtes connecté.', [], 403);
            }

            // Récupérer le magasin
            $stmt = $pdo->prepare("SELECT * FROM magasins WHERE id = ?");
            $stmt->execute([$id]);
            $magasin = $stmt->fetch();
            if (!$magasin) jsonResponse(false, 'Magasin introuvable', [], 404);

            // ✅ RÈGLE 3 : Vérifier les dépendances
            $deps = verifierDependances('magasin', $id);

            // ✅ RÈGLE 4 : Vérifier si des utilisateurs sont encore actifs
            $usersActifs = $pdo->prepare("
                SELECT COUNT(*) FROM utilisateurs WHERE magasin_id = ? AND actif = 1
            ");
            $usersActifs->execute([$id]);
            $nbUsersActifs = (int)$usersActifs->fetchColumn();

            if ($nbUsersActifs > 0) {
                logAction('SUPPRESSION', 'magasin', $id, $magasin['nom'], [
                    'raison'          => 'Utilisateurs actifs encore présents',
                    'nb_users_actifs' => $nbUsersActifs,
                ], 'bloque');
                jsonResponse(false,
                    "Impossible : {$nbUsersActifs} utilisateur(s) actif(s) dans ce magasin. " .
                    "Désactivez-les d'abord.",
                    ['nb_users_actifs' => $nbUsersActifs],
                    403
                );
            }

            // ✅ RÈGLE 5 : Suppression définitive uniquement si demandée
            $supprimer = filter_var($body['suppression_definitive'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($supprimer) {
                // Vérifier qu'il n'y a pas de ventes ou données critiques
                $nbVentes = $pdo->prepare("SELECT COUNT(*) FROM ventes WHERE magasin_id = ?");
                $nbVentes->execute([$id]);
                $nb = (int)$nbVentes->fetchColumn();

                if ($nb > 0) {
                    logAction('SUPPRESSION_DEFINITIVE', 'magasin', $id, $magasin['nom'], [
                        'raison'    => 'Ventes existantes — suppression bloquée',
                        'nb_ventes' => $nb,
                    ], 'bloque');
                    jsonResponse(false,
                        "Suppression définitive impossible : {$nb} vente(s) enregistrée(s). " .
                        "Désactivez le magasin à la place.",
                        ['nb_ventes' => $nb],
                        403
                    );
                }

                // Supprimer définitivement
                $pdo->prepare("DELETE FROM magasins WHERE id = ?")->execute([$id]);

                logAction('SUPPRESSION_DEFINITIVE', 'magasin', $id, $magasin['nom'], [
                    'ville'       => $magasin['ville'],
                    'responsable' => $magasin['responsable'],
                    'supprime_par'=> $_SESSION['nom'],
                ]);

                jsonResponse(true, 'Magasin supprimé définitivement');
            }

            // ✅ Par défaut → désactivation (soft delete)
            $pdo->prepare("UPDATE magasins SET actif = 0, updated_at = NOW() WHERE id = ?")
                ->execute([$id]);

            logAction('DESACTIVATION', 'magasin', $id, $magasin['nom'], [
                'ville'        => $magasin['ville'],
                'responsable'  => $magasin['responsable'],
                'dependances'  => $deps,
                'desactive_par'=> $_SESSION['nom'],
            ]);

            jsonResponse(true, 'Magasin désactivé');

        default:
            jsonResponse(false, 'Méthode non autorisée', [], 405);
            break;
    }

} catch (Exception $e) {
    logAction('ERREUR', 'magasin', null, null, [
        'erreur'  => $e->getMessage(),
        'methode' => $method,
    ], 'echec');
    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}