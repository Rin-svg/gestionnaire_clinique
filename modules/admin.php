<?php
// ============================================================
//  modules/admin.php — Administration (admin uniquement)
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['admin']);

$pdo = Database::getInstance();
$msg = ''; $err = '';

// ── CREATE utilisateur ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action_form'] ?? '') === 'create_user') {
    csrf_verify();
    $nom      = trim($_POST['nom']      ?? '');
    $prenom   = trim($_POST['prenom']   ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $role     = $_POST['role'] ?? 'secretaire';

    if (!$nom || !$prenom || !$email || !$password) {
        $err = 'Tous les champs sont obligatoires.';
    } elseif (!in_array($role, ['admin','medecin','secretaire'])) {
        $err = 'Rôle invalide.';
    } else {
        $hash = password_hash($password, PASSWORD_ARGON2ID);
        try {
            $pdo->prepare(
                "INSERT INTO utilisateurs (nom,prenom,email,mot_de_passe,role)
                 VALUES (:nom,:prenom,:email,:pwd,:role)"
            )->execute([
                ':nom'    => strtoupper($nom),
                ':prenom' => ucfirst(strtolower($prenom)),
                ':email'  => $email,
                ':pwd'    => $hash,
                ':role'   => $role,
            ]);
            audit_log('CREATE', 'utilisateurs', (int)$pdo->lastInsertId(), "Création compte : $email");
            $msg = 'Compte créé avec succès.';
        } catch (PDOException $e) {
            $err = ($e->getCode() == 23000) ? 'Cet e-mail est déjà utilisé.' : 'Erreur lors de la création.';
        }
    }
}

// ── TOGGLE actif/inactif ──────────────────────────────────
if (isset($_GET['toggle']) && (int)$_GET['toggle'] !== $_SESSION['user_id']) {
    $tid  = (int)$_GET['toggle'];
    $pdo->prepare("UPDATE utilisateurs SET actif = NOT actif WHERE id=:id")->execute([':id'=>$tid]);
    audit_log('UPDATE', 'utilisateurs', $tid, 'Bascule statut actif');
    $msg = 'Statut du compte modifié.';
}

// ── DELETE ────────────────────────────────────────────────
if (isset($_GET['delete']) && (int)$_GET['delete'] !== $_SESSION['user_id']) {
    $did = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM utilisateurs WHERE id=:id")->execute([':id'=>$did]);
    audit_log('DELETE', 'utilisateurs', $did);
    $msg = 'Compte supprimé.';
}

// ── Listes ────────────────────────────────────────────────
$users = $pdo->query(
    "SELECT id, nom, prenom, email, role, actif, cree_le FROM utilisateurs ORDER BY role, nom"
)->fetchAll();

$logs = $pdo->query(
    "SELECT a.*, u.nom, u.prenom FROM audit_logs a
     LEFT JOIN utilisateurs u ON u.id = a.user_id
     ORDER BY a.cree_le DESC LIMIT 80"
)->fetchAll();

// Stats
$nb_admins = count(array_filter($users, fn($u) => $u['role']==='admin'));
$nb_medecins = count(array_filter($users, fn($u) => $u['role']==='medecin'));
$nb_secr = count(array_filter($users, fn($u) => $u['role']==='secretaire'));

$page_title  = 'Administration';
$bg_image    = 'bg_admin.jpg';
$active_menu = 'admin';
require_once __DIR__ . '/../includes/header.php';
?>
<meta name="csrf-token" content="<?= csrf_token() ?>">

