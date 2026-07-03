<?php
// ============================================================
//  modules/dashboard.php — Tableau de bord
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_login();

$pdo = Database::getInstance();

// ── Statistiques ─────────────────────────────────────────
$nb_patients    = $pdo->query("SELECT COUNT(*) FROM patients")->fetchColumn();
$nb_rdv_today   = $pdo->query("SELECT COUNT(*) FROM rendez_vous WHERE DATE(date_heure) = CURDATE() AND statut='attente'")->fetchColumn();
$nb_rdv_mois    = $pdo->query("SELECT COUNT(*) FROM rendez_vous WHERE MONTH(date_heure)=MONTH(CURDATE()) AND YEAR(date_heure)=YEAR(CURDATE())")->fetchColumn();
$nb_consult     = $pdo->query("SELECT COUNT(*) FROM consultations")->fetchColumn();

// ── Prochains RDV (5) ────────────────────────────────────
$rdvs = $pdo->query(
    "SELECT r.id, r.date_heure, r.statut, r.duree_min,
            p.nom AS p_nom, p.prenom AS p_prenom,
            u.nom AS m_nom, u.prenom AS m_prenom
     FROM rendez_vous r
     JOIN patients p     ON p.id = r.patient_id
     JOIN utilisateurs u ON u.id = r.medecin_id
     WHERE r.date_heure >= NOW()
     ORDER BY r.date_heure ASC
     LIMIT 8"
)->fetchAll();

// ── Dernières activités (logs) ────────────────────────────
$logs = $pdo->query(
    "SELECT a.action, a.table_cible, a.cree_le, a.ip,
            u.nom, u.prenom
     FROM audit_logs a
     LEFT JOIN utilisateurs u ON u.id = a.user_id
     ORDER BY a.cree_le DESC LIMIT 6"
)->fetchAll();

$page_title  = 'Tableau de bord';
$bg_image    = 'bg_dashboard.jpg';
$active_menu = 'dashboard';

require_once __DIR__ . '/../includes/header.php';
?>

<meta name="csrf-token" content="<?= csrf_token() ?>">

