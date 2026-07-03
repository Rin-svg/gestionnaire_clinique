<?php
// ============================================================
//  modules/consultations.php — Consultations & Ordonnances XML
//  Diagnostic détaillé + prescriptions médicales complètes
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['medecin', 'admin']);

$pdo    = Database::getInstance();
$msg    = ''; $err = '';
$action = $_GET['action'] ?? 'liste';

// ── CREATE CONSULTATION ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_form'])) {
    csrf_verify();

    if ($_POST['action_form'] === 'create_consultation') {
        $rdv_id  = (int)$_POST['rendez_vous_id'];

        // Champs détaillés
        $motif          = trim($_POST['motif_consultation']  ?? '');
        $symptomes      = trim($_POST['symptomes']           ?? '');
        $antecedents    = trim($_POST['antecedents']         ?? '');
        $allergies      = trim($_POST['allergies']           ?? '');
        $examen_clinique= trim($_POST['examen_clinique']     ?? '');
        $diagnostic     = trim($_POST['diagnostic']          ?? '');
        $examens_dem    = trim($_POST['examens_demandes']    ?? '');
        $conclusion     = trim($_POST['conclusion']          ?? '');
        $prochain_rdv   = trim($_POST['prochain_rdv']        ?? '');

        // Constantes vitales
        $tension        = trim($_POST['tension']             ?? '');
        $temp           = trim($_POST['temperature']         ?? '');
        $poids          = trim($_POST['poids']               ?? '');
        $taille         = trim($_POST['taille']              ?? '');
        $fc             = trim($_POST['frequence_cardiaque'] ?? '');
        $spo2           = trim($_POST['saturation_o2']       ?? '');
        $glycemie       = trim($_POST['glycemie']            ?? '');

        // Médicaments
        $med_noms        = $_POST['med_nom']        ?? [];
        $med_doses       = $_POST['med_dose']       ?? [];
        $med_posologies  = $_POST['med_posologie']  ?? [];
        $med_durees      = $_POST['med_duree']      ?? [];
        $med_voies       = $_POST['med_voie']       ?? [];
        $med_notes       = $_POST['med_note']       ?? [];

        if (!$rdv_id) {
            $err = 'Rendez-vous obligatoire.';
        } elseif (!$diagnostic) {
            $err = 'Le diagnostic est obligatoire.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO consultations
                       (rendez_vous_id, motif_consultation, symptomes, antecedents, allergies,
                        examen_clinique, diagnostic, examens_demandes, conclusion, prochain_rdv,
                        tension, temperature, poids, taille, frequence_cardiaque, saturation_o2, glycemie)
                     VALUES
                       (:rdv, :motif, :sym, :ant, :all,
                        :exam, :diag, :exd, :conc, :prdv,
                        :ten, :temp, :poids, :taille, :fc, :spo2, :glyc)"
                );
                $stmt->execute([
                    ':rdv'   => $rdv_id,
                    ':motif' => $motif,
                    ':sym'   => $symptomes,
                    ':ant'   => $antecedents,
                    ':all'   => $allergies,
                    ':exam'  => $examen_clinique,
                    ':diag'  => $diagnostic,
                    ':exd'   => $examens_dem,
                    ':conc'  => $conclusion,
                    ':prdv'  => $prochain_rdv,
                    ':ten'   => $tension,
                    ':temp'  => $temp   ?: null,
                    ':poids' => $poids  ?: null,
                    ':taille'=> $taille ?: null,
                    ':fc'    => $fc     ?: null,
                    ':spo2'  => $spo2   ?: null,
                    ':glyc'  => $glycemie ?: null,
                ]);
                $consult_id = (int)$pdo->lastInsertId();

                // Marquer RDV honoré
                $pdo->prepare("UPDATE rendez_vous SET statut='honore' WHERE id=:id")
                    ->execute([':id' => $rdv_id]);

                // Générer ordonnance XML si médicaments saisis
                if (!empty(array_filter($med_noms))) {
                    $info = $pdo->prepare(
                        "SELECT p.nom AS p_nom, p.prenom AS p_prenom, p.date_naissance,
                                p.num_secu, p.groupe_sanguin, p.allergies_connues,
                                u.nom AS m_nom, u.prenom AS m_prenom,
                                u.specialite, u.num_ordre
                         FROM rendez_vous r
                         JOIN patients      p ON p.id = r.patient_id
                         JOIN utilisateurs  u ON u.id = r.medecin_id
                         WHERE r.id = :id"
                    );
                    $info->execute([':id' => $rdv_id]);
                    $info = $info->fetch();

                    $dom  = new DOMDocument('1.0', 'UTF-8');
                    $dom->formatOutput = true;
                    $root = $dom->createElement('ordonnance');
                    $root->setAttribute('date',    date('Y-m-d'));
                    $root->setAttribute('version', '2.0');
                    $dom->appendChild($root);

                    // Clinique
                    $cli = $dom->createElement('clinique');
                    $cli->appendChild($dom->createElement('nom',       'Clinique Ishin Ashina'));
                    $root->appendChild($cli);

                    // Médecin
                    $med_el = $dom->createElement('medecin');
                    $med_el->appendChild($dom->createElement('nom',       htmlspecialchars($info['m_nom'])));
                    $med_el->appendChild($dom->createElement('prenom',    htmlspecialchars($info['m_prenom'])));
                    $med_el->appendChild($dom->createElement('specialite',htmlspecialchars($info['specialite'] ?? '')));
                    $med_el->appendChild($dom->createElement('num_ordre', htmlspecialchars($info['num_ordre'] ?? '')));
                    $root->appendChild($med_el);

                    // Patient
                    $pat_el = $dom->createElement('patient');
                    $pat_el->appendChild($dom->createElement('nom',            htmlspecialchars($info['p_nom'])));
                    $pat_el->appendChild($dom->createElement('prenom',         htmlspecialchars($info['p_prenom'])));
                    $pat_el->appendChild($dom->createElement('date_naissance', $info['date_naissance']));
                    $pat_el->appendChild($dom->createElement('num_secu',       $info['num_secu']));
                    if ($info['groupe_sanguin'])  $pat_el->appendChild($dom->createElement('groupe_sanguin', $info['groupe_sanguin']));
                    if ($info['allergies_connues']) $pat_el->appendChild($dom->createElement('allergies', htmlspecialchars($info['allergies_connues'])));
                    $root->appendChild($pat_el);

                    // Constantes
                    $const = $dom->createElement('constantes');
                    if ($tension) $const->appendChild($dom->createElement('tension',    $tension));
                    if ($temp)    $const->appendChild($dom->createElement('temperature',$temp));
                    if ($poids)   $const->appendChild($dom->createElement('poids',      $poids));
                    if ($taille)  $const->appendChild($dom->createElement('taille',     $taille));
                    if ($fc)      $const->appendChild($dom->createElement('freq_cardiaque', $fc));
                    if ($spo2)    $const->appendChild($dom->createElement('saturation_o2',  $spo2));
                    if ($glycemie)$const->appendChild($dom->createElement('glycemie',   $glycemie));
                    $root->appendChild($const);

                    // Diagnostic détaillé
                    $diag_el = $dom->createElement('diagnostic_complet');
                    $diag_el->appendChild($dom->createElement('motif',           htmlspecialchars($motif)));
                    $diag_el->appendChild($dom->createElement('symptomes',       htmlspecialchars($symptomes)));
                    $diag_el->appendChild($dom->createElement('examen_clinique', htmlspecialchars($examen_clinique)));
                    $diag_el->appendChild($dom->createElement('diagnostic',      htmlspecialchars($diagnostic)));
                    $diag_el->appendChild($dom->createElement('conclusion',      htmlspecialchars($conclusion)));
                    if ($examens_dem) $diag_el->appendChild($dom->createElement('examens_demandes', htmlspecialchars($examens_dem)));
                    $root->appendChild($diag_el);

                    // Prescriptions
                    $presc = $dom->createElement('prescriptions');
                    foreach ($med_noms as $i => $nom_med) {
                        if (!trim($nom_med)) continue;
                        $ligne = $dom->createElement('medicament');
                        $ligne->setAttribute('numero', (string)($i + 1));
                        $ligne->appendChild($dom->createElement('denomination', htmlspecialchars(trim($nom_med))));
                        $ligne->appendChild($dom->createElement('dosage',       htmlspecialchars(trim($med_doses[$i]      ?? ''))));
                        $ligne->appendChild($dom->createElement('posologie',    htmlspecialchars(trim($med_posologies[$i]  ?? ''))));
                        $ligne->appendChild($dom->createElement('voie',         htmlspecialchars(trim($med_voies[$i]       ?? 'Orale'))));
                        if (trim($med_durees[$i] ?? '')) {
                            $ligne->appendChild($dom->createElement('duree_jours', htmlspecialchars(trim($med_durees[$i]))));
                        }
                        if (trim($med_notes[$i] ?? '')) {
                            $ligne->appendChild($dom->createElement('note_medecin', htmlspecialchars(trim($med_notes[$i]))));
                        }
                        $presc->appendChild($ligne);
                    }
                    $root->appendChild($presc);

                    if ($prochain_rdv) {
                        $root->appendChild($dom->createElement('prochain_rdv', htmlspecialchars($prochain_rdv)));
                    }

                    $xml_str   = $dom->saveXML();
                    $signature = hash('sha256', $xml_str . $_SESSION['user_id'] . date('Y-m-d'));

                    $pdo->prepare(
                        "INSERT INTO ordonnances (consultation_id, contenu_xml, cle_signature)
                         VALUES (:cid, :xml, :sig)"
                    )->execute([':cid'=>$consult_id, ':xml'=>$xml_str, ':sig'=>$signature]);
                }

                audit_log('CREATE', 'consultations', $consult_id);
                header('Location: ' . BASE_URL . '/modules/consultations.php?id=' . $consult_id . '&created=1');
                exit();

            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $err = 'Une consultation existe déjà pour ce rendez-vous.';
                } else {
                    error_log($e->getMessage());
                    $err = 'Erreur lors de l\'enregistrement : ' . $e->getMessage();
                }
            }
        }
    }
}

