<?php
// ============================================================
//  includes/db.php — Singleton PDO
// ============================================================

require_once __DIR__ . '/config.php';

class Database {
    private static ?PDO $instance = null;

    public static function getInstance(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                DB_HOST, DB_NAME, DB_CHARSET
            );
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Ne jamais exposer le message brut en production
                error_log('[DB ERROR] ' . $e->getMessage());
                die('<p style="color:red;font-family:sans-serif;padding:2rem">
                     ⚠️ Connexion à la base de données impossible.<br>
                     Vérifiez que MySQL est démarré dans WAMP et que la base
                     <strong>clinique_db</strong> existe.<br>
                     Importez d\'abord <code>clinique_db.sql</code> via phpMyAdmin.
                     </p>');
            }
        }
        return self::$instance;
    }
}
