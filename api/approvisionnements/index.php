<?php
// ============================================================
//  api/approvisionnements/index.php — CRUD PROTÉGÉ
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

        // ── GET : liste ou détail ─────────────────────────────
        case 'GET':
            // Détail d'un bon
            if (!empty($_GET['id'])) {
                $stmt = $pdo->prepare("
                    SELECT a.*,
                           f.nom AS fournisseur_nom,
                           CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS agent_nom
                    FROM approvisionnements a
                    LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id
                    LEFT JOIN utilisateurs u ON u.id = a.utilisateur_id
                    WHERE a.id = ? AND a.magasin_id = ?
                ");
                $stmt->execute([intval($_GET['id']), getMagasinId()]);
                $appro = $stmt->fetch();
                if (!$appro) jsonResponse(false, 'Bon introuvable', [], 404);

                $ls = $pdo->prepare("
                    SELECT ad.*, p.nom AS produit_nom, p.unite
                    FROM appro_details ad
                    JOIN produits p ON p.id = ad.produit_id
                    WHERE ad.appro_id = ?
                ");
                $ls->execute([$appro['id']]);
                $appro['lignes'] = $ls->fetchAll();

                logAction('CONSULTATION', 'approvisionnement', $appro['id'], $appro['numero_bon']);
                jsonResponse(true, 'OK', ['approvisionnement' => $appro]);
            }

            // Liste
            $debut = $_GET['debut'] ?? date('Y-m-01');
            $fin   = $_GET['fin']   ?? date('Y-m-d');

            $stmt = $pdo->prepare("
                SELECT a.*,
                       f.nom AS fournisseur_nom,
                       CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS agent_nom,
                       COUNT(ad.id) AS nb_articles
                FROM approvisionnements a
                LEFT JOIN fournisseurs  f  ON f.id  = a.fournisseur_id
                LEFT JOIN utilisateurs  u  ON u.id  = a.utilisateur_id
                LEFT JOIN appro_details ad ON ad.appro_id = a.id
                WHERE a.magasin_id = ? AND a.date_appro BETWEEN ? AND ?
                GROUP BY a.id
                ORDER BY a.date_appro DESC
            ");
            $stmt->execute([getMagasinId(), $debut, $fin]);
            jsonResponse(true, 'OK', ['approvisionnements' => $stmt->fetchAll()]);
            break;

        // ── POST : créer un bon ───────────────────────────────
        case 'POST':
            // ✅ RÈGLE : Vendeur ne peut pas créer un approvisionnement
            if (($_SESSION['role'] ?? '') === 'vendeur') {
                logAction('CREATION', 'approvisionnement', null, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas créer un approvisionnement.', [], 403);
            }

            $articles = $body['articles'] ?? [];
            if (empty($articles)) jsonResponse(false, 'Aucun article', [], 422);

            $pdo->beginTransaction();

            $numero = genererNumeroBon(getMagasinId());
            $total  = array_reduce(
                $articles,
                fn($s, $a) => $s + floatval($a['quantite']) * floatval($a['prix_unitaire']),
                0
            );

            $stmt = $pdo->prepare("
                INSERT INTO approvisionnements
                    (magasin_id, fournisseur_id, utilisateur_id, numero_bon,
                     numero_bon_fournisseur, date_appro, total, statut, notes)
                VALUES (?,?,?,?,?,?,?,'recu',?)
            ");
            $stmt->execute([
                getMagasinId(),
                intval($body['fournisseur_id'] ?? 0) ?: null,
                $_SESSION['user_id'],
                $numero,
                trim($body['numero_bon_fournisseur'] ?? '') ?: null,
                $body['date_appro'] ?? date('Y-m-d'),
                $total,
                trim($body['notes'] ?? '') ?: null,
            ]);
            $appro_id = $pdo->lastInsertId();

            $detailsLog = [];
            foreach ($articles as $a) {
                $pid = intval($a['produit_id']);
                $qty = floatval($a['quantite']);
                $pu  = floatval($a['prix_unitaire']);

                $s = $pdo->prepare("SELECT stock_actuel, nom FROM produits WHERE id = ? AND magasin_id = ?");
                $s->execute([$pid, getMagasinId()]);
                $produit = $s->fetch();
                if (!$produit) {
                    $pdo->rollBack();
                    jsonResponse(false, "Produit $pid introuvable", [], 404);
                }

                $stock_avant = floatval($produit['stock_actuel']);
                $stock_apres = $stock_avant + $qty;

                // Ligne appro
                $pdo->prepare("
                    INSERT INTO appro_details
                        (appro_id, produit_id, quantite, prix_achat_unit, sous_total)
                    VALUES (?,?,?,?,?)
                ")->execute([$appro_id, $pid, $qty, $pu, $qty * $pu]);

                // Mise à jour stock + prix achat
                $pdo->prepare("UPDATE produits SET stock_actuel = ?, prix_achat = ? WHERE id = ?")
                    ->execute([$stock_apres, $pu, $pid]);

                // Mouvement stock
                $pdo->prepare("
                    INSERT INTO mouvements_stock
                        (magasin_id, produit_id, utilisateur_id, type_mouvement,
                         quantite, stock_avant, stock_apres, reference_type, reference_id)
                    VALUES (?,?,?,'entree',?,?,?,'approvisionnement',?)
                ")->execute([
                    getMagasinId(), $pid, $_SESSION['user_id'],
                    $qty, $stock_avant, $stock_apres, $appro_id,
                ]);

                $detailsLog[] = [
                    'produit'     => $produit['nom'],
                    'quantite'    => $qty,
                    'prix_achat'  => $pu,
                    'stock_avant' => $stock_avant,
                    'stock_apres' => $stock_apres,
                ];
            }

            $pdo->commit();

            // ✅ Log création
            logAction('CREATION', 'approvisionnement', $appro_id, $numero, [
                'total'        => $total,
                'nb_articles'  => count($articles),
                'fournisseur'  => intval($body['fournisseur_id'] ?? 0),
                'date_appro'   => $body['date_appro'] ?? date('Y-m-d'),
                'lignes'       => $detailsLog,
            ]);

            jsonResponse(true, 'Bon enregistré', [
                'id'         => $appro_id,
                'numero_bon' => $numero,
            ], 201);
            break;

        // ── DELETE : annuler / supprimer un bon ───────────────
        case 'DELETE':
            $id   = intval($body['id'] ?? 0);
            $role = $_SESSION['role'] ?? '';

            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ RÈGLE 1 : Vendeur → interdit
            if ($role === 'vendeur') {
                logAction('SUPPRESSION', 'approvisionnement', $id, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas supprimer un approvisionnement.', [], 403);
            }

            // Récupérer le bon
            $stmt = $pdo->prepare("
                SELECT a.*, f.nom AS fournisseur_nom,
                       CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS agent_nom
                FROM approvisionnements a
                LEFT JOIN fournisseurs f ON f.id = a.fournisseur_id
                LEFT JOIN utilisateurs u ON u.id = a.utilisateur_id
                WHERE a.id = ? AND a.magasin_id = ?
            ");
            $stmt->execute([$id, getMagasinId()]);
            $appro = $stmt->fetch();
            if (!$appro) jsonResponse(false, 'Bon introuvable', [], 404);

            // Récupérer les lignes
            $lignes = $pdo->prepare("
                SELECT ad.*, p.nom AS produit_nom, p.stock_actuel
                FROM appro_details ad
                JOIN produits p ON p.id = ad.produit_id
                WHERE ad.appro_id = ?
            ");
            $lignes->execute([$id]);
            $lignesData = $lignes->fetchAll();

            // ✅ RÈGLE 2 : Gérant → seulement dans les 48h
            if ($role === 'gerant') {
                $dateAppro  = new DateTime($appro['date_appro']);
                $maintenant = new DateTime();
                $diffHeures = ($maintenant->getTimestamp() - $dateAppro->getTimestamp()) / 3600;

                if ($diffHeures > 48) {
                    logAction('SUPPRESSION', 'approvisionnement', $id, $appro['numero_bon'], [
                        'raison'          => 'Délai 48h dépassé',
                        'heures_ecoulees' => round($diffHeures, 1),
                    ], 'bloque');
                    jsonResponse(false,
                        "Suppression impossible : le bon date de plus de 48h. Contactez un administrateur.",
                        ['heures_ecoulees' => round($diffHeures, 1)],
                        403
                    );
                }
            }

            // ✅ RÈGLE 3 : Vérifier cohérence du stock
            // Si on retire ce qui a été ajouté, le stock ne doit pas devenir négatif
            $alertesStock = [];
            foreach ($lignesData as $l) {
                $stockActuel = floatval($l['stock_actuel']);
                $qteARetirer = floatval($l['quantite']);
                if ($stockActuel < $qteARetirer) {
                    $alertesStock[] = "{$l['produit_nom']} : stock actuel ({$stockActuel}) insuffisant pour retirer {$qteARetirer}";
                }
            }

            // Admin et Gérant → bloqué si stock incohérent
            if (!empty($alertesStock) && $role !== 'super_admin') {
                logAction('SUPPRESSION', 'approvisionnement', $id, $appro['numero_bon'], [
                    'raison'        => 'Stock insuffisant pour annulation',
                    'alertes_stock' => $alertesStock,
                ], 'bloque');
                jsonResponse(false,
                    'Suppression impossible — stock insuffisant : ' . implode(' | ', $alertesStock),
                    ['alertes_stock' => $alertesStock],
                    403
                );
            }

            // ✅ Procéder à la suppression / annulation
            $pdo->beginTransaction();

            $detailsLog = [];
            foreach ($lignesData as $l) {
                $pid         = intval($l['produit_id']);
                $qteARetirer = floatval($l['quantite']);

                $s = $pdo->prepare("SELECT stock_actuel FROM produits WHERE id = ?");
                $s->execute([$pid]);
                $stock_avant = floatval($s->fetchColumn());
                $stock_apres = max(0, $stock_avant - $qteARetirer);

                // Retirer le stock
                $pdo->prepare("UPDATE produits SET stock_actuel = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$stock_apres, $pid]);

                // Mouvement de correction
                $pdo->prepare("
                    INSERT INTO mouvements_stock
                        (magasin_id, produit_id, utilisateur_id, type_mouvement,
                         quantite, stock_avant, stock_apres, reference_type, reference_id, motif)
                    VALUES (?,?,?,'correction',?,?,?,'approvisionnement',?,'Annulation bon approvisionnement')
                ")->execute([
                    getMagasinId(), $pid, $_SESSION['user_id'],
                    $qteARetirer, $stock_avant, $stock_apres, $id,
                ]);

                $detailsLog[] = [
                    'produit'     => $l['produit_nom'],
                    'quantite'    => $qteARetirer,
                    'stock_avant' => $stock_avant,
                    'stock_apres' => $stock_apres,
                ];
            }

            // Super Admin → suppression définitive
            // Autres → soft delete (statut annulé)
            if ($role === 'super_admin' && filter_var($body['suppression_definitive'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $pdo->prepare("DELETE FROM approvisionnements WHERE id = ? AND magasin_id = ?")
                    ->execute([$id, getMagasinId()]);

                logAction('SUPPRESSION_DEFINITIVE', 'approvisionnement', $id, $appro['numero_bon'], [
                    'total'       => $appro['total'],
                    'fournisseur' => $appro['fournisseur_nom'],
                    'agent'       => $appro['agent_nom'],
                    'lignes'      => $detailsLog,
                ]);

                $pdo->commit();
                jsonResponse(true, 'Bon supprimé définitivement — stock retiré');

            } else {
                // Soft delete → marquer comme annulé
                $pdo->prepare("
                    UPDATE approvisionnements
                    SET statut = 'annule', updated_at = NOW()
                    WHERE id = ? AND magasin_id = ?
                ")->execute([$id, getMagasinId()]);

                logAction('ANNULATION', 'approvisionnement', $id, $appro['numero_bon'], [
                    'total'           => $appro['total'],
                    'fournisseur'     => $appro['fournisseur_nom'],
                    'agent'           => $appro['agent_nom'],
                    'annule_par'      => $_SESSION['nom'],
                    'role'            => $role,
                    'alertes_stock'   => $alertesStock,
                    'lignes'          => $detailsLog,
                ]);

                $pdo->commit();

                $msg = empty($alertesStock)
                    ? 'Bon annulé — stock retiré'
                    : 'Bon annulé — certains stocks ont été mis à 0 (stock insuffisant)';

                jsonResponse(true, $msg, ['alertes_stock' => $alertesStock]);
            }

        default:
            jsonResponse(false, 'Méthode non autorisée', [], 405);
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();

    logAction('ERREUR', 'approvisionnement', null, null, [
        'erreur'  => $e->getMessage(),
        'methode' => $method,
    ], 'echec');

    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}