// ── Détail d'une consultation ─────────────────────────────
if (isset($_GET['id'])) {
    $cid  = (int)$_GET['id'];
    $stmt = $pdo->prepare(
        "SELECT c.*, r.date_heure, r.patient_id,
                p.nom AS p_nom, p.prenom AS p_prenom,
                p.date_naissance, p.num_secu,
                p.groupe_sanguin, p.allergies_connues,
                u.nom AS m_nom, u.prenom AS m_prenom, u.specialite
         FROM consultations c
         JOIN rendez_vous   r ON r.id = c.rendez_vous_id
         JOIN patients      p ON p.id = r.patient_id
         JOIN utilisateurs  u ON u.id = r.medecin_id
         WHERE c.id = :id"
    );
    $stmt->execute([':id' => $cid]);
    $consult = $stmt->fetch();

    if ($consult) {
        $ordo_stmt = $pdo->prepare("SELECT * FROM ordonnances WHERE consultation_id=:id");
        $ordo_stmt->execute([':id' => $cid]);
        $ordo = $ordo_stmt->fetch();

        $medicaments = [];
        if ($ordo && !empty($ordo['contenu_xml'])) {
            try {
                $xmlDoc = new DOMDocument();
                $xmlDoc->loadXML($ordo['contenu_xml']);
                foreach ($xmlDoc->getElementsByTagName('medicament') as $m) {
                    $medicaments[] = [
                        'nom'      => $m->getElementsByTagName('denomination')[0]->textContent ?? '',
                        'dosage'   => $m->getElementsByTagName('dosage')[0]->textContent       ?? '',
                        'posologie'=> $m->getElementsByTagName('posologie')[0]->textContent    ?? '',
                        'voie'     => $m->getElementsByTagName('voie')[0]->textContent         ?? '',
                        'duree'    => $m->getElementsByTagName('duree_jours')[0]->textContent  ?? '',
                        'note'     => $m->getElementsByTagName('note_medecin')[0]->textContent ?? '',
                    ];
                }
            } catch (Exception $e) {}
        }

        $page_title  = 'Consultation #' . $cid;
        $bg_image    = 'bg_consultation.jpg';
        $active_menu = 'consultations';
        require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">
<div class="container">

  <!-- Breadcrumb -->
  <div style="padding:1.5rem 0 0;font-size:0.8rem;color:var(--c-text-dim);">
    <a href="<?= BASE_URL ?>/modules/consultations.php">Consultations</a> /
    <a href="<?= BASE_URL ?>/modules/dossier_patient.php?id=<?= $consult['patient_id'] ?>">
      <?= xss($consult['p_nom'] . ' ' . $consult['p_prenom']) ?>
    </a> /
    <span style="color:var(--c-ivory)">Consultation #<?= $cid ?></span>
  </div>

  <div class="page-hero" style="padding-top:1rem">
    <h1 class="page-hero-title">Consultation <span>#<?= $cid ?></span></h1>
    <p class="page-hero-sub">
      <?= date('d/m/Y à H:i', strtotime($consult['date_visite'])) ?>
      · Dr <?= xss($consult['m_prenom'].' '.$consult['m_nom']) ?>
      (<?= xss($consult['specialite'] ?? 'Médecin') ?>)
      · <?= xss($consult['p_nom'] . ' ' . $consult['p_prenom']) ?>
    </p>
  </div>

  <?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success">✔ Consultation enregistrée avec succès.</div>
  <?php endif; ?>

  <!-- Constantes vitales -->
  <div class="card animate-in mb-3">
    <div class="card-header">
      <div class="card-title" style="font-size:1.1rem">🩺 Constantes vitales</div>
    </div>
    <div style="display:flex;gap:1rem;flex-wrap:wrap;">
      <?php
      $vitals = [
        ['Tension',       $consult['tension'],           '🫀', 'teal'],
        ['Température',   $consult['temperature'].'°C',  '🌡', 'amber'],
        ['Poids',         $consult['poids'].' kg',       '⚖', 'green'],
        ['Taille',        ($consult['taille'] ?? null) ? $consult['taille'].' cm' : null, '📏', 'info'],
        ['Fréq. cardiaque', ($consult['frequence_cardiaque'] ?? null) ? $consult['frequence_cardiaque'].' bpm' : null, '💓', 'teal'],
        ['SpO₂',          ($consult['saturation_o2'] ?? null) ? $consult['saturation_o2'].'%' : null, '🫁', 'green'],
        ['Glycémie',      ($consult['glycemie'] ?? null) ? $consult['glycemie'].' g/L' : null, '🧪', 'amber'],
      ];
      $colors = ['teal'=>'var(--c-teal)','amber'=>'var(--c-amber)','green'=>'var(--c-green)','info'=>'#7ab8d4'];
      foreach ($vitals as $v):
        if (!$v[1] || $v[1] === ' kg' || $v[1] === '°C' || $v[1] === ' cm' || $v[1] === ' bpm' || $v[1] === '%' || $v[1] === ' g/L') continue;
      ?>
      <div style="text-align:center;padding:.75rem 1.2rem;background:rgba(255,255,255,0.04);border-radius:10px;border:1px solid rgba(100,180,180,0.12);min-width:90px;">
        <div style="font-size:1.4rem;margin-bottom:.25rem;"><?= $v[2] ?></div>
        <div style="font-size:1.2rem;font-weight:700;color:<?= $colors[$v[3]] ?>;font-family:'Cormorant Garamond',serif;"><?= xss($v[1]) ?></div>
        <div style="font-size:.68rem;color:var(--c-text-dim);margin-top:.15rem;"><?= $v[0] ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Diagnostic complet -->
  <div class="grid-2 mb-3">

    <div class="card animate-in">
      <div class="card-header">
        <div class="card-title" style="font-size:1.1rem">📋 Rapport clinique</div>
      </div>

      <?php
      $sections = [
        ['Motif de consultation',  $consult['motif_consultation']  ?? null, '🎯'],
        ['Symptômes rapportés',    $consult['symptomes'],                   '💬'],
        ['Antécédents',            $consult['antecedents']         ?? null, '📂'],
        ['Allergies',              $consult['allergies']           ?? null, '⚠'],
        ['Examen clinique',        $consult['examen_clinique']     ?? null, '🔬'],
      ];
      foreach ($sections as $s):
        if (!$s[1]) continue;
      ?>
      <div style="margin-bottom:1rem;padding:.75rem;background:rgba(255,255,255,0.03);border-radius:8px;border:1px solid rgba(100,180,180,0.08);">
        <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--c-text-dim);margin-bottom:.35rem;">
          <?= $s[2] ?> <?= $s[0] ?>
        </div>
        <div style="font-size:.88rem;color:var(--c-text);line-height:1.55;"><?= xss($s[1]) ?></div>
      </div>
      <?php endforeach; ?>

      <!-- Diagnostic principal -->
      <div style="padding:.85rem;background:rgba(78,205,196,0.08);border-radius:8px;border:1px solid rgba(78,205,196,0.2);margin-bottom:.75rem;">
        <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--c-teal);margin-bottom:.35rem;">🩻 Diagnostic principal</div>
        <div style="font-size:.95rem;font-weight:600;color:var(--c-ivory);line-height:1.55;"><?= xss($consult['diagnostic']) ?></div>
      </div>

      <?php if (!empty($consult['examens_demandes'])): ?>
      <div style="padding:.75rem;background:rgba(240,185,66,0.07);border-radius:8px;border:1px solid rgba(240,185,66,0.18);margin-bottom:.75rem;">
        <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--c-amber);margin-bottom:.35rem;">🧫 Examens demandés</div>
        <div style="font-size:.88rem;color:var(--c-text);"><?= xss($consult['examens_demandes']) ?></div>
      </div>
      <?php endif; ?>

      <?php if (!empty($consult['conclusion'])): ?>
      <div style="padding:.75rem;background:rgba(82,201,122,0.07);border-radius:8px;border:1px solid rgba(82,201,122,0.18);">
        <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--c-green);margin-bottom:.35rem;">✅ Conclusion & Conduite à tenir</div>
        <div style="font-size:.88rem;color:var(--c-text);"><?= xss($consult['conclusion']) ?></div>
      </div>
      <?php endif; ?>

      <?php if (!empty($consult['prochain_rdv'])): ?>
      <div style="margin-top:.75rem;font-size:.82rem;color:var(--c-text-dim);">
        🗓 Prochain RDV conseillé : <strong style="color:var(--c-ivory)"><?= xss($consult['prochain_rdv']) ?></strong>
      </div>
      <?php endif; ?>
    </div>

    <!-- Ordonnance -->
    <div class="card animate-in">
      <div class="card-header">
        <div class="card-title" style="font-size:1.1rem">💊 Ordonnance</div>
        <?php if ($ordo): ?>
        <a href="<?= BASE_URL ?>/modules/ordonnance_print.php?consultation_id=<?= $cid ?>"
           target="_blank" class="btn btn-primary btn-sm">🖨 Imprimer</a>
        <?php endif; ?>
      </div>

      <?php if (empty($medicaments)): ?>
        <p class="text-dim text-sm">Aucun médicament prescrit pour cette consultation.</p>
      <?php else: ?>
      <?php foreach ($medicaments as $i => $med): ?>
      <div style="padding:.9rem;background:rgba(255,255,255,0.03);border:1px solid rgba(100,180,180,0.1);border-radius:8px;margin-bottom:.65rem;border-left:3px solid var(--c-teal);">
        <div style="display:flex;align-items:baseline;gap:.5rem;margin-bottom:.3rem;">
          <span style="font-size:.72rem;font-weight:700;background:var(--c-teal);color:#051015;border-radius:3px;padding:.05rem .35rem;"><?= $i+1 ?></span>
          <span style="font-weight:700;color:var(--c-ivory);font-size:.95rem;"><?= xss($med['nom']) ?></span>
          <?php if ($med['dosage']): ?>
          <span style="font-size:.82rem;color:var(--c-teal);">– <?= xss($med['dosage']) ?></span>
          <?php endif; ?>
        </div>
        <?php if ($med['posologie']): ?>
        <div style="font-size:.82rem;color:var(--c-text);margin-bottom:.2rem;">📋 <?= xss($med['posologie']) ?></div>
        <?php endif; ?>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;font-size:.75rem;color:var(--c-text-dim);">
          <?php if ($med['voie']): ?><span>💊 Voie <?= xss($med['voie']) ?></span><?php endif; ?>
          <?php if ($med['duree']): ?><span>📅 <?= xss($med['duree']) ?> jours</span><?php endif; ?>
          <?php if ($med['note']): ?><span style="color:var(--c-amber);">⚠ <?= xss($med['note']) ?></span><?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if ($ordo): ?>
      <div style="margin-top:.75rem;padding:.6rem;background:rgba(0,0,0,0.2);border-radius:6px;font-size:.68rem;color:var(--c-text-dim);">
        🔒 Signature : <code style="word-break:break-all;"><?= xss(substr($ordo['cle_signature'],0,40)) ?>…</code>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
        require_once __DIR__ . '/../includes/footer.php';
        exit();
    }
}

