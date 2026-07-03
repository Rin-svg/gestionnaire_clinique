<?php
// ============================================================
//  ajax/search_patient.php — Recherche prédictive (XML)
//  Retourne un flux XML parsé côté client via DOMParser
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

session_secure_start();

// Sécurité : réservé aux rôles autorisés
if (!is_logged_in() || !in_array($_SESSION['role'], ['admin', 'medecin', 'secretaire'], true)) {
    header('HTTP/1.1 403 Forbidden');
    header('Content-Type: text/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><recherche status="forbidden"/>';
    exit();
}

// Seules les requêtes XHR sont acceptées
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    header('HTTP/1.1 400 Bad Request');
    exit();
}

header('Content-Type: text/xml; charset=utf-8');
header('Cache-Control: no-store, no-cache');
header('X-Content-Type-Options: nosniff');

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

// ── Construire le document XML ────────────────────────────
$dom  = new DOMDocument('1.0', 'UTF-8');
$dom->formatOutput = false;
$root = $dom->createElement('recherche');
$dom->appendChild($root);

if (mb_strlen($query) < 2) {
    $root->setAttribute('status', 'empty');
    echo $dom->saveXML();
    exit();
}

try {
    $pdo  = Database::getInstance();
    $stmt = $pdo->prepare(
        "SELECT id, nom, prenom, date_naissance, num_secu
         FROM patients
         WHERE nom   LIKE :q
            OR prenom LIKE :q
         ORDER BY nom, prenom
         LIMIT 10"
    );
    $stmt->execute([':q' => $query . '%']);
    $results = $stmt->fetchAll();

    $root->setAttribute('status', 'success');
    $root->setAttribute('total',  (string) count($results));

    foreach ($results as $row) {
        $patient = $dom->createElement('patient');
        $patient->setAttribute('id', (string) $row['id']);

        $patient->appendChild($dom->createElement('nom',       htmlspecialchars($row['nom'],    ENT_XML1, 'UTF-8')));
        $patient->appendChild($dom->createElement('prenom',    htmlspecialchars($row['prenom'], ENT_XML1, 'UTF-8')));
        $patient->appendChild($dom->createElement('naissance', $row['date_naissance']));
        $patient->appendChild($dom->createElement('secu',      $row['num_secu']));

        $root->appendChild($patient);
    }

    if (empty($results)) {
        $root->setAttribute('status', 'noresult');
    }

} catch (PDOException $e) {
    error_log('[search_patient] ' . $e->getMessage());
    $root->setAttribute('status', 'error');
    $root->appendChild($dom->createElement('message', 'Erreur interne'));
}

echo $dom->saveXML();