<div class="container">
  <div class="page-hero">
    <h1 class="page-hero-title">Administration <span>Système</span></h1>
    <p class="page-hero-sub">Gestion du personnel, des accès et journal d'audit complet.</p>
  </div>

  <?php if ($msg): ?><div class="alert alert-success">✔ <?= xss($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert-error">⚠ <?= xss($err) ?></div><?php endif; ?>

  <!-- Stats utilisateurs -->
  <div class="stats-grid mb-4" style="grid-template-columns:repeat(3,1fr);">
    <div class="stat-card red">
      <div class="stat-label">Administrateurs</div>
      <div class="stat-value"><?= $nb_admins ?></div>
    </div>
    <div class="stat-card teal">
      <div class="stat-label">Médecins</div>
      <div class="stat-value"><?= $nb_medecins ?></div>
    </div>
    <div class="stat-card amber">
      <div class="stat-label">Secrétaires</div>
      <div class="stat-value"><?= $nb_secr ?></div>
    </div>
  </div>

  <div class="grid-2">

    <!-- ── Comptes utilisateurs ── -->
    <div>
      <div class="card animate-in">
        <div class="card-header">
          <div>
            <div class="card-title">Comptes du personnel</div>
            <div class="card-subtitle">Gestion des accès RBAC</div>
          </div>
          <button class="btn btn-primary btn-sm" onclick="openModal('modal-new-user')">+ Nouveau</button>
        </div>

        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Nom</th><th>Rôle</th><th>Statut</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
              <tr>
                <td>
                  <strong><?= xss($u['nom'] . ' ' . $u['prenom']) ?></strong>
                  <div class="text-dim text-sm"><?= xss($u['email']) ?></div>
                </td>
                <td>
                  <span class="badge badge-<?= $u['role']==='admin'?'danger':($u['role']==='medecin'?'info':'warning') ?>">
                    <?= ucfirst($u['role']) ?>
                  </span>
                </td>
                <td>
                  <span class="badge <?= $u['actif'] ? 'badge-success' : 'badge-danger' ?>">
                    <?= $u['actif'] ? 'Actif' : 'Inactif' ?>
                  </span>
                </td>
                <td>
                  <div style="display:flex;gap:0.3rem;">
                    <?php if ($u['id'] != $_SESSION['user_id']): ?>
                    <a href="?toggle=<?= $u['id'] ?>"
                       class="btn btn-secondary btn-sm btn-icon"
                       title="<?= $u['actif'] ? 'Désactiver' : 'Activer' ?>"
                       onclick="return confirm('Modifier le statut de ce compte ?')">
                      <?= $u['actif'] ? '⏸' : '▶' ?>
                    </a>
                    <button class="btn btn-danger btn-sm btn-icon" title="Supprimer"
                      onclick="confirmDelete('Supprimer définitivement ce compte ?','<?= BASE_URL ?>/modules/admin.php?delete=<?= $u['id'] ?>')">✕</button>
                    <?php else: ?>
                    <span class="text-dim text-sm" title="Vous ne pouvez pas modifier votre propre compte">Votre compte</span>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ── Logs d'audit ── -->
    <div>
      <div class="card animate-in" id="logs">
        <div class="card-header">
          <div>
            <div class="card-title">Journal d'audit</div>
            <div class="card-subtitle">80 dernières opérations</div>
          </div>
          <span class="badge badge-info"><?= count($logs) ?> entrées</span>
        </div>

        <div style="max-height:520px;overflow-y:auto;display:flex;flex-direction:column;gap:0.4rem;">
          <?php foreach ($logs as $log): ?>
          <?php
            $action_color = match(true) {
              str_contains($log['action'],'DELETE') => 'var(--c-red)',
              str_contains($log['action'],'CREATE') => 'var(--c-green)',
              str_contains($log['action'],'UPDATE') => 'var(--c-amber)',
              str_contains($log['action'],'LOGIN')  => 'var(--c-teal)',
              default => 'var(--c-text-dim)',
            };
          ?>
          <div style="display:flex;align-items:flex-start;gap:0.6rem;padding:0.55rem 0.75rem;background:rgba(255,255,255,0.025);border-radius:6px;border:1px solid rgba(100,180,180,0.06);font-size:0.78rem;">
            <span style="color:<?= $action_color ?>;font-weight:700;flex-shrink:0;min-width:80px;"><?= xss($log['action']) ?></span>
            <div style="flex:1;min-width:0;">
              <span style="color:var(--c-ivory)">
                <?= xss(($log['prenom'] ?? '?') . ' ' . ($log['nom'] ?? '')) ?>
              </span>
              <?php if ($log['table_cible']): ?>
              <span class="text-dim"> › <?= xss($log['table_cible']) ?><?= $log['enreg_id'] ? ' #'.$log['enreg_id'] : '' ?></span>
              <?php endif; ?>
              <div class="text-dim" style="font-size:0.7rem;margin-top:0.1rem;">
                <?= date('d/m/Y H:i:s', strtotime($log['cree_le'])) ?>
                · IP <?= xss($log['ip'] ?? '—') ?>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

  </div><!-- /grid-2 -->
</div>

<!-- ── Modal : Créer utilisateur ── -->
<div class="modal-backdrop" id="modal-new-user">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Nouveau compte personnel</div>
      <button class="modal-close" onclick="closeModal('modal-new-user')">✕</button>
    </div>
    <form method="POST">
      <input type="hidden" name="csrf_token"  value="<?= csrf_token() ?>">
      <input type="hidden" name="action_form" value="create_user">

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Nom *</label>
          <input type="text" name="nom" class="form-control" required placeholder="MARTIN">
        </div>
        <div class="form-group">
          <label class="form-label">Prénom *</label>
          <input type="text" name="prenom" class="form-control" required placeholder="Pierre">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Adresse e-mail *</label>
        <input type="email" name="email" class="form-control" required placeholder="p.martin@clinique.fr">
      </div>

      <div class="form-group">
        <label class="form-label">Mot de passe * (min. 8 caractères)</label>
        <input type="password" name="password" class="form-control" required minlength="8">
      </div>

      <div class="form-group">
        <label class="form-label">Rôle *</label>
        <select name="role" class="form-control">
          <option value="secretaire">Secrétaire</option>
          <option value="medecin">Médecin</option>
          <option value="admin">Administrateur</option>
        </select>
      </div>

      <div style="display:flex;gap:0.75rem;margin-top:1rem;">
        <button type="submit" class="btn btn-primary">Créer le compte</button>
        <button type="button" class="btn btn-secondary" onclick="closeModal('modal-new-user')">Annuler</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
