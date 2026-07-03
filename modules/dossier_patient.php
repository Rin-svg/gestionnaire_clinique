<?php
// ============================================================
//  modules/dossier_patient.php — Dossier Médical Électronique
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['admin', 'medecin', 'secretaire']);

$pdo = Database::getInstance();
$id  = (int)($_GET['id'] ?? 0);

if (!$id) {
    header('Location: ' . BASE_URL . '/modules/patients.php');
    exit();
}

// ── Charger le patient ────────────────────────────────────
$stmt = $pdo->prepare("SELECT * FROM patients WHERE id = :id");
$stmt->execute([':id' => $id]);
$patient = $stmt->fetch();

if (!$patient) {
    header('Location: ' . BASE_URL . '/modules/patients.php');
    exit();
}

audit_log('READ', 'patients', $id, 'Consultation dossier');

// ── UPDATE patient (secrétaire/admin) ─────────────────────
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_form'])) {
    csrf_verify();
    if ($_POST['action_form'] === 'update_patient') {
        try {
            $stmt = $pdo->prepare(
                "UPDATE patients SET nom=:nom, prenom=:prenom, telephone=:tel,
                 adresse_postale=:adr WHERE id=:id"
            );
            $stmt->execute([
                ':nom'  => strtoupper(trim($_POST['nom'])),
                ':prenom'=> ucfirst(strtolower(trim($_POST['prenom']))),
                ':tel'  => trim($_POST['telephone']),
                ':adr'  => trim($_POST['adresse_postale']),
                ':id'   => $id,
            ]);
            audit_log('UPDATE', 'patients', $id);
            $msg = 'Dossier mis à jour.';
            $patient = array_merge($patient, [
                'nom'=> strtoupper(trim($_POST['nom'])),
                'prenom'=>ucfirst(strtolower(trim($_POST['prenom']))),
                'telephone'=>trim($_POST['telephone']),
                'adresse_postale'=>trim($_POST['adresse_postale']),
            ]);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $err = 'Erreur lors de la mise à jour.';
        }
    }
}

// ── Rendez-vous du patient ────────────────────────────────
$rdvs = $pdo->prepare(
    "SELECT r.*, u.nom AS m_nom, u.prenom AS m_prenom
     FROM rendez_vous r
     JOIN utilisateurs u ON u.id = r.medecin_id
     WHERE r.patient_id = :pid
     ORDER BY r.date_heure DESC LIMIT 20"
);
$rdvs->execute([':pid' => $id]);
$rdvs = $rdvs->fetchAll();

// ── Consultations du patient ──────────────────────────────
$consults = $pdo->prepare(
    "SELECT c.*, r.date_heure, u.nom AS m_nom, u.prenom AS m_prenom
     FROM consultations c
     JOIN rendez_vous r ON r.id = c.rendez_vous_id
     JOIN utilisateurs u ON u.id = r.medecin_id
     WHERE r.patient_id = :pid
     ORDER BY c.date_visite DESC LIMIT 10"
);
$consults->execute([':pid' => $id]);
$consults = $consults->fetchAll();

$page_title  = 'Dossier — ' . $patient['nom'] . ' ' . $patient['prenom'];
$bg_image    = 'bg_dossier.jpg';
$active_menu = 'patients';
require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">

