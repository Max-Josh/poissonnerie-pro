<?php
// ============================================================
//  api/ventes/index.php — CRUD ventes PROTÉGÉ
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

        // ── GET : liste des ventes ────────────────────────────
        case 'GET':
            $debut = $_GET['debut'] ?? date('Y-m-01');
            $fin   = $_GET['fin']   ?? date('Y-m-d');
            $limit = intval($_GET['limit'] ?? 500);

            $stmt = $pdo->prepare("
                SELECT v.*,
                       CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS vendeur_nom,
                       COUNT(vd.id) AS nb_articles
                FROM   ventes v
                JOIN   utilisateurs u ON u.id = v.utilisateur_id
                LEFT JOIN vente_details vd ON vd.vente_id = v.id
                WHERE  v.magasin_id = ?
                  AND  DATE(v.date_vente) BETWEEN ? AND ?
                  AND  v.statut = 'valide'
                GROUP  BY v.id
                ORDER  BY v.date_vente DESC
                LIMIT  $limit
            ");
            $stmt->execute([getMagasinId(), $debut, $fin]);

            logAction('CONSULTATION', 'vente', null, "Liste ventes {$debut} → {$fin}");
            jsonResponse(true, 'OK', ['ventes' => $stmt->fetchAll()]);

        // ── POST : enregistrer une vente ──────────────────────
        case 'POST':
            $articles      = $body['articles']      ?? [];
            $mode_paiement = $body['mode_paiement'] ?? 'especes';
            $remise        = floatval($body['remise'] ?? 0);
            $client_nom    = trim($body['client_nom'] ?? '');
            $montant_recu  = floatval($body['montant_recu'] ?? 0);

            if (empty($articles)) jsonResponse(false, 'Aucun article', [], 422);

            $pdo->beginTransaction();

            // Calcul totaux
            $sous_total = 0;
            foreach ($articles as $a) {
                $sous_total += floatval($a['quantite']) * floatval($a['prix_unitaire']);
            }
            $total_ttc = $sous_total * (1 - $remise / 100);

            // Numéro facture unique
            $numero = genererNumeroFacture(getMagasinId());

            // Insérer la vente
            $stmt = $pdo->prepare("
                INSERT INTO ventes
                    (magasin_id, utilisateur_id, numero_facture, client_nom,
                     sous_total, remise, total_ttc, montant_recu, mode_paiement, statut)
                VALUES (?,?,?,?,?,?,?,?,?,'valide')
            ");
            $stmt->execute([
                getMagasinId(), $_SESSION['user_id'],
                $numero, $client_nom ?: null,
                $sous_total, $remise, $total_ttc,
                $montant_recu ?: null, $mode_paiement,
            ]);
            $vente_id = $pdo->lastInsertId();

            // Insérer les lignes + décrémenter le stock
            foreach ($articles as $a) {
                $pid = intval($a['produit_id']);
                $qty = floatval($a['quantite']);
                $pu  = floatval($a['prix_unitaire']);

                $s = $pdo->prepare("SELECT stock_actuel FROM produits WHERE id=? AND magasin_id=?");
                $s->execute([$pid, getMagasinId()]);
                $row = $s->fetch();
                if (!$row) {
                    $pdo->rollBack();
                    jsonResponse(false, "Produit $pid introuvable", [], 404);
                }

                $stock_avant = floatval($row['stock_actuel']);
                $stock_apres = $stock_avant - $qty;

                $pdo->prepare("
                    INSERT INTO vente_details (vente_id, produit_id, quantite, prix_unitaire, sous_total)
                    VALUES (?,?,?,?,?)
                ")->execute([$vente_id, $pid, $qty, $pu, $qty * $pu]);

                $pdo->prepare("UPDATE produits SET stock_actuel=? WHERE id=?")
                    ->execute([$stock_apres, $pid]);

                $pdo->prepare("
                    INSERT INTO mouvements_stock
                        (magasin_id, produit_id, utilisateur_id, type_mouvement,
                         quantite, stock_avant, stock_apres, reference_type, reference_id)
                    VALUES (?,?,?,'sortie',?,?,?,'vente',?)
                ")->execute([getMagasinId(), $pid, $_SESSION['user_id'],
                             $qty, $stock_avant, $stock_apres, $vente_id]);
            }

            $pdo->commit();

            // ✅ Log création vente
            logAction('CREATION', 'vente', $vente_id, $numero, [
                'total_ttc'     => $total_ttc,
                'nb_articles'   => count($articles),
                'mode_paiement' => $mode_paiement,
                'client'        => $client_nom ?: 'Anonyme',
            ]);

            jsonResponse(true, 'Vente enregistrée', [
                'vente_id'       => $vente_id,
                'numero_facture' => $numero,
                'total_ttc'      => $total_ttc,
            ], 201);

        // ── DELETE : annuler une vente ────────────────────────
        case 'DELETE':
            $id = intval($body['id'] ?? 0);
            if (!$id) jsonResponse(false, 'ID manquant', [], 422);

            // ✅ RÈGLE 1 : Vérifier le rôle
            $role = $_SESSION['role'] ?? '';
            if ($role === 'vendeur') {
                logAction('ANNULATION_VENTE', 'vente', $id, null, [], 'bloque');
                jsonResponse(false, 'Accès refusé : les vendeurs ne peuvent pas annuler une vente.', [], 403);
            }

            // ✅ Récupérer la vente
            $stmt = $pdo->prepare("
                SELECT v.*, CONCAT(u.nom,' ',COALESCE(u.prenom,'')) AS vendeur_nom
                FROM ventes v
                JOIN utilisateurs u ON u.id = v.utilisateur_id
                WHERE v.id = ? AND v.magasin_id = ?
            ");
            $stmt->execute([$id, getMagasinId()]);
            $vente = $stmt->fetch();

            if (!$vente) {
                jsonResponse(false, 'Vente introuvable', [], 404);
            }

            if ($vente['statut'] === 'annule') {
                jsonResponse(false, 'Cette vente est déjà annulée', [], 422);
            }

            // ✅ RÈGLE 2 : Gérant → annulation dans les 24h seulement
            if ($role === 'gerant') {
                $dateVente   = new DateTime($vente['date_vente']);
                $maintenant  = new DateTime();
                $diffHeures  = ($maintenant->getTimestamp() - $dateVente->getTimestamp()) / 3600;

                if ($diffHeures > 24) {
                    logAction('ANNULATION_VENTE', 'vente', $id, $vente['numero_facture'], [
                        'raison' => 'Délai 24h dépassé',
                        'heures_ecoulees' => round($diffHeures, 1),
                    ], 'bloque');
                    jsonResponse(false,
                        "Annulation impossible : la vente date de plus de 24h. Contactez un administrateur.",
                        ['heures_ecoulees' => round($diffHeures, 1)],
                        403
                    );
                }
            }

            // ✅ RÈGLE 3 : Admin/Super Admin → peuvent toujours annuler
            // mais on vérifie quand même que la vente appartient au magasin
            if (!in_array($role, ['admin', 'super_admin', 'gerant'])) {
                jsonResponse(false, 'Accès refusé', [], 403);
            }

            // ✅ Procéder à l'annulation
            $pdo->beginTransaction();

            // Récupérer les lignes pour restaurer le stock
            $lignes = $pdo->prepare("SELECT * FROM vente_details WHERE vente_id=?");
            $lignes->execute([$id]);
            $detailsLog = [];

            foreach ($lignes->fetchAll() as $l) {
                $s = $pdo->prepare("SELECT stock_actuel, nom FROM produits WHERE id=?");
                $s->execute([$l['produit_id']]);
                $produit     = $s->fetch();
                $stock_avant = floatval($produit['stock_actuel']);
                $stock_apres = $stock_avant + floatval($l['quantite']);

                // Restaurer le stock
                $pdo->prepare("UPDATE produits SET stock_actuel=? WHERE id=?")
                    ->execute([$stock_apres, $l['produit_id']]);

                // Mouvement retour
                $pdo->prepare("
                    INSERT INTO mouvements_stock
                        (magasin_id, produit_id, utilisateur_id, type_mouvement,
                         quantite, stock_avant, stock_apres, reference_type, reference_id, motif)
                    VALUES (?,?,?,'retour',?,?,?,'vente',?,'Annulation vente')
                ")->execute([getMagasinId(), $l['produit_id'], $_SESSION['user_id'],
                              $l['quantite'], $stock_avant, $stock_apres, $id]);

                $detailsLog[] = [
                    'produit'     => $produit['nom'],
                    'quantite'    => $l['quantite'],
                    'stock_avant' => $stock_avant,
                    'stock_apres' => $stock_apres,
                ];
            }

            // Marquer la vente comme annulée
            $pdo->prepare("
                UPDATE ventes
                SET statut = 'annule', updated_at = NOW()
                WHERE id = ? AND magasin_id = ?
            ")->execute([$id, getMagasinId()]);

            $pdo->commit();

            // ✅ Log annulation
            logAction('ANNULATION', 'vente', $id, $vente['numero_facture'], [
                'total_ttc'     => $vente['total_ttc'],
                'vendeur'       => $vente['vendeur_nom'],
                'date_vente'    => $vente['date_vente'],
                'annule_par'    => $_SESSION['nom'],
                'role'          => $role,
                'lignes'        => $detailsLog,
            ]);

            jsonResponse(true, 'Vente annulée — stock restauré');

        default:
            jsonResponse(false, 'Méthode non autorisée', [], 405);
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();

    logAction('ERREUR', 'vente', null, null, [
        'erreur'  => $e->getMessage(),
        'methode' => $method,
    ], 'echec');

    jsonResponse(false, 'Erreur : ' . $e->getMessage(), [], 500);
}










