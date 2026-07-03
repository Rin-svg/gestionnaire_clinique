<?php
// ============================================================
//  init_demo.php — Initialisation des données de démonstration
//  ⚠  À SUPPRIMER ABSOLUMENT EN PRODUCTION ⚠
//  Accès : http://localhost/clinique/init_demo.php
// ============================================================

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

$pdo = Database::getInstance();
$log = [];

function log_ok(string $msg): void { global $log; $log[] = ['ok', $msg]; }
function log_err(string $msg): void { global $log; $log[] = ['err', $msg]; }

// ── 1. Recréer les utilisateurs avec vrais hash Argon2id ─
$password_demo = 'Admin2026!';
$hash          = password_hash($password_demo, PASSWORD_ARGON2ID);

$users = [
    ['ENGUENO',    'Rafael',      'admin@clinique.fr',     $hash, 'admin'],
    ['KARIMA',     'Vessah',      'p.martin@clinique.fr',  $hash, 'medecin'],
    ['TCHUINTE',   'Claude',      's.bernard@clinique.fr', $hash, 'secretaire'],
    ['NDONGO',     'Pierre',      't.leclerc@clinique.fr', $hash, 'medecin'],
];

$pdo->exec("DELETE FROM audit_logs");
$pdo->exec("DELETE FROM ordonnances");
$pdo->exec("DELETE FROM consultations");
$pdo->exec("DELETE FROM rendez_vous");
$pdo->exec("DELETE FROM patients");
$pdo->exec("DELETE FROM utilisateurs");
$pdo->exec("ALTER TABLE utilisateurs AUTO_INCREMENT = 1");
$pdo->exec("ALTER TABLE patients AUTO_INCREMENT = 1");
$pdo->exec("ALTER TABLE rendez_vous AUTO_INCREMENT = 1");

foreach ($users as $u) {
    try {
        $pdo->prepare(
            "INSERT INTO utilisateurs (nom,prenom,email,mot_de_passe,role)
             VALUES (:nom,:prenom,:email,:pwd,:role)"
        )->execute([
            ':nom'    => $u[0],
            ':prenom' => $u[1],
            ':email'  => $u[2],
            ':pwd'    => $u[3],
            ':role'   => $u[4],
        ]);
        log_ok("Utilisateur créé : {$u[2]} (rôle : {$u[4]})");
    } catch (PDOException $e) {
        log_err("Utilisateur {$u[2]} : " . $e->getMessage());
    }
}

// ── 2. Patients de démonstration ──────────────────────────
$patients = [
    ['185047512345601', 'TCHANTCHOU',     'Emmanuelle',  '1995-04-12', '6 70 11 22 33', 'Quartier Bastos, Yaoundé'],
    ['291097565432102', 'NAVOGO',         'Narcisse',    '1991-09-23', '6 55 66 77 88', 'Akwa, Douala'],
    ['172031234567803', 'NKWAIN',         'Achille',     '1988-03-08', '6 12 34 56 78', 'Ngoa-Ekellé, Yaoundé'],
    ['298124567891204', 'TATOH',          'Fudofu',      '1998-01-17', '6 98 76 54 32', 'Makepe, Douala'],
    ['154061234567805', 'MOUNTAPMBEME',   'Housniya',    '1975-06-30', '6 61 23 45 67', 'Nkolbisson, Yaoundé'],
    ['200032345678906', 'FINSHU',         'Michel',      '2000-03-15', '6 23 45 67 89', 'Bonanjo, Douala'],
    ['189114321098707', 'ATANGANA',       'Annick',      '1989-11-04', '6 44 55 66 77', 'Mvan, Yaoundé'],
    ['176085678901208', 'ZEUBIA',         'Joël',        '1985-08-22', '6 87 65 43 21', 'Bali, Douala'],
    ['163092345678909', 'ABESSOLO',       'Rosy-Paule',  '1963-09-14', '6 33 44 55 66', 'Mvog-Ada, Yaoundé'],
    ['179031234500010', 'FOREKE',         'Moritz',      '1979-03-22', '6 77 88 99 00', 'Bonabéri, Douala'],
    ['199045678912311', 'NKWAZAH',        'Gaël',        '1999-04-05', '6 55 11 22 33', 'Biyem-Assi, Yaoundé'],
    ['193071234509012', 'NJI',            'Claude',      '1993-07-18', '6 22 33 44 55', 'Deïdo, Douala'],
];

