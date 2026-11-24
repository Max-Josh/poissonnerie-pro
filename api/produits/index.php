<?php
// ============================================================
//  api/produits/index.php — CRUD produits PROTÉGÉ
// ============================================================
header('Content-Type: application/json');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
requireLogin();

$pdo    = getPDO();
$method = $_SERVER['REQUEST_METHOD'];
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

try {
    switch ($method) {

        // ── GET : liste des produits ──────────────────────────
        case 'GET':
            $q      = trim($_GET['q'] ?? '');
            $params = [getMagasinId()];
            $where  = 'p.magasin_id = ?';

            if ($q) {
                $where   .= ' AND (p.nom LIKE ? OR p.code_produit LIKE ?)';
                $params[] = "%$q%";
                $params[] = "%$q%";
            }

            $stmt = $pdo->prepare("
                SELECT p.*,
                       c.nom     AS categorie_nom,
                       c.couleur AS couleur
                FROM   produits p
                LEFT JOIN categories_produits c ON c.id = p.categorie_id
                WHERE  $where AND p.actif = 1
                ORDER  BY p.nom ASC
            ");
            $stmt->execute($params);
            jsonResponse(true, 'OK', ['produits' => $stmt->fetchAll()]);

        // ── POST : créer un produit ───────────────────────────
        case 'POST':
            // ✅ Seuls admin et super_admin peuvent créer
            if (!in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'gerant'])) {
                logAction('CREATION', 'produit', null, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : rôle insuffisant pour créer un produit.', [], 403);
            }

            $nom        = trim($body['nom'] ?? '');
            $prix_vente = floatval($body['prix_vente'] ?? 0);

            if (!$nom || $prix_vente <= 0)
                jsonResponse(false, 'Nom et prix de vente obligatoires', [], 422);

            $stmt = $pdo->prepare("
                INSERT INTO produits
                    (magasin_id, categorie_id, nom, code_produit, description,
                     unite, prix_achat, prix_vente, stock_actuel, stock_minimum, actif)
                VALUES (?,?,?,?,?,?,?,?,?,?,1)
            ");
            $stmt->execute([
                getMagasinId(),
                intval($body['categorie_id'] ?? 0) ?: null,
                $nom,
                trim($body['code_produit'] ?? '') ?: null,
                trim($body['description']  ?? '') ?: null,
                $body['unite']                    ?? 'kg',
                floatval($body['prix_achat']      ?? 0),
                $prix_vente,
                floatval($body['stock_actuel']    ?? 0),
                floatval($body['stock_minimum']   ?? 0),
            ]);
            $newId = $pdo->lastInsertId();

            // ✅ Log création
            logAction('CREATION', 'produit', $newId, $nom, [
                'prix_vente'  => $prix_vente,
                'prix_achat'  => floatval($body['prix_achat'] ?? 0),
                'stock'       => floatval($body['stock_actuel'] ?? 0),
                'unite'       => $body['unite'] ?? 'kg',
            ]);

            jsonResponse(true, 'Produit créé', ['id' => $newId], 201);

        // ── PUT : modifier un produit ─────────────────────────
        case 'PUT':
            // ✅ Seuls admin, super_admin et gerant peuvent modifier
            if (!in_array($_SESSION['role'] ?? '', ['admin', 'super_admin', 'gerant'])) {
                logAction('MODIFICATION', 'produit', intval($body['id'] ?? 0), null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : rôle insuffisant pour modifier un produit.', [], 403);
            }

            $id = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // Récupérer l'ancien état pour le log
            $check = $pdo->prepare("
                SELECT p.*, c.nom AS categorie_nom
                FROM produits p
                LEFT JOIN categories_produits c ON c.id = p.categorie_id
                WHERE p.id = ? AND p.magasin_id = ?
            ");
            $check->execute([$id, getMagasinId()]);
            $ancien = $check->fetch();
            if (!$ancien) jsonResponse(false, 'Produit introuvable', [], 404);

            $nom        = trim($body['nom'] ?? '');
            $prix_vente = floatval($body['prix_vente'] ?? 0);
            if (!$nom || $prix_vente <= 0)
                jsonResponse(false, 'Nom et prix de vente obligatoires', [], 422);

            $stmt = $pdo->prepare("
                UPDATE produits SET
                    categorie_id  = ?,
                    nom           = ?,
                    code_produit  = ?,
                    description   = ?,
                    unite         = ?,
                    prix_achat    = ?,
                    prix_vente    = ?,
                    stock_actuel  = ?,
                    stock_minimum = ?,
                    updated_at    = NOW()
                WHERE id = ? AND magasin_id = ?
            ");
            $stmt->execute([
                intval($body['categorie_id'] ?? 0) ?: null,
                $nom,
                trim($body['code_produit'] ?? '') ?: null,
                trim($body['description']  ?? '') ?: null,
                $body['unite']                    ?? 'kg',
                floatval($body['prix_achat']      ?? 0),
                $prix_vente,
                floatval($body['stock_actuel']    ?? 0),
                floatval($body['stock_minimum']   ?? 0),
                $id, getMagasinId(),
            ]);

            // ✅ Log modification avec avant/après
            logAction('MODIFICATION', 'produit', $id, $nom, [
                'avant' => [
                    'nom'         => $ancien['nom'],
                    'prix_vente'  => $ancien['prix_vente'],
                    'prix_achat'  => $ancien['prix_achat'],
                    'stock'       => $ancien['stock_actuel'],
                ],
                'apres' => [
                    'nom'         => $nom,
                    'prix_vente'  => $prix_vente,
                    'prix_achat'  => floatval($body['prix_achat'] ?? 0),
                    'stock'       => floatval($body['stock_actuel'] ?? 0),
                ],
            ]);

            jsonResponse(true, 'Produit mis à jour');

        // ── DELETE : désactiver / supprimer un produit ────────
        case 'DELETE':
            $id = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            $role = $_SESSION['role'] ?? '';

            // ✅ RÈGLE 1 : Vendeur → interdit totalement
            if ($role === 'vendeur') {
                logAction('SUPPRESSION', 'produit', $id, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas supprimer un produit.', [], 403);
            }

            // Récupérer le produit
            $stmt = $pdo->prepare("SELECT * FROM produits WHERE id = ? AND magasin_id = ?");
            $stmt->execute([$id, getMagasinId()]);
            $produit = $stmt->fetch();
            if (!$produit) jsonResponse(false, 'Produit introuvable', [], 404);

            // ✅ RÈGLE 2 : Vérifier les dépendances
            $deps = verifierDependances('produit', $id);

            // ✅ RÈGLE 3 : Gérant → désactivation uniquement, jamais si dépendances
            if ($role === 'gerant') {
                if (!empty($deps)) {
                    logAction('SUPPRESSION', 'produit', $id, $produit['nom'], [
                        'raison'       => 'Dépendances existantes',
                        'dependances'  => $deps,
                    ], 'bloque');
                    jsonResponse(false,
                        'Impossible de désactiver ce produit : ' . implode(', ', $deps),
                        ['dependances' => $deps],
                        403
                    );
                }

                // Désactivation simple (soft delete)
                $pdo->prepare("UPDATE produits SET actif = 0, updated_at = NOW() WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, getMagasinId()]);

                logAction('DESACTIVATION', 'produit', $id, $produit['nom'], [
                    'stock_actuel' => $produit['stock_actuel'],
                    'dependances'  => $deps,
                ]);

                jsonResponse(true, 'Produit désactivé avec succès');
            }

            // ✅ RÈGLE 4 : Admin → désactivation même avec dépendances + avertissement
            if ($role === 'admin') {
                $pdo->prepare("UPDATE produits SET actif = 0, updated_at = NOW() WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, getMagasinId()]);

                logAction('DESACTIVATION', 'produit', $id, $produit['nom'], [
                    'stock_actuel' => $produit['stock_actuel'],
                    'dependances'  => $deps,
                    'force'        => !empty($deps),
                ]);

                $msg = empty($deps)
                    ? 'Produit désactivé avec succès'
                    : 'Produit désactivé — attention : ' . implode(', ', $deps);

                jsonResponse(true, $msg, ['dependances' => $deps]);
            }

            // ✅ RÈGLE 5 : Super Admin → suppression définitive possible
            if ($role === 'super_admin') {
                $supprimer = filter_var($body['suppression_definitive'] ?? false, FILTER_VALIDATE_BOOLEAN);

                if ($supprimer) {
                    // Vérifier qu'il n'y a pas de ventes liées
                    if (!empty($deps)) {
                        logAction('SUPPRESSION_DEFINITIVE', 'produit', $id, $produit['nom'], [
                            'raison'      => 'Dépendances bloquantes',
                            'dependances' => $deps,
                        ], 'bloque');
                        jsonResponse(false,
                            'Suppression définitive impossible : ' . implode(', ', $deps) .
                            '. Désactivez le produit à la place.',
                            ['dependances' => $deps],
                            403
                        );
                    }

                    // Suppression définitive
                    $pdo->prepare("DELETE FROM produits WHERE id = ? AND magasin_id = ?")
                        ->execute([$id, getMagasinId()]);

                    logAction('SUPPRESSION_DEFINITIVE', 'produit', $id, $produit['nom'], [
                        'stock_actuel' => $produit['stock_actuel'],
                        'prix_vente'   => $produit['prix_vente'],
                    ]);

                    jsonResponse(true, 'Produit supprimé définitivement');

                } else {
                    // Par défaut → désactivation même pour super_admin
                    $pdo->prepare("UPDATE produits SET actif = 0, updated_at = NOW() WHERE id = ? AND magasin_id = ?")
                        ->execute([$id, getMagasinId()]);

                    logAction('DESACTIVATION', 'produit', $id, $produit['nom'], [
                        'stock_actuel' => $produit['stock_actuel'],
                        'dependances'  => $deps,
                    ]);

                    jsonResponse(true, 'Produit désactivé', ['dependances' => $deps]);
                }
            }

            jsonResponse(false, 'Rôle non reconnu', [], 403);

        default:
            jsonResponse(false, 'Méthode non autorisée', [], 405);
    }

} catch (Exception $e) {
    logAction('ERREUR', 'produit', null, null, [
        'erreur'  => $e->getMessage(),
        'methode' => $method,
    ], 'echec');
    jsonResponse(false, 'Erreur serveur : ' . $e->getMessage(), [], 500);
}