// ── Formulaire nouvelle consultation ─────────────────────
if ($action === 'nouveau' || isset($_GET['rdv_id'])) {
    $rdv_id = (int)($_GET['rdv_id'] ?? 0);
    $rdv    = null;

    if ($rdv_id) {
        $stmt = $pdo->prepare(
            "SELECT r.*, p.nom AS p_nom, p.prenom AS p_prenom,
                    p.date_naissance, p.groupe_sanguin,
                    p.antecedents_perso, p.allergies_connues
             FROM rendez_vous r
             JOIN patients p ON p.id = r.patient_id
             WHERE r.id = :id AND r.statut = 'attente'"
        );
        $stmt->execute([':id' => $rdv_id]);
        $rdv = $stmt->fetch();
    }

    $rdvs_dispo = [];
    if (!$rdv_id) {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.date_heure, p.nom, p.prenom
             FROM rendez_vous r
             JOIN patients p ON p.id = r.patient_id
             WHERE r.medecin_id = :mid AND r.statut = 'attente'
             ORDER BY r.date_heure ASC LIMIT 30"
        );
        $stmt->execute([':mid' => $_SESSION['user_id']]);
        $rdvs_dispo = $stmt->fetchAll();
    }

    $page_title  = 'Nouvelle Consultation';
    $bg_image    = 'bg_consultation.jpg';
    $active_menu = 'consultations';
    require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">
