<?php
// ============================================================
//  api/fournisseurs/index.php — CRUD Fournisseurs PROTÉGÉ
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pdo        = getPDO();
$method     = $_SERVER['REQUEST_METHOD'];
$magasinId  = getMagasinId();
$role       = $_SESSION['role'] ?? '';

switch ($method) {

    // ── GET : liste ou détail ─────────────────────────────────
    case 'GET':
        try {
            if (!empty($_GET['id'])) {
                $stmt = $pdo->prepare("
                    SELECT f.*,
                           COUNT(DISTINCT a.id)    AS nb_commandes,
                           COALESCE(SUM(a.total),0) AS ca_total
                    FROM fournisseurs f
                    LEFT JOIN approvisionnements a
                           ON a.fournisseur_id = f.id AND a.magasin_id = ?
                    WHERE f.id = ? AND f.magasin_id = ?
                    GROUP BY f.id
                ");
                $stmt->execute([$magasinId, intval($_GET['id']), $magasinId]);
                $f = $stmt->fetch();
                if (!$f) jsonResponse(false, 'Fournisseur introuvable', [], 404);
                jsonResponse(true, 'OK', ['fournisseur' => $f]);
            }

            // Liste complète
            $stmt = $pdo->prepare("
                SELECT f.*,
                       COUNT(DISTINCT a.id)    AS nb_commandes,
                       COALESCE(SUM(a.total),0) AS ca_total
                FROM fournisseurs f
                LEFT JOIN approvisionnements a
                       ON a.fournisseur_id = f.id AND a.magasin_id = ?
                WHERE f.magasin_id = ?
                GROUP BY f.id
                ORDER BY f.nom ASC
            ");
            $stmt->execute([$magasinId, $magasinId]);
            jsonResponse(true, 'OK', ['fournisseurs' => $stmt->fetchAll()]);

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── POST : créer un fournisseur ───────────────────────────
    case 'POST':
        try {
            // ✅ Vendeur ne peut pas créer
            if ($role === 'vendeur') {
                logAction('CREATION', 'fournisseur', null, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas créer un fournisseur.', [], 403);
            }

            $body = json_decode(file_get_contents('php://input'), true);
            $nom  = trim($body['nom'] ?? '');
            if (!$nom) jsonResponse(false, 'Le nom est obligatoire', [], 422);

            $stmt = $pdo->prepare("
                INSERT INTO fournisseurs
                    (magasin_id, nom, contact, telephone, email, ville, adresse, notes, created_at)
                VALUES (?,?,?,?,?,?,?,?,NOW())
            ");
            $stmt->execute([
                $magasinId,
                $nom,
                $body['contact']   ?? null,
                $body['telephone'] ?? null,
                $body['email']     ?? null,
                $body['ville']     ?? null,
                $body['adresse']   ?? null,
                $body['notes']     ?? null,
            ]);
            $newId = $pdo->lastInsertId();

            // ✅ Log création
            logAction('CREATION', 'fournisseur', $newId, $nom, [
                'contact'   => $body['contact']   ?? null,
                'telephone' => $body['telephone'] ?? null,
                'ville'     => $body['ville']     ?? null,
            ]);

            jsonResponse(true, 'Fournisseur créé', ['id' => $newId], 201);

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── PUT : modifier un fournisseur ─────────────────────────
    case 'PUT':
        try {
            // ✅ Vendeur ne peut pas modifier
            if ($role === 'vendeur') {
                logAction('MODIFICATION', 'fournisseur', null, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas modifier un fournisseur.', [], 403);
            }

            $body = json_decode(file_get_contents('php://input'), true);
            $id   = intval($body['id'] ?? 0);
            $nom  = trim($body['nom']  ?? '');

            if (!$id)  jsonResponse(false, 'ID manquant', [], 422);
            if (!$nom) jsonResponse(false, 'Le nom est obligatoire', [], 422);

            // Récupérer l'ancien état pour le log
            $check = $pdo->prepare("SELECT * FROM fournisseurs WHERE id = ? AND magasin_id = ?");
            $check->execute([$id, $magasinId]);
            $ancien = $check->fetch();
            if (!$ancien) jsonResponse(false, 'Fournisseur introuvable', [], 404);

            $stmt = $pdo->prepare("
                UPDATE fournisseurs
                SET nom        = ?, contact    = ?, telephone  = ?,
                    email      = ?, ville      = ?, adresse    = ?,
                    notes      = ?, updated_at = NOW()
                WHERE id = ? AND magasin_id = ?
            ");
            $stmt->execute([
                $nom,
                $body['contact']   ?? null,
                $body['telephone'] ?? null,
                $body['email']     ?? null,
                $body['ville']     ?? null,
                $body['adresse']   ?? null,
                $body['notes']     ?? null,
                $id, $magasinId,
            ]);

            // ✅ Log modification avec avant/après
            logAction('MODIFICATION', 'fournisseur', $id, $nom, [
                'avant' => [
                    'nom'       => $ancien['nom'],
                    'contact'   => $ancien['contact'],
                    'telephone' => $ancien['telephone'],
                    'ville'     => $ancien['ville'],
                ],
                'apres' => [
                    'nom'       => $nom,
                    'contact'   => $body['contact']   ?? null,
                    'telephone' => $body['telephone'] ?? null,
                    'ville'     => $body['ville']     ?? null,
                ],
            ]);

            jsonResponse(true, 'Fournisseur mis à jour');

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    // ── DELETE : désactiver / supprimer un fournisseur ────────
    case 'DELETE':
        try {
            $body = json_decode(file_get_contents('php://input'), true);
            $id   = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ RÈGLE 1 : Vendeur → interdit
            if ($role === 'vendeur') {
                logAction('SUPPRESSION', 'fournisseur', $id, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas supprimer un fournisseur.', [], 403);
            }

            // Récupérer le fournisseur
            $stmt = $pdo->prepare("SELECT * FROM fournisseurs WHERE id = ? AND magasin_id = ?");
            $stmt->execute([$id, $magasinId]);
            $fournisseur = $stmt->fetch();
            if (!$fournisseur) jsonResponse(false, 'Fournisseur introuvable', [], 404);

            // ✅ Vérifier les dépendances
            $deps = verifierDependances('fournisseur', $id);

            // ✅ RÈGLE 2 : Gérant → interdit si dépendances
            if ($role === 'gerant') {
                if (!empty($deps)) {
                    logAction('SUPPRESSION', 'fournisseur', $id, $fournisseur['nom'], [
                        'raison'      => 'Dépendances existantes',
                        'dependances' => $deps,
                    ], 'bloque');
                    jsonResponse(false,
                        'Impossible : ' . implode(', ', $deps) . '. Contactez un administrateur.',
                        ['dependances' => $deps],
                        403
                    );
                }

                // Pas de dépendances → suppression autorisée
                $pdo->prepare("DELETE FROM fournisseurs WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, $magasinId]);

                logAction('SUPPRESSION', 'fournisseur', $id, $fournisseur['nom'], [
                    'ville' => $fournisseur['ville'],
                ]);

                jsonResponse(true, 'Fournisseur supprimé');
            }

            // ✅ RÈGLE 3 : Admin → peut supprimer mais averti si dépendances
            if ($role === 'admin') {
                if (!empty($deps)) {
                    logAction('SUPPRESSION', 'fournisseur', $id, $fournisseur['nom'], [
                        'raison'      => 'Dépendances existantes',
                        'dependances' => $deps,
                    ], 'bloque');
                    jsonResponse(false,
                        'Suppression impossible : ' . implode(', ', $deps) .
                        '. Les approvisionnements liés doivent être dissociés d\'abord.',
                        ['dependances' => $deps],
                        403
                    );
                }

                $pdo->prepare("DELETE FROM fournisseurs WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, $magasinId]);

                logAction('SUPPRESSION', 'fournisseur', $id, $fournisseur['nom'], [
                    'nb_commandes' => 0,
                    'ville'        => $fournisseur['ville'],
                ]);

                jsonResponse(true, 'Fournisseur supprimé');
            }

            // ✅ RÈGLE 4 : Super Admin → peut forcer la suppression même avec dépendances
            if ($role === 'super_admin') {
                $forcer = filter_var($body['forcer'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if (!empty($deps) && !$forcer) {
                    // Demander confirmation avec le flag forcer=true
                    jsonResponse(false,
                        'Ce fournisseur a des dépendances : ' . implode(', ', $deps) .
                        '. Confirmez avec forcer=true pour supprimer quand même.',
                        [
                            'dependances'       => $deps,
                            'confirmation_requise' => true,
                        ],
                        409 // Conflict
                    );
                }

                // Dissocier les approvisionnements liés
                if (!empty($deps)) {
                    $pdo->prepare("
                        UPDATE approvisionnements
                        SET fournisseur_id = NULL
                        WHERE fournisseur_id = ? AND magasin_id = ?
                    ")->execute([$id, $magasinId]);
                }

                $pdo->prepare("DELETE FROM fournisseurs WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, $magasinId]);

                logAction('SUPPRESSION_FORCEE', 'fournisseur', $id, $fournisseur['nom'], [
                    'dependances_dissociees' => $deps,
                    'ville'                 => $fournisseur['ville'],
                    'force_par'             => $_SESSION['nom'],
                ]);

                jsonResponse(true, 'Fournisseur supprimé' . (!empty($deps) ? ' — approvisionnements dissociés' : ''));
            }

            jsonResponse(false, 'Rôle non reconnu', [], 403);

        } catch (Exception $e) {
            jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
        }
        break;

    default:
        jsonResponse(false, 'Méthode non autorisée', [], 405);
        break;
}



