<?php
// ============================================================
//  includes/auth.php — Authentification, RBAC, CSRF, Audit
// ============================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// ── Démarrage sécurisé de la session ─────────────────────
function session_secure_start(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// ── Vérifier si l'utilisateur est connecté ───────────────
function is_logged_in(): bool {
    session_secure_start();
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

// ── Forcer la connexion ───────────────────────────────────
function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . '/index.php');
        exit();
    }
    // Expiration de session inactive
    if (isset($_SESSION['last_activity']) &&
        (time() - $_SESSION['last_activity']) > SESSION_LIFETIME) {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/index.php?expired=1');
        exit();
    }
    $_SESSION['last_activity'] = time();
}

// ── Vérifier le rôle ─────────────────────────────────────
function require_role(array $roles): void {
    require_login();
    if (!in_array($_SESSION['role'], $roles, true)) {
        http_response_code(403);
        include __DIR__ . '/../modules/403.php';
        exit();
    }
}

function has_role(array $roles): bool {
    return is_logged_in() && in_array($_SESSION['role'], $roles, true);
}

// ── Génération / Validation CSRF ─────────────────────────
function csrf_token(): string {
    session_secure_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN']
           ?? $_POST['csrf_token']
           ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die(json_encode(['error' => 'Token CSRF invalide']));
    }
}

// ── Audit log ────────────────────────────────────────────
function audit_log(string $action, ?string $table = null, ?int $id = null, ?string $detail = null): void {
    try {
        $pdo = Database::getInstance();
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, table_cible, enreg_id, ip, detail)
             VALUES (:uid, :action, :table, :id, :ip, :detail)"
        );
        $stmt->execute([
            ':uid'    => $_SESSION['user_id'] ?? null,
            ':action' => $action,
            ':table'  => $table,
            ':id'     => $id,
            ':ip'     => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            ':detail' => $detail,
        ]);
    } catch (Throwable $e) {
        error_log('[AUDIT ERROR] ' . $e->getMessage());
    }
}

// ── Nettoyage XSS ────────────────────────────────────────
function xss(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
