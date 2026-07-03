<?php
// ============================================================
//  includes/config.php — Configuration centrale
// ============================================================

define('DB_HOST',   'localhost');
define('DB_NAME',   'clinique_db');
define('DB_USER',   'root');          // WAMP par défaut
define('DB_PASS',   '');              // WAMP par défaut (vide)
define('DB_CHARSET','utf8mb4');

define('APP_NAME',  'Clinique Ishin Ashina');
define('APP_ROOT',  dirname(__DIR__));
define('BASE_URL',  'http://localhost/clinique');

// Durée de session (secondes)
define('SESSION_LIFETIME', 3600);

// Sécurité session
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime', SESSION_LIFETIME);