<div class="container">

  <!-- Hero -->
  <div class="page-hero">
    <h1 class="page-hero-title">
      Bonjour, <span><?= xss($_SESSION['prenom']) ?></span> 👋
    </h1>
    <p class="page-hero-sub">
      <?= date('l d F Y') ?> — Tableau de bord clinique
    </p>
  </div>

  <!-- Stats -->
  <div class="stats-grid mb-4">
    <div class="stat-card teal">
      <div class="stat-label">Patients enregistrés</div>
      <div class="stat-value"><?= number_format($nb_patients) ?></div>
      <div class="stat-sub">Dossiers actifs</div>
    </div>
    <div class="stat-card amber">
      <div class="stat-label">RDV aujourd'hui</div>
      <div class="stat-value"><?= $nb_rdv_today ?></div>
      <div class="stat-sub">En attente</div>
    </div>
    <div class="stat-card green">
      <div class="stat-label">RDV ce mois</div>
      <div class="stat-value"><?= $nb_rdv_mois ?></div>
      <div class="stat-sub"><?= date('F Y') ?></div>
    </div>
    <div class="stat-card red">
      <div class="stat-label">Consultations</div>
      <div class="stat-value"><?= $nb_consult ?></div>
      <div class="stat-sub">Total enregistrées</div>
    </div>
  </div>

  <!-- Contenu en 2 colonnes -->
  <div class="grid-2">

    <!-- Prochains rendez-vous -->
    <div class="card animate-in">
      <div class="card-header">
        <div>
          <div class="card-title">Prochains rendez-vous</div>
          <div class="card-subtitle">8 prochaines consultations</div>
        </div>
        <a href="<?= BASE_URL ?>/modules/agenda.php" class="btn btn-secondary btn-sm">Agenda →</a>
      </div>

      <?php if (empty($rdvs)): ?>
        <p class="text-dim text-sm">Aucun rendez-vous à venir.</p>
      <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date / Heure</th>
              <th>Patient</th>
              <th>Médecin</th>
              <th>Statut</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rdvs as $r): ?>
            <tr onclick="window.location='<?= BASE_URL ?>/modules/agenda.php?rdv=<?= $r['id'] ?>'">
              <td>
                <strong><?= date('d/m', strtotime($r['date_heure'])) ?></strong>
                <span class="text-teal"> <?= date('H:i', strtotime($r['date_heure'])) ?></span>
                <div class="text-dim text-sm"><?= $r['duree_min'] ?> min</div>
              </td>
              <td><?= xss($r['p_nom'] . ' ' . $r['p_prenom']) ?></td>
              <td class="text-dim">Dr <?= xss($r['m_nom']) ?></td>
              <td>
                <?php
                  $badges = ['attente'=>'warning','honore'=>'success','annule'=>'danger'];
                  $labels = ['attente'=>'En attente','honore'=>'Honoré','annule'=>'Annulé'];
                ?>
                <span class="badge badge-<?= $badges[$r['statut']] ?>">
                  <?= $labels[$r['statut']] ?>
                </span>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Activité récente -->
    <div class="card animate-in">
      <div class="card-header">
        <div>
          <div class="card-title">Journal d'activité</div>
          <div class="card-subtitle">Dernières opérations enregistrées</div>
        </div>
        <?php if (has_role(['admin'])): ?>
        <a href="<?= BASE_URL ?>/modules/admin.php#logs" class="btn btn-secondary btn-sm">Tout voir</a>
        <?php endif; ?>
      </div>

      <?php if (empty($logs)): ?>
        <p class="text-dim text-sm">Aucune activité enregistrée.</p>
      <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:0.6rem;">
        <?php foreach ($logs as $log): ?>
        <div style="display:flex;align-items:center;gap:0.75rem;padding:0.6rem;background:rgba(255,255,255,0.03);border-radius:8px;border:1px solid rgba(100,180,180,0.07);">
          <div style="width:36px;height:36px;border-radius:50%;background:rgba(78,205,196,0.1);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--c-teal);font-size:0.9rem;">
            <?php
              $icons = ['LOGIN'=>'🔑','LOGOUT'=>'⏻','CREATE'=>'✚','UPDATE'=>'✎','DELETE'=>'✕','LOGIN_FAIL'=>'⚠'];
              $action_key = strtok($log['action'], '_');
              echo $icons[$log['action']] ?? $icons[$action_key] ?? '📋';
            ?>
          </div>
          <div style="flex:1;min-width:0;">
            <div style="font-size:0.8rem;color:var(--c-ivory);">
              <strong><?= xss($log['prenom'] ?? '?') ?> <?= xss($log['nom'] ?? '') ?></strong>
              — <span class="text-dim"><?= xss($log['action']) ?></span>
            </div>
            <div style="font-size:0.72rem;color:var(--c-text-dim);">
              <?= date('d/m H:i', strtotime($log['cree_le'])) ?>
              · IP <?= xss($log['ip']) ?>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <!-- Raccourcis -->
      <div style="display:flex;gap:0.75rem;margin-top:1.5rem;flex-wrap:wrap;">
        <?php if (has_role(['admin','medecin','secretaire'])): ?>
        <a href="<?= BASE_URL ?>/modules/patients.php?action=nouveau" class="btn btn-secondary btn-sm">+ Nouveau patient</a>
        <a href="<?= BASE_URL ?>/modules/agenda.php?action=nouveau" class="btn btn-secondary btn-sm">+ RDV</a>
        <?php endif; ?>
        <?php if (has_role(['medecin'])): ?>
        <a href="<?= BASE_URL ?>/modules/consultations.php" class="btn btn-secondary btn-sm">Consultations</a>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /grid-2 -->
</div><!-- /container -->

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