<style>
.section-divider {
  display:flex;align-items:center;gap:.75rem;
  margin:1.5rem 0 1rem;
  font-size:.72rem;font-weight:700;text-transform:uppercase;
  letter-spacing:.08em;color:var(--c-teal);
}
.section-divider::after {
  content:'';flex:1;height:1px;
  background:linear-gradient(90deg,rgba(78,205,196,.3),transparent);
}
.med-card {
  background:rgba(78,205,196,.04);
  border:1px solid rgba(78,205,196,.18);
  border-left:3px solid var(--c-teal);
  border-radius:10px;
  padding:1rem;
  margin-bottom:.75rem;
  position:relative;
}
.med-card .btn-remove {
  position:absolute;top:.6rem;right:.6rem;
  background:rgba(224,92,92,.15);color:var(--c-red);
  border:none;border-radius:5px;padding:.2rem .5rem;
  cursor:pointer;font-size:.8rem;transition:background .2s;
}
.med-card .btn-remove:hover { background:var(--c-red);color:white; }
</style>

<div class="container" style="max-width:900px;">
  <div class="page-hero">
    <h1 class="page-hero-title">Nouvelle <span>Consultation</span></h1>
    <p class="page-hero-sub">Saisie complète : anamnèse, examen clinique, diagnostic, ordonnance.</p>
  </div>

  <?php if ($err): ?><div class="alert alert-error">⚠ <?= xss($err) ?></div><?php endif; ?>

  <form method="POST" id="form-consultation">
    <input type="hidden" name="csrf_token"  value="<?= csrf_token() ?>">
    <input type="hidden" name="action_form" value="create_consultation">

    <!-- ── RDV ── -->
    <?php if ($rdv): ?>
    <div class="alert alert-info mb-3" style="align-items:center;">
      <span style="font-size:1.2rem">📋</span>
      <div>
        Patient : <strong><?= xss($rdv['p_nom'].' '.$rdv['p_prenom']) ?></strong>
        · RDV le <?= date('d/m/Y à H:i', strtotime($rdv['date_heure'])) ?>
        <?php if (!empty($rdv['groupe_sanguin'])): ?>
        · Groupe : <strong><?= xss($rdv['groupe_sanguin']) ?></strong>
        <?php endif; ?>
      </div>
    </div>
    <input type="hidden" name="rendez_vous_id" value="<?= $rdv_id ?>">
    <?php else: ?>
    <div class="card mb-3">
      <div class="form-group" style="margin:0">
        <label class="form-label">Rendez-vous *</label>
        <select name="rendez_vous_id" class="form-control" required>
          <option value="">— Sélectionner un RDV en attente —</option>
          <?php foreach ($rdvs_dispo as $r): ?>
          <option value="<?= $r['id'] ?>"><?= date('d/m/Y H:i', strtotime($r['date_heure'])) ?> — <?= xss($r['nom'].' '.$r['prenom']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php endif; ?>

    <!-- ══ 1. CONSTANTES VITALES ══ -->
    <div class="card mb-3 animate-in">
      <div class="section-divider">🩺 Constantes vitales</div>
      <div class="form-row-3">
        <div class="form-group">
          <label class="form-label">Tension artérielle</label>
          <input type="text" name="tension" class="form-control" placeholder="ex: 120/80 mmHg">
        </div>
        <div class="form-group">
          <label class="form-label">Température (°C)</label>
          <input type="number" name="temperature" class="form-control" step="0.1" min="35" max="42" placeholder="37.0">
        </div>
        <div class="form-group">
          <label class="form-label">Poids (kg)</label>
          <input type="number" name="poids" class="form-control" step="0.1" min="1" placeholder="70">
        </div>
        <div class="form-group">
          <label class="form-label">Taille (cm)</label>
          <input type="number" name="taille" class="form-control" step="0.1" min="50" max="250" placeholder="170">
        </div>
        <div class="form-group">
          <label class="form-label">Fréquence cardiaque (bpm)</label>
          <input type="number" name="frequence_cardiaque" class="form-control" min="30" max="250" placeholder="70">
        </div>
        <div class="form-group">
          <label class="form-label">Saturation O₂ (%)</label>
          <input type="number" name="saturation_o2" class="form-control" step="0.1" min="80" max="100" placeholder="98">
        </div>
        <div class="form-group">
          <label class="form-label">Glycémie (g/L)</label>
          <input type="number" name="glycemie" class="form-control" step="0.01" min="0" placeholder="0.90">
        </div>
      </div>
    </div>

    <!-- ══ 2. ANAMNÈSE ══ -->
    <div class="card mb-3 animate-in">
      <div class="section-divider">💬 Anamnèse</div>
      <div class="form-group">
        <label class="form-label">Motif de consultation *</label>
        <input type="text" name="motif_consultation" class="form-control" required
          placeholder="ex: Douleurs thoraciques, contrôle annuel, fièvre persistante...">
      </div>
      <div class="form-group">
        <label class="form-label">Symptômes rapportés par le patient</label>
        <textarea name="symptomes" class="form-control" rows="3"
          placeholder="Décrire précisément les symptômes : localisation, intensité (EVA /10), durée, facteurs aggravants/soulageants, signes associés..."><?= xss($rdv['antecedents_perso'] ?? '') ?></textarea>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Antécédents médicaux / chirurgicaux</label>
          <textarea name="antecedents" class="form-control" rows="3"
            placeholder="HTA, diabète type 2, appendicectomie 2010, ATCD familiaux..."><?= xss($rdv['antecedents_perso'] ?? '') ?></textarea>
        </div>
        <div class="form-group">
          <label class="form-label">Allergies connues</label>
          <textarea name="allergies" class="form-control" rows="3"
            placeholder="Pénicilline (urticaire), AINS, latex, arachides..."><?= xss($rdv['allergies_connues'] ?? '') ?></textarea>
        </div>
      </div>
    </div>

    <!-- ══ 3. EXAMEN CLINIQUE ══ -->
    <div class="card mb-3 animate-in">
      <div class="section-divider">🔬 Examen clinique</div>
      <div class="form-group">
        <label class="form-label">Résultats de l'examen physique</label>
        <textarea name="examen_clinique" class="form-control" rows="5"
          placeholder="Ex: Auscultation cardiaque : rythme régulier, pas de souffle audible. Auscultation pulmonaire : murmure vésiculaire présent bilatéralement, pas de râles. Abdomen souple, non douloureux à la palpation. Pas d'hépatomégalie ni splénomégalie. Œdèmes des membres inférieurs absents. Examen neurologique sans anomalie. Peau et muqueuses normalement colorées et hydratées..."></textarea>
      </div>
    </div>

    <!-- ══ 4. DIAGNOSTIC ══ -->
    <div class="card mb-3 animate-in">
      <div class="section-divider">🩻 Diagnostic & Conclusion</div>
      <div class="form-group">
        <label class="form-label">Diagnostic principal * <span style="color:var(--c-teal)">(CIM-10 si applicable)</span></label>
        <textarea name="diagnostic" class="form-control" rows="4" required
          placeholder="Ex: Hypertension artérielle essentielle de stade 2 (CIM-10 : I10) — TA à 158/95 mmHg confirmée à 3 reprises. Facteurs de risque associés : surpoids (IMC 28), sédentarité, tabagisme actif (10 PA). Absence de retentissement organique à ce stade. Bilan lipidique à contrôler..."></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Examens complémentaires demandés</label>
        <textarea name="examens_demandes" class="form-control" rows="3"
          placeholder="Ex: NFS, CRP, ionogramme sanguin, créatininémie, glycémie à jeun, bilan lipidique, ECG de repos, fond d'œil..."></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Conclusion & Conduite à tenir</label>
        <textarea name="conclusion" class="form-control" rows="3"
          placeholder="Ex: Mise sous traitement antihypertenseur. Mesures hygiéno-diététiques : réduction sel < 6g/j, activité physique 30 min/j, arrêt tabac conseillé. Contrôle TA à domicile. Réévaluation dans 4 semaines..."></textarea>
      </div>
      <div class="form-group">
        <label class="form-label">Prochain rendez-vous conseillé</label>
        <input type="text" name="prochain_rdv" class="form-control"
          placeholder="ex: Dans 4 semaines pour contrôle tension, ou après résultats biologie">
      </div>
    </div>

    <!-- ══ 5. ORDONNANCE ══ -->
    <div class="card mb-3 animate-in">
      <div class="section-divider">💊 Ordonnance médicale</div>

      <div id="ordo-lines"></div>

      <button type="button" class="btn btn-secondary" onclick="ajouterMedicament()" style="width:100%;justify-content:center;border-style:dashed;">
        + Ajouter un médicament
      </button>
    </div>

    <!-- ══ Boutons ══ -->
    <div style="display:flex;gap:.75rem;margin-bottom:3rem;">
      <button type="submit" class="btn btn-primary" style="padding:.8rem 2rem;">
        ✔ Enregistrer la consultation
      </button>
      <a href="<?= BASE_URL ?>/modules/consultations.php" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</div>

<script>
let medCount = 0;

function ajouterMedicament() {
  medCount++;
  const container = document.getElementById('ordo-lines');
  const div = document.createElement('div');
  div.className = 'med-card';
  div.id = 'med-' + medCount;
  div.innerHTML = `
    <button type="button" class="btn-remove" onclick="document.getElementById('med-${medCount}').remove()">✕</button>
    <div style="font-size:.72rem;font-weight:700;color:var(--c-teal);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.75rem;">
      Médicament ${medCount}
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Dénomination (DCI) *</label>
        <input type="text" class="form-control" name="med_nom[]" required
          placeholder="ex: Amlodipine, Metformine, Amoxicilline...">
      </div>
      <div class="form-group">
        <label class="form-label">Dosage</label>
        <input type="text" class="form-control" name="med_dose[]"
          placeholder="ex: 5 mg, 500 mg, 1 g">
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Posologie</label>
        <input type="text" class="form-control" name="med_posologie[]"
          placeholder="ex: 1 comprimé matin et soir au repas">
      </div>
      <div class="form-group">
        <label class="form-label">Voie d'administration</label>
        <select class="form-control" name="med_voie[]">
          <option value="Orale">Orale</option>
          <option value="Injectable">Injectable (IV/IM/SC)</option>
          <option value="Cutanée">Cutanée / Topique</option>
          <option value="Inhalée">Inhalée</option>
          <option value="Sublinguale">Sublinguale</option>
          <option value="Rectale">Rectale</option>
          <option value="Oculaire">Oculaire</option>
          <option value="Nasale">Nasale</option>
          <option value="Transdermique">Transdermique</option>
        </select>
      </div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Durée du traitement (jours)</label>
        <input type="number" class="form-control" name="med_duree[]" min="1" max="365"
          placeholder="ex: 7, 30, 90">
      </div>
      <div class="form-group">
        <label class="form-label">Note / Précaution</label>
        <input type="text" class="form-control" name="med_note[]"
          placeholder="ex: Surveiller TA, éviter alcool, ne pas conduire...">
      </div>
    </div>
  `;
  container.appendChild(div);
  div.querySelector('input[name="med_nom[]"]').focus();
}

// Ajouter une ligne vide par défaut
document.addEventListener('DOMContentLoaded', ajouterMedicament);
</script>
<?php
    require_once __DIR__ . '/../includes/footer.php';
    exit();
}

