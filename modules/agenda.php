<?php
// ============================================================
//  modules/agenda.php — Agenda & Gestion des Rendez-vous
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['admin', 'medecin', 'secretaire']);

$pdo    = Database::getInstance();
$action = $_GET['action'] ?? 'calendrier';
$msg    = ''; $err = '';

// ── Mois affiché ─────────────────────────────────────────
$year  = (int)($_GET['year']  ?? date('Y'));
$month = (int)($_GET['month'] ?? date('m'));
if ($month < 1)  { $month = 12; $year--; }
if ($month > 12) { $month = 1;  $year++; }

// ── Liste des médecins ────────────────────────────────────
$medecins = $pdo->query(
    "SELECT id, nom, prenom FROM utilisateurs WHERE role='medecin' AND actif=1 ORDER BY nom"
)->fetchAll();

// ── Filtre médecin ────────────────────────────────────────
$filtre_medecin = (int)($_GET['medecin_id'] ?? 0);
if (!$filtre_medecin && !empty($medecins)) {
    $filtre_medecin = $medecins[0]['id'];
}

// ── CREATE RDV ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_form'])) {
    csrf_verify();
    if ($_POST['action_form'] === 'create_rdv') {
        $patient_id = (int)$_POST['patient_id'];
        $medecin_id = (int)$_POST['medecin_id'];
        $date_heure = trim($_POST['date_heure']);
        $duree      = (int)($_POST['duree_min'] ?? 30);
        $note       = trim($_POST['note'] ?? '');

        if (!$patient_id || !$medecin_id || !$date_heure) {
            $err = 'Patient, médecin et date/heure sont obligatoires.';
        } else {
            try {
                // Vérification anti-doublon (formule d'intersection)
                $fin_demande = date('Y-m-d H:i:s', strtotime($date_heure) + $duree * 60);
                $chk = $pdo->prepare(
                    "SELECT COUNT(*) FROM rendez_vous
                     WHERE medecin_id = :mid
                       AND statut != 'annule'
                       AND date_heure < :fin
                       AND DATE_ADD(date_heure, INTERVAL duree_min MINUTE) > :debut"
                );
                $chk->execute([':mid'=>$medecin_id, ':fin'=>$fin_demande, ':debut'=>$date_heure]);
                if ((int)$chk->fetchColumn() > 0) {
                    $err = 'Ce créneau est déjà occupé pour ce médecin.';
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO rendez_vous (patient_id,medecin_id,date_heure,duree_min,note)
                         VALUES (:pid,:mid,:dh,:dur,:note)"
                    );
                    $stmt->execute([
                        ':pid'  => $patient_id,
                        ':mid'  => $medecin_id,
                        ':dh'   => $date_heure,
                        ':dur'  => $duree,
                        ':note' => $note,
                    ]);
                    audit_log('CREATE', 'rendez_vous', (int)$pdo->lastInsertId());
                    $msg = 'Rendez-vous créé avec succès.';
                    $action = 'calendrier';
                }
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $err = 'Doublon : ce médecin a déjà un rendez-vous à cet horaire exact.';
                } else {
                    error_log($e->getMessage());
                    $err = 'Erreur lors de la création.';
                }
            }
        }
    }
}

// ── ANNULATION RDV ────────────────────────────────────────
if (isset($_GET['annuler']) && has_role(['admin','secretaire','medecin'])) {
    $ann_id = (int)$_GET['annuler'];
    $pdo->prepare("UPDATE rendez_vous SET statut='annule' WHERE id=:id")->execute([':id'=>$ann_id]);
    audit_log('UPDATE', 'rendez_vous', $ann_id, 'Annulation');
    $msg = 'Rendez-vous annulé.';
}

// ── RDV du mois (pour le calendrier) ─────────────────────
$rdvs_mois = $pdo->prepare(
    "SELECT r.*, p.nom AS p_nom, p.prenom AS p_prenom
     FROM rendez_vous r
     JOIN patients p ON p.id = r.patient_id
     WHERE r.medecin_id = :mid
       AND YEAR(r.date_heure)  = :year
       AND MONTH(r.date_heure) = :month
     ORDER BY r.date_heure"
);
$rdvs_mois->execute([':mid'=>$filtre_medecin, ':year'=>$year, ':month'=>$month]);
$rdvs_mois = $rdvs_mois->fetchAll();

// Indexer par jour
$rdvs_par_jour = [];
foreach ($rdvs_mois as $r) {
    $jour = (int)date('j', strtotime($r['date_heure']));
    $rdvs_par_jour[$jour][] = $r;
}

// ── Construire le calendrier ─────────────────────────────
$premier_jour = mktime(0, 0, 0, $month, 1, $year);
$nb_jours     = (int)date('t', $premier_jour);
$debut_semaine = (int)date('N', $premier_jour); // 1=lundi, 7=dimanche

// Patients pour select
$patients_list = $pdo->query(
    "SELECT id, nom, prenom FROM patients ORDER BY nom LIMIT 200"
)->fetchAll();

$page_title  = 'Agenda';
$bg_image    = 'bg_agenda.jpg';
$active_menu = 'agenda';
require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">