<div class="container">
  <!-- Breadcrumb -->
  <div style="padding:1.5rem 0 0;font-size:0.8rem;color:var(--c-text-dim);">
    <a href="<?= BASE_URL ?>/modules/patients.php">Patients</a>
    <span style="margin:0 0.5rem;opacity:0.5">/</span>
    <span style="color:var(--c-ivory)"><?= xss($patient['nom'] . ' ' . $patient['prenom']) ?></span>
  </div>

  <div class="page-hero" style="padding-top:1rem">
    <h1 class="page-hero-title">
      <?= xss($patient['nom']) ?> <span><?= xss($patient['prenom']) ?></span>
    </h1>
    <p class="page-hero-sub">
      Né(e) le <?= date('d/m/Y', strtotime($patient['date_naissance'])) ?>
      · N° Sécu : <code style="color:var(--c-teal)"><?= xss($patient['num_secu']) ?></code>
    </p>
  </div>

  <?php if ($msg): ?><div class="alert alert-success">✔ <?= xss($msg) ?></div><?php endif; ?>
  <?php if (isset($_GET['created'])): ?><div class="alert alert-success">✔ Dossier créé avec succès.</div><?php endif; ?>

  <div class="grid-aside">

    <!-- Colonne gauche : infos admin -->
    <div>
      <div class="card animate-in">
        <div class="card-header">
          <div class="card-title" style="font-size:1.1rem">Informations</div>
        </div>

        <form method="POST">
          <input type="hidden" name="csrf_token"  value="<?= csrf_token() ?>">
          <input type="hidden" name="action_form" value="update_patient">

          <div class="form-group">
            <label class="form-label">Nom</label>
            <input type="text" name="nom" class="form-control"
              value="<?= xss($patient['nom']) ?>"
              <?= !has_role(['admin','secretaire']) ? 'readonly' : '' ?>>
          </div>
          <div class="form-group">
            <label class="form-label">Prénom</label>
            <input type="text" name="prenom" class="form-control"
              value="<?= xss($patient['prenom']) ?>"
              <?= !has_role(['admin','secretaire']) ? 'readonly' : '' ?>>
          </div>
          <div class="form-group">
            <label class="form-label">Téléphone</label>
            <input type="tel" name="telephone" class="form-control"
              value="<?= xss($patient['telephone'] ?? '') ?>"
              <?= !has_role(['admin','secretaire']) ? 'readonly' : '' ?>>
          </div>
          <div class="form-group">
            <label class="form-label">Adresse</label>
            <textarea name="adresse_postale" class="form-control"
              <?= !has_role(['admin','secretaire']) ? 'readonly' : '' ?>><?= xss($patient['adresse_postale'] ?? '') ?></textarea>
          </div>

          <?php if (has_role(['admin','secretaire'])): ?>
          <button type="submit" class="btn btn-primary w-full" style="justify-content:center">
            Enregistrer les modifications
          </button>
          <?php endif; ?>
        </form>

        <!-- Actions rapides -->
        <div style="margin-top:1.25rem;display:flex;flex-direction:column;gap:0.5rem;">
          <?php if (has_role(['admin','secretaire','medecin'])): ?>
          <a href="<?= BASE_URL ?>/modules/agenda.php?patient_id=<?= $id ?>&action=nouveau"
             class="btn btn-secondary btn-sm" style="justify-content:center">+ Prendre RDV</a>
          <?php endif; ?>
          <?php if (has_role(['medecin'])): ?>
          <a href="<?= BASE_URL ?>/modules/consultations.php?patient_id=<?= $id ?>"
             class="btn btn-secondary btn-sm" style="justify-content:center">Nouvelle consultation</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Colonne droite : historique -->
    <div>

      <!-- Rendez-vous -->
      <div class="card animate-in mb-3">
        <div class="card-header">
          <div class="card-title" style="font-size:1.1rem">Rendez-vous</div>
          <span class="badge badge-info"><?= count($rdvs) ?></span>
        </div>
        <?php if (empty($rdvs)): ?>
          <p class="text-dim text-sm">Aucun rendez-vous pour ce patient.</p>
        <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Date</th><th>Médecin</th><th>Durée</th><th>Statut</th></tr></thead>
            <tbody>
              <?php foreach ($rdvs as $r): ?>
              <tr>
                <td><?= date('d/m/Y H:i', strtotime($r['date_heure'])) ?></td>
                <td>Dr <?= xss($r['m_nom']) ?></td>
                <td><?= $r['duree_min'] ?> min</td>
                <td>
                  <?php $b=['attente'=>'warning','honore'=>'success','annule'=>'danger']; $l=['attente'=>'Attente','honore'=>'Honoré','annule'=>'Annulé']; ?>
                  <span class="badge badge-<?= $b[$r['statut']] ?>"><?= $l[$r['statut']] ?></span>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- Consultations -->
      <?php if (has_role(['medecin','admin'])): ?>
      <div class="card animate-in">
        <div class="card-header">
          <div class="card-title" style="font-size:1.1rem">Historique Médical</div>
          <span class="badge badge-info"><?= count($consults) ?></span>
        </div>
        <?php if (empty($consults)): ?>
          <p class="text-dim text-sm">Aucune consultation enregistrée.</p>
        <?php else: ?>
        <?php foreach ($consults as $c): ?>
        <div style="padding:1rem;background:rgba(255,255,255,0.03);border-radius:8px;border:1px solid rgba(100,180,180,0.07);margin-bottom:0.75rem;">
          <div class="flex-between mb-2">
            <span style="font-weight:600;color:var(--c-ivory)">
              <?= date('d/m/Y', strtotime($c['date_visite'])) ?>
            </span>
            <span class="text-dim text-sm">Dr <?= xss($c['m_nom']) ?></span>
          </div>
          <?php if ($c['symptomes']): ?>
          <div class="text-sm mb-1"><span class="text-dim">Symptômes :</span> <?= xss($c['symptomes']) ?></div>
          <?php endif; ?>
          <?php if ($c['diagnostic']): ?>
          <div class="text-sm mb-1"><span class="text-dim">Diagnostic :</span> <strong style="color:var(--c-teal)"><?= xss($c['diagnostic']) ?></strong></div>
          <?php endif; ?>
          <div class="text-sm" style="display:flex;gap:1rem;color:var(--c-text-dim);">
            <?php if ($c['tension']): ?><span>🩺 <?= xss($c['tension']) ?></span><?php endif; ?>
            <?php if ($c['temperature']): ?><span>🌡 <?= xss($c['temperature']) ?>°C</span><?php endif; ?>
            <?php if ($c['poids']): ?><span>⚖ <?= xss($c['poids']) ?> kg</span><?php endif; ?>
          </div>
          <div style="margin-top:0.5rem">
            <a href="<?= BASE_URL ?>/modules/consultations.php?id=<?= $c['id'] ?>" class="btn btn-secondary btn-sm">
              Voir ordonnance →
            </a>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>

    </div><!-- /col droite -->
  </div><!-- /grid-aside -->
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