$patient_ids = [];
foreach ($patients as $p) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO patients (num_secu,nom,prenom,date_naissance,telephone,adresse_postale)
             VALUES (:s,:n,:pr,:d,:t,:a)"
        );
        $stmt->execute([':s'=>$p[0],':n'=>$p[1],':pr'=>$p[2],':d'=>$p[3],':t'=>$p[4],':a'=>$p[5]]);
        $patient_ids[] = (int)$pdo->lastInsertId();
        log_ok("Patient créé : {$p[1]} {$p[2]}");
    } catch (PDOException $e) {
        log_err("Patient {$p[1]} : " . $e->getMessage());
    }
}

// ── 3. Rendez-vous de démonstration ──────────────────────
// Médecin id=2 (Martin), id=4 (Leclerc)
$rdvs_data = [
    [$patient_ids[0] ?? 1, 2, date('Y-m-d').' 09:00:00', 30, 'attente'],
    [$patient_ids[1] ?? 2, 2, date('Y-m-d').' 09:30:00', 30, 'attente'],
    [$patient_ids[2] ?? 3, 2, date('Y-m-d').' 10:00:00', 45, 'honore'],
    [$patient_ids[3] ?? 4, 4, date('Y-m-d').' 11:00:00', 30, 'attente'],
    [$patient_ids[4] ?? 5, 4, date('Y-m-d H:i:s', strtotime('+1 day 09:00')), 30, 'attente'],
    [$patient_ids[5] ?? 6, 2, date('Y-m-d H:i:s', strtotime('+1 day 10:00')), 30, 'attente'],
    [$patient_ids[6] ?? 7, 4, date('Y-m-d H:i:s', strtotime('+2 days 14:00')), 60, 'annule'],
    [$patient_ids[7] ?? 8, 2, date('Y-m-d H:i:s', strtotime('+3 days 09:00')), 30, 'attente'],
];

$rdv_ids = [];
foreach ($rdvs_data as $r) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO rendez_vous (patient_id,medecin_id,date_heure,duree_min,statut)
             VALUES (:pid,:mid,:dh,:dur,:st)"
        );
        $stmt->execute([':pid'=>$r[0],':mid'=>$r[1],':dh'=>$r[2],':dur'=>$r[3],':st'=>$r[4]]);
        $rdv_ids[] = (int)$pdo->lastInsertId();
        log_ok("RDV créé : patient #{$r[0]} avec médecin #{$r[1]} le {$r[2]}");
    } catch (PDOException $e) {
        log_err("RDV : " . $e->getMessage());
    }
}

