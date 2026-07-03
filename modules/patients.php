<?php
// ============================================================
//  modules/patients.php — Gestion des patients
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['admin', 'medecin', 'secretaire']);

$pdo    = Database::getInstance();
$action = $_GET['action'] ?? 'liste';
$msg    = '';
$err    = '';

// ── CREATE ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_form'])) {
    csrf_verify();
    $action_form = $_POST['action_form'];

    if ($action_form === 'create') {
        $fields = ['num_secu','nom','prenom','date_naissance','telephone','adresse_postale'];
        $data   = [];
        foreach ($fields as $f) {
            $data[$f] = trim($_POST[$f] ?? '');
        }
        if (!$data['nom'] || !$data['prenom'] || !$data['num_secu'] || !$data['date_naissance']) {
            $err = 'Les champs Nom, Prénom, N° Sécu et Date de naissance sont obligatoires.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO patients (num_secu,nom,prenom,date_naissance,telephone,adresse_postale)
                     VALUES (:num_secu,:nom,:prenom,:ddn,:tel,:adr)"
                );
                $stmt->execute([
                    ':num_secu' => $data['num_secu'],
                    ':nom'      => strtoupper($data['nom']),
                    ':prenom'   => ucfirst(strtolower($data['prenom'])),
                    ':ddn'      => $data['date_naissance'],
                    ':tel'      => $data['telephone'],
                    ':adr'      => $data['adresse_postale'],
                ]);
                $new_id = $pdo->lastInsertId();
                audit_log('CREATE', 'patients', (int)$new_id, 'Nouveau patient : ' . $data['nom']);
                header('Location: ' . BASE_URL . '/modules/dossier_patient.php?id=' . $new_id . '&created=1');
                exit();
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $err = 'Ce numéro de sécurité sociale est déjà enregistré.';
                } else {
                    error_log($e->getMessage());
                    $err = 'Erreur lors de la création du dossier.';
                }
            }
        }
        $action = 'nouveau';
    }
}

// ── DELETE ────────────────────────────────────────────────
if (isset($_GET['delete']) && has_role(['admin'])) {
    $del_id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM patients WHERE id = :id")->execute([':id' => $del_id]);
    audit_log('DELETE', 'patients', $del_id);
    $msg = 'Patient supprimé.';
}

// ── LISTE ─────────────────────────────────────────────────
$patients = [];
if ($action === 'liste') {
    $patients = $pdo->query(
        "SELECT p.*, 
                (SELECT COUNT(*) FROM rendez_vous r WHERE r.patient_id=p.id) AS nb_rdv
         FROM patients p
         ORDER BY p.nom, p.prenom
         LIMIT 50"
    )->fetchAll();
}

$page_title  = 'Gestion des Patients';
$bg_image    = 'bg_patients.jpg';
$active_menu = 'patients';
require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">