<div class="container">
  <div class="page-hero">
    <h1 class="page-hero-title">Agenda <span>Médical</span></h1>
    <p class="page-hero-sub">Planification des consultations avec détection automatique des conflits horaires.</p>
  </div>

  <?php if ($msg): ?><div class="alert alert-success">✔ <?= xss($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error">⚠ <?= xss($err) ?></div><?php endif; ?>

  <!-- Barre de contrôle -->
  <div class="card mb-3 animate-in" style="padding:1rem 1.5rem;">
    <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;">
      <!-- Filtre médecin -->
      <form method="GET" style="display:flex;align-items:center;gap:0.5rem;flex:1;min-width:220px;">
        <input type="hidden" name="year"  value="<?= $year ?>">
        <input type="hidden" name="month" value="<?= $month ?>">
        <label class="form-label" style="margin:0;white-space:nowrap">Dr :</label>
        <select name="medecin_id" class="form-control" onchange="this.form.submit()">
          <?php foreach ($medecins as $m): ?>
          <option value="<?= $m['id'] ?>" <?= $filtre_medecin == $m['id'] ? 'selected' : '' ?>>
            Dr <?= xss($m['nom'] . ' ' . $m['prenom']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </form>

      <!-- Navigation mois -->
      <div style="display:flex;align-items:center;gap:0.5rem;">
        <a href="?year=<?= $month==1?$year-1:$year ?>&month=<?= $month==1?12:$month-1 ?>&medecin_id=<?= $filtre_medecin ?>"
           class="btn btn-secondary btn-sm">‹ Préc</a>
        <span style="font-family:'Cormorant Garamond',serif;font-size:1.2rem;color:var(--c-ivory);min-width:140px;text-align:center;">
          <?php
              $mois_noms = ['Janvier','Février','Mars','Avril','Mai','Juin',
              'Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
              echo $mois_noms[(int)date('n', $premier_jour) - 1] . ' ' . date('Y', $premier_jour);
          ?>
        </span>
        <a href="?year=<?= $month==12?$year+1:$year ?>&month=<?= $month==12?1:$month+1 ?>&medecin_id=<?= $filtre_medecin ?>"
           class="btn btn-secondary btn-sm">Suiv ›</a>
      </div>

      <button class="btn btn-primary btn-sm" onclick="openModal('modal-rdv')">+ Nouveau RDV</button>
    </div>
  </div>

  <!-- Calendrier -->
  <div class="card animate-in">
    <div class="agenda-grid">
      <?php
      $jours_noms = ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim'];
      foreach ($jours_noms as $j):
      ?>
      <div class="agenda-day-header"><?= $j ?></div>
      <?php endforeach; ?>

      <?php
      // Cellules vides avant le 1er
      for ($i = 1; $i < $debut_semaine; $i++):
      ?>
      <div class="agenda-cell other-month"></div>
      <?php endfor; ?>

      <?php
      $aujourd_hui = (int)date('j');
      $mois_actuel = (int)date('m');
      $annee_actuelle = (int)date('Y');

      for ($jour = 1; $jour <= $nb_jours; $jour++):
        $is_today = ($jour == $aujourd_hui && $month == $mois_actuel && $year == $annee_actuelle);
        $rdvs_jour = $rdvs_par_jour[$jour] ?? [];
        $date_str = sprintf('%04d-%02d-%02d', $year, $month, $jour);
      ?>
      <div class="agenda-cell <?= $is_today ? 'today' : '' ?>"
           onclick="preRemplirDate('<?= $date_str ?>')">
        <div class="day-num"><?= $jour ?></div>
        <?php foreach ($rdvs_jour as $r): ?>
        <span class="rdv-chip <?= $r['statut'] ?>" title="<?= xss($r['p_nom'].' '.$r['p_prenom']) ?>">
          <?= date('H:i', strtotime($r['date_heure'])) ?> <?= xss($r['p_nom']) ?>
        </span>
        <?php endforeach; ?>
      </div>
      <?php endfor; ?>

      <?php
      // Cellules après le dernier jour
      $fin_semaine = (int)date('N', mktime(0,0,0,$month,$nb_jours,$year));
      for ($i = $fin_semaine; $i < 7; $i++):
      ?>
      <div class="agenda-cell other-month"></div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- Liste du jour si RDV -->
  <?php if (!empty($rdvs_par_jour[(int)date('j')] ?? []) && $month == $mois_actuel && $year == $annee_actuelle): ?>
  <div class="card mt-3 animate-in">
    <div class="card-header">
      <div class="card-title" style="font-size:1.1rem">RDV aujourd'hui</div>
    </div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Heure</th><th>Patient</th><th>Durée</th><th>Statut</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach (($rdvs_par_jour[(int)date('j')] ?? []) as $r): ?>
        <tr>
          <td><strong style="color:var(--c-teal)"><?= date('H:i', strtotime($r['date_heure'])) ?></strong></td>
          <td><a href="<?= BASE_URL ?>/modules/dossier_patient.php?id=<?= $r['patient_id'] ?>">
            <?= xss($r['p_nom'] . ' ' . $r['p_prenom']) ?>
          </a></td>
          <td><?= $r['duree_min'] ?> min</td>
          <td>
            <?php $b=['attente'=>'warning','honore'=>'success','annule'=>'danger']; ?>
            <span class="badge badge-<?= $b[$r['statut']] ?>"><?= ucfirst($r['statut']) ?></span>
          </td>
          <td>
            <?php if ($r['statut'] === 'attente'): ?>
            <a href="?annuler=<?= $r['id'] ?>&medecin_id=<?= $filtre_medecin ?>&year=<?= $year ?>&month=<?= $month ?>"
               class="btn btn-danger btn-sm"
               onclick="return confirm('Annuler ce RDV ?')">Annuler</a>
            <?php if (has_role(['medecin'])): ?>
            <a href="<?= BASE_URL ?>/modules/consultations.php?rdv_id=<?= $r['id'] ?>"
               class="btn btn-primary btn-sm ml-1">Consulter →</a>
            <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- ── Modal : Nouveau RDV ── -->
<div class="modal-backdrop" id="modal-rdv">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Nouveau Rendez-vous</div>
      <button class="modal-close" onclick="closeModal('modal-rdv')">✕</button>
    </div>
    <form method="POST" id="form-rdv">
      <input type="hidden" name="csrf_token"  value="<?= csrf_token() ?>">
      <input type="hidden" name="action_form" value="create_rdv">

      <div class="form-group">
        <label class="form-label">Patient *</label>
        <select name="patient_id" class="form-control" required>
          <option value="">— Sélectionner un patient —</option>
          <?php
          $pre_patient = (int)($_GET['patient_id'] ?? 0);
          foreach ($patients_list as $p):
          ?>
          <option value="<?= $p['id'] ?>" <?= $pre_patient == $p['id'] ? 'selected' : '' ?>>
            <?= xss($p['nom'] . ' ' . $p['prenom']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label">Médecin *</label>
        <select name="medecin_id" class="form-control" required id="select-medecin-rdv">
          <?php foreach ($medecins as $m): ?>
          <option value="<?= $m['id'] ?>" <?= $filtre_medecin == $m['id'] ? 'selected' : '' ?>>
            Dr <?= xss($m['nom'] . ' ' . $m['prenom']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Date et heure *</label>
          <input type="datetime-local" name="date_heure" id="input-date-heure" class="form-control"
            required min="<?= date('Y-m-d\TH:i') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Durée (min)</label>
          <select name="duree_min" class="form-control">
            <option value="15">15 min</option>
            <option value="30" selected>30 min</option>
            <option value="45">45 min</option>
            <option value="60">1 heure</option>
          </select>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Note / Motif</label>
        <textarea name="note" class="form-control" placeholder="Motif de la consultation..."></textarea>
      </div>

      <!-- Zone de disponibilité AJAX -->
      <div id="zone-dispo" style="margin-bottom:1rem;min-height:30px;"></div>

      <div style="display:flex;gap:0.75rem;">
        <button type="submit" class="btn btn-primary" id="btn-submit-rdv">Confirmer le RDV</button>
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-rdv')">Annuler</button>
      </div>
    </form>
  </div>
</div>

<script>
// Vérif disponibilité à la saisie date/heure
const inputDH = document.getElementById('input-date-heure');
const zoneDispo = document.getElementById('zone-dispo');
const btnSubmit = document.getElementById('btn-submit-rdv');

if (inputDH) {
  inputDH.addEventListener('change', function() {
    const medId  = document.getElementById('select-medecin-rdv').value;
    const duree  = document.querySelector('[name="duree_min"]').value;
    const dh     = this.value;
    if (!medId || !dh) return;

    zoneDispo.innerHTML = '<span class="spinner"></span> Vérification du créneau...';
    btnSubmit.disabled  = true;

    fetch(`../ajax/check_creneau.php?medecin_id=${medId}&date_heure=${encodeURIComponent(dh)}&duree=${duree}`)
      .then(r => r.text())
      .then(xml => {
        const parser = new DOMParser();
        const doc    = parser.parseFromString(xml, 'text/xml');
        const el     = doc.getElementsByTagName('disponibilite')[0];
        if (!el) { zoneDispo.innerHTML = ''; btnSubmit.disabled = false; return; }
        const statut = el.getAttribute('status');
        if (statut === 'libre') {
          zoneDispo.innerHTML = '<div class="alert alert-success" style="margin:0">✔ Créneau disponible</div>';
          btnSubmit.disabled = false;
        } else {
          zoneDispo.innerHTML = '<div class="alert alert-error" style="margin:0">✕ Créneau occupé — choisissez un autre horaire</div>';
          btnSubmit.disabled = true;
        }
      })
      .catch(() => { zoneDispo.innerHTML = ''; btnSubmit.disabled = false; });
  });
}

// Préremplir la date en cliquant sur une cellule
function preRemplirDate(dateStr) {
  openModal('modal-rdv');
  if (inputDH) {
    inputDH.value = dateStr + 'T09:00';
  }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