// ── LISTE consultations ────────────────────────────────────
$where = has_role(['admin']) ? '' : ' AND r.medecin_id = ' . (int)$_SESSION['user_id'];
$consults = $pdo->query(
    "SELECT c.id, c.motif_consultation, c.diagnostic, c.date_visite,
            p.nom AS p_nom, p.prenom AS p_prenom,
            u.nom AS m_nom, u.prenom AS m_prenom,
            (SELECT COUNT(*) FROM ordonnances o WHERE o.consultation_id=c.id) AS has_ordo
     FROM consultations c
     JOIN rendez_vous r  ON r.id = c.rendez_vous_id
     JOIN patients p     ON p.id = r.patient_id
     JOIN utilisateurs u ON u.id = r.medecin_id
     WHERE 1=1 $where
     ORDER BY c.date_visite DESC LIMIT 40"
)->fetchAll();

$page_title  = 'Consultations';
$bg_image    = 'bg_consultation.jpg';
$active_menu = 'consultations';
require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">
<div class="container">
  <div class="page-hero">
    <h1 class="page-hero-title">Mes <span>Consultations</span></h1>
    <p class="page-hero-sub">Historique des consultations et accès aux ordonnances.</p>
  </div>

  <div class="card animate-in">
    <div class="card-header">
      <div class="card-title">Consultations récentes</div>
      <a href="?action=nouveau" class="btn btn-primary btn-sm">+ Nouvelle consultation</a>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Date</th><th>Patient</th><th>Médecin</th><th>Motif</th><th>Diagnostic</th><th>Ordo</th><th></th></tr>
        </thead>
        <tbody>
          <?php if (empty($consults)): ?>
          <tr><td colspan="7" class="text-center text-dim" style="padding:2rem">
            Aucune consultation. <a href="?action=nouveau">Créer →</a>
          </td></tr>
          <?php else: ?>
          <?php foreach ($consults as $c): ?>
          <tr onclick="window.location='?id=<?= $c['id'] ?>'">
            <td><?= date('d/m/Y', strtotime($c['date_visite'])) ?></td>
            <td><strong><?= xss($c['p_nom'].' '.$c['p_prenom']) ?></strong></td>
            <td class="text-dim">Dr <?= xss($c['m_nom']) ?></td>
            <td class="text-sm text-dim"><?= $c['motif_consultation'] ? xss(mb_substr($c['motif_consultation'],0,35)).'…' : '—' ?></td>
            <td class="text-sm"><?= $c['diagnostic'] ? xss(mb_substr($c['diagnostic'],0,50)).'…' : '<span class="text-dim">—</span>' ?></td>
            <td><?= $c['has_ordo'] ? '<span class="badge badge-success">✔ Oui</span>' : '<span class="badge badge-warning">Non</span>' ?></td>
            <td onclick="event.stopPropagation()">
              <a href="?id=<?= $c['id'] ?>" class="btn btn-secondary btn-sm">Voir →</a>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