<div class="container">
  <div class="page-hero">
    <h1 class="page-hero-title">Gestion des <span>Patients</span></h1>
    <p class="page-hero-sub">Recherche prédictive, dossiers administratifs et suivi médical.</p>
  </div>

  <?php if ($msg): ?><div class="alert alert-success">✔ <?= xss($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error">⚠ <?= xss($err) ?></div><?php endif; ?>

  <!-- ── Recherche AJAX ── -->
  <?php if ($action === 'liste'): ?>
  <div class="card mb-3 animate-in">
    <div class="card-header">
      <div>
        <div class="card-title">Recherche de patient</div>
        <div class="card-subtitle">Résultats en temps réel dès 2 caractères</div>
      </div>
      <a href="?action=nouveau" class="btn btn-primary btn-sm">+ Nouveau patient</a>
    </div>

    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input
        type="text"
        id="input-recherche"
        class="form-control"
        placeholder="Saisir le nom ou prénom du patient..."
        autocomplete="off"
      >
    </div>
    <div id="zone-resultats"></div>
  </div>

  <!-- Liste complète -->
  <div class="card animate-in">
    <div class="card-header">
      <div class="card-title">Tous les patients <span class="text-dim text-sm">(50 premiers)</span></div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Nom / Prénom</th>
            <th>Date de naissance</th>
            <th>N° Sécu</th>
            <th>Téléphone</th>
            <th>RDV</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($patients)): ?>
          <tr><td colspan="7" class="text-center text-dim" style="padding:2rem;">
            Aucun patient enregistré. <a href="?action=nouveau">Créer le premier →</a>
          </td></tr>
          <?php else: ?>
          <?php foreach ($patients as $p): ?>
          <tr onclick="window.location='<?= BASE_URL ?>/modules/dossier_patient.php?id=<?= $p['id'] ?>'">
            <td class="text-dim"><?= $p['id'] ?></td>
            <td>
              <strong><?= xss($p['nom']) ?></strong>
              <span class="text-dim"> <?= xss($p['prenom']) ?></span>
            </td>
            <td><?= date('d/m/Y', strtotime($p['date_naissance'])) ?></td>
            <td><code style="font-size:0.78rem;color:var(--c-teal)"><?= xss($p['num_secu']) ?></code></td>
            <td class="text-dim"><?= xss($p['telephone'] ?: '—') ?></td>
            <td><span class="badge badge-info"><?= $p['nb_rdv'] ?></span></td>
            <td onclick="event.stopPropagation()">
              <div style="display:flex;gap:0.4rem;">
                <a href="<?= BASE_URL ?>/modules/dossier_patient.php?id=<?= $p['id'] ?>" class="btn btn-secondary btn-sm btn-icon" title="Dossier">📋</a>
                <?php if (has_role(['admin'])): ?>
                <button class="btn btn-danger btn-sm btn-icon" title="Supprimer"
                  onclick="confirmDelete('Supprimer définitivement ce patient ?', '<?= BASE_URL ?>/modules/patients.php?delete=<?= $p['id'] ?>')">✕</button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ── Formulaire nouveau patient ── -->
  <?php elseif ($action === 'nouveau'): ?>
  <div class="card animate-in" style="max-width:720px;margin:0 auto;">
    <div class="card-header">
      <div>
        <div class="card-title">Nouveau dossier patient</div>
        <div class="card-subtitle">Saisie des données administratives</div>
      </div>
      <a href="?action=liste" class="btn btn-secondary btn-sm">← Retour</a>
    </div>

    <?php if ($err): ?><div class="alert alert-error">⚠ <?= xss($err) ?></div><?php endif; ?>

    <form method="POST" action="?action=nouveau">
      <input type="hidden" name="csrf_token"   value="<?= csrf_token() ?>">
      <input type="hidden" name="action_form"  value="create">

      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="nom">Nom *</label>
          <input id="nom" type="text" name="nom" class="form-control" required
            value="<?= xss($_POST['nom'] ?? '') ?>" placeholder="DUPONT">
        </div>
        <div class="form-group">
          <label class="form-label" for="prenom">Prénom *</label>
          <input id="prenom" type="text" name="prenom" class="form-control" required
            value="<?= xss($_POST['prenom'] ?? '') ?>" placeholder="Jean">
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label" for="num_secu">N° Sécurité Sociale * (15 chiffres)</label>
          <input id="num_secu" type="text" name="num_secu" class="form-control" required
            maxlength="15" minlength="15" pattern="\d{15}"
            value="<?= xss($_POST['num_secu'] ?? '') ?>" placeholder="185047512345612">
        </div>
        <div class="form-group">
          <label class="form-label" for="date_naissance">Date de naissance *</label>
          <input id="date_naissance" type="date" name="date_naissance" class="form-control" required
            value="<?= xss($_POST['date_naissance'] ?? '') ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label" for="telephone">Téléphone</label>
        <input id="telephone" type="tel" name="telephone" class="form-control"
          value="<?= xss($_POST['telephone'] ?? '') ?>" placeholder="06 12 34 56 78">
      </div>

      <div class="form-group">
        <label class="form-label" for="adresse_postale">Adresse postale</label>
        <textarea id="adresse_postale" name="adresse_postale" class="form-control"
          placeholder="12 rue de la Paix, 75001 Paris"><?= xss($_POST['adresse_postale'] ?? '') ?></textarea>
      </div>

      <div class="flex gap-2 mt-3">
        <button type="submit" class="btn btn-primary">Créer le dossier →</button>
        <a href="?action=liste" class="btn btn-secondary">Annuler</a>
      </div>
    </form>
  </div>
  <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
