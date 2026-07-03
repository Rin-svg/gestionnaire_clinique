<?php
// ============================================================
//  modules/logout.php — Déconnexion sécurisée
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

session_secure_start();

if (is_logged_in()) {
    audit_log('LOGOUT', null, $_SESSION['user_id'] ?? null);
}

session_unset();
session_destroy();

// Détruire le cookie de session
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

header('Location: ' . BASE_URL . '/index.php');
exit();
