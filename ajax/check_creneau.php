<?php
// ============================================================
//  ajax/check_creneau.php — Vérification disponibilité créneau
//  Formule : Count(RDV) où (Débutexistant < Findemande)
//                      ET  (Finexistant   > Débutdemande)
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

session_secure_start();

if (!is_logged_in()) {
    header('HTTP/1.1 403 Forbidden');
    exit();
}

header('Content-Type: text/xml; charset=utf-8');
header('Cache-Control: no-store');

$medecin_id  = (int)($_GET['medecin_id']  ?? 0);
$date_heure  = trim($_GET['date_heure']   ?? '');
$duree_min   = max(15, (int)($_GET['duree'] ?? 30));

$dom  = new DOMDocument('1.0', 'UTF-8');
$dispo = $dom->createElement('disponibilite');
$dom->appendChild($dispo);

if (!$medecin_id || !$date_heure) {
    $dispo->setAttribute('status', 'invalid');
    echo $dom->saveXML();
    exit();
}

try {
    $pdo = Database::getInstance();

    // Calculer la fin du créneau demandé
    $ts_debut    = strtotime($date_heure);
    $ts_fin      = $ts_debut + ($duree_min * 60);
    $fin_demande = date('Y-m-d H:i:s', $ts_fin);
    $debut_fmt   = date('Y-m-d H:i:s', $ts_debut);

    // Formule d'intersection : (début_existant < fin_demandée) ET (fin_existante > début_demandé)
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS nb
         FROM rendez_vous
         WHERE medecin_id = :mid
           AND statut     != 'annule'
           AND date_heure  < :fin_demande
           AND DATE_ADD(date_heure, INTERVAL duree_min MINUTE) > :debut_demande"
    );
    $stmt->execute([
        ':mid'          => $medecin_id,
        ':fin_demande'  => $fin_demande,
        ':debut_demande'=> $debut_fmt,
    ]);
    $nb = (int) $stmt->fetchColumn();

    if ($nb === 0) {
        $dispo->setAttribute('status',      'libre');
        $dispo->setAttribute('medecin_id',  (string) $medecin_id);
        $dispo->setAttribute('date_heure',  $debut_fmt);
        $dispo->setAttribute('duree_min',   (string) $duree_min);
    } else {
        $dispo->setAttribute('status',   'occupe');
        $dispo->setAttribute('conflits', (string) $nb);
    }

} catch (PDOException $e) {
    error_log('[check_creneau] ' . $e->getMessage());
    $dispo->setAttribute('status', 'error');
}

echo $dom->saveXML();
