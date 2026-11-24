
<?php
// ============================================================
//  config/auth.php — VERSION COMPLÈTE AVEC logAction()
//  Ajouter les fonctions ci-dessous à ton auth.php existant
// ============================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ----------------------------------------------------------------
//  Authentification (inchangé)
// ----------------------------------------------------------------
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        if (
            !empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
            (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false)
        ) {
            jsonResponse(false, 'Non authentifié. Veuillez vous connecter.', [], 401);
        }
        header('Location: ' . APP_URL . '/views/login.php');
        exit;
    }
}

function requireRole(array $roles): void
{
    requireLogin();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        // ✅ Logger la tentative bloquée
        logAction('ACCES_REFUSE', 'systeme', null, null, [], 'bloque');
        jsonResponse(false, 'Accès refusé : rôle insuffisant.', [], 403);
    }
}

// ----------------------------------------------------------------
//  Session (inchangé)
// ----------------------------------------------------------------
function loginUser(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']              = $user['id'];
    $_SESSION['magasin_id']           = $user['magasin_id'];
    $_SESSION['nom']                  = trim($user['nom'] . ' ' . ($user['prenom'] ?? ''));
    $_SESSION['role']                 = $user['role'];
    $_SESSION['email']                = $user['email'];
    $_SESSION['magasin_nom']          = $user['magasin_nom']  ?? '';
    $_SESSION['magasin_code']         = $user['code_magasin'] ?? '';
    $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);
}

function logoutUser(): void
{
    logAction('DECONNEXION', 'session', null, null);
    session_unset();
    session_destroy();
    header('Location: ' . APP_URL . '/views/login.php');
    exit;
}

function getMagasinId(): int
{
    return (int)($_SESSION['magasin_id'] ?? 0);
}

// ----------------------------------------------------------------
//  Générateurs (inchangé)
// ----------------------------------------------------------------
function genererNumeroFacture(int $magasinId): string
{
    $prefix = 'FAC-' . str_pad($magasinId, 2, '0', STR_PAD_LEFT);
    $date   = date('Ymd');
    $rand   = strtoupper(substr(uniqid('', true), -4));
    return "{$prefix}-{$date}-{$rand}";
}

function genererNumeroBon(int $magasinId): string
{
    $prefix = 'BON-' . str_pad($magasinId, 2, '0', STR_PAD_LEFT);
    $date   = date('Ymd');
    $rand   = strtoupper(substr(uniqid('', true), -4));
    return "{$prefix}-{$date}-{$rand}";
}

// ----------------------------------------------------------------
//  Réponses JSON (inchangé)
// ----------------------------------------------------------------
function jsonResponse(bool $success, string $message, array $data = [], int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

// ----------------------------------------------------------------
//  Formatage (inchangé)
// ----------------------------------------------------------------
function formatMontant(float $montant): string
{
    return number_format($montant, 0, ',', ' ') . ' FCFA';
}

function sanitizeFloat(mixed $val, float $min = 0): ?float
{
    if ($val === null || $val === '') return null;
    $f = filter_var($val, FILTER_VALIDATE_FLOAT);
    if ($f === false || $f < $min) return null;
    return $f;
}

// ================================================================
//  ✅ NOUVEAU — Système de logs d'actions
// ================================================================

/**
 * Enregistre une action dans la table logs_actions.
 *
 * @param string      $action     Ex: 'SUPPRESSION', 'CREATION', 'MODIFICATION'
 * @param string      $entite     Ex: 'vente', 'produit', 'utilisateur'
 * @param int|null    $entiteId   ID de l'élément concerné
 * @param string|null $entiteNom  Nom lisible de l'élément
 * @param array       $details    Données supplémentaires (avant/après)
 * @param string      $statut     'succes', 'echec', 'bloque'
 */
function logAction(
    string  $action,
    string  $entite,
    ?int    $entiteId  = null,
    ?string $entiteNom = null,
    array   $details   = [],
    string  $statut    = 'succes'
): void {
    // Ne pas bloquer l'app si le log échoue
    try {
        $pdo = getPDO();

        $pdo->prepare("
            INSERT INTO logs_actions
                (magasin_id, utilisateur_id, utilisateur_nom, role,
                 action, entite, entite_id, entite_nom,
                 details, ip_address, statut, created_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ")->execute([
            $_SESSION['magasin_id']   ?? 0,
            $_SESSION['user_id']      ?? 0,
            $_SESSION['nom']          ?? 'Système',
            $_SESSION['role']         ?? 'inconnu',
            strtoupper($action),
            strtolower($entite),
            $entiteId,
            $entiteNom,
            !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR']   ?? null,
            $statut,
        ]);

    } catch (Exception $e) {
        // Log silencieux — ne pas bloquer l'utilisateur
        error_log('[logAction] Erreur : ' . $e->getMessage());
    }
}

/**
 * Vérifie si un utilisateur peut supprimer définitivement.
 * Seuls super_admin et admin peuvent supprimer.
 * Retourne false + message si non autorisé.
 */
function peutSupprimer(string $entite = ''): bool
{
    $role = $_SESSION['role'] ?? '';
    return in_array($role, ['super_admin', 'admin'], true);
}

/**
 * Vérifie si un élément a des dépendances avant suppression.
 * Retourne un tableau des dépendances trouvées.
 *
 * @param string $entite   'produit', 'fournisseur', 'utilisateur'
 * @param int    $id       ID de l'élément
 */
function verifierDependances(string $entite, int $id): array
{
    try {
        $pdo  = getPDO();
        $deps = [];

        switch ($entite) {

            case 'produit':
                // Vérifier les ventes liées
                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM vente_details vd
                    JOIN ventes v ON v.id = vd.vente_id
                    WHERE vd.produit_id = ? AND v.statut = 'valide'
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} vente(s) liée(s) à ce produit";

                // Vérifier les approvisionnements
                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM appro_details WHERE produit_id = ?
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} approvisionnement(s) lié(s)";
                break;

            case 'fournisseur':
                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM approvisionnements WHERE fournisseur_id = ?
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} bon(s) d'approvisionnement lié(s)";
                break;

            case 'utilisateur':
                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM ventes WHERE utilisateur_id = ?
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} vente(s) enregistrée(s) par cet utilisateur";

                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM approvisionnements WHERE utilisateur_id = ?
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} approvisionnement(s) enregistré(s)";
                break;

            case 'magasin':
                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM utilisateurs
                    WHERE magasin_id = ? AND actif = 1
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} utilisateur(s) actif(s) dans ce magasin";

                $s = $pdo->prepare("
                    SELECT COUNT(*) FROM ventes WHERE magasin_id = ?
                ");
                $s->execute([$id]);
                $nb = (int)$s->fetchColumn();
                if ($nb > 0)
                    $deps[] = "{$nb} vente(s) enregistrée(s)";
                break;
        }

        return $deps;

    } catch (Exception $e) {
        return [];
    }
}