// ── 4. Consultation de démonstration (RDV honoré = index 2) ─
if (!empty($rdv_ids[2])) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO consultations (rendez_vous_id,symptomes,diagnostic,tension,temperature,poids)
             VALUES (:rdv,:sym,:diag,:ten,:temp,:poids)"
        );
        $stmt->execute([
            ':rdv'   => $rdv_ids[2],
            ':sym'   => 'Douleurs thoraciques légères, essoufflement à l\'effort.',
            ':diag'  => 'Hypertension artérielle modérée de stade 1.',
            ':ten'   => '145/90',
            ':temp'  => 37.2,
            ':poids' => 82.5,
        ]);
        $cid = (int)$pdo->lastInsertId();
        log_ok("Consultation créée : #$cid");

        // Ordonnance XML
        $dom  = new DOMDocument('1.0','UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElement('ordonnance');
        $root->setAttribute('date', date('Y-m-d'));
        $dom->appendChild($root);

        $med_el = $dom->createElement('medecin');
        $med_el->appendChild($dom->createElement('nom',    'KARIMA'));
        $med_el->appendChild($dom->createElement('prenom', 'Vessah'));
        $root->appendChild($med_el);

        $pat_el = $dom->createElement('patient');
        $pat_el->appendChild($dom->createElement('nom',            'NKWAIN'));
        $pat_el->appendChild($dom->createElement('prenom',         'Achille'));
        $pat_el->appendChild($dom->createElement('date_naissance', '1988-03-08'));
        $pat_el->appendChild($dom->createElement('num_secu',       '172031234567803'));
        $root->appendChild($pat_el);

        $root->appendChild($dom->createElement('diagnostic', 'Hypertension artérielle modérée'));

        $presc = $dom->createElement('prescriptions');
        foreach ([
            ['Amlodipine','5mg','1 cp/jour le matin','30'],
            ['Ramipril','5mg','1 cp/jour le soir','30'],
        ] as $med) {
            $ligne = $dom->createElement('medicament');
            $ligne->appendChild($dom->createElement('denomination', $med[0]));
            $ligne->appendChild($dom->createElement('dosage',       $med[1]));
            $ligne->appendChild($dom->createElement('posologie',    $med[2]));
            $ligne->appendChild($dom->createElement('duree_jours',  $med[3]));
            $presc->appendChild($ligne);
        }
        $root->appendChild($presc);

        $xml_str = $dom->saveXML();
        $sig     = hash('sha256', $xml_str . '2' . date('Y-m-d'));

        $pdo->prepare(
            "INSERT INTO ordonnances (consultation_id,contenu_xml,cle_signature) VALUES (:cid,:xml,:sig)"
        )->execute([':cid'=>$cid, ':xml'=>$xml_str, ':sig'=>$sig]);
        log_ok("Ordonnance XML créée pour consultation #$cid");

    } catch (PDOException $e) {
        log_err("Consultation démo : " . $e->getMessage());
    }
}

log_ok("✅ Initialisation terminée ! Mot de passe universel : <strong>$password_demo</strong>");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Init démo — Clinique Ishin Ashina</title>
  <style>
    body { font-family: 'DM Sans', sans-serif; background: #0a0f14; color: #ccd8e0; padding: 2rem; }
    h1   { color: #4ecdc4; font-family: Georgia, serif; margin-bottom: 1.5rem; }
    .ok  { color: #52c97a; padding: 0.35rem 0; border-left: 3px solid #52c97a; padding-left: 0.75rem; margin: 0.25rem 0; }
    .err { color: #e05c5c; padding: 0.35rem 0; border-left: 3px solid #e05c5c; padding-left: 0.75rem; margin: 0.25rem 0; }
    .box { background: rgba(255,255,255,0.05); border: 1px solid rgba(78,205,196,0.2); border-radius: 10px; padding: 1.5rem; max-width: 720px; }
    a.btn { display:inline-block; margin-top:1.5rem; padding:0.75rem 1.5rem; background:#4ecdc4; color:#051015; border-radius:8px; text-decoration:none; font-weight:700; }
  </style>
</head>
<body>
<h1 style="display:flex;align-items:center;gap:.75rem;">
  <img src="http://localhost/clinique/assets/images/logo_ishin.svg" style="width:40px;height:40px;">
  Clinique Ishin Ashina — Initialisation des données démo
</h1>
<div class="box">
  <?php foreach ($log as $entry): ?>
  <div class="<?= $entry[0] ?>"><?= $entry[1] ?></div>
  <?php endforeach; ?>
  <a class="btn" href="<?= BASE_URL ?>/index.php">→ Aller à la connexion</a>
</div>
<p style="margin-top:1.5rem;color:#7a92a4;font-size:0.8rem;">
  ⚠ Supprimez ce fichier avant toute mise en production.
</p>
</body>
</html>
