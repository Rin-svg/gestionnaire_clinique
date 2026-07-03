<?php
// ============================================================
//  modules/403.php — Accès refusé
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

$page_title  = 'Accès refusé';
$bg_image    = 'bg_accueil.jpg';
$active_menu = '';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container" style="display:flex;align-items:center;justify-content:center;min-height:60vh;">
  <div class="card text-center animate-in" style="max-width:480px;padding:3rem;">
    <img src="<?= BASE_URL ?>/assets/images/logo_ishin.svg"
         style="width:64px;height:64px;margin:0 auto 1rem;display:block;opacity:.6;">
    <h1 style="font-family:'Cormorant Garamond',serif;font-size:2rem;color:var(--c-ivory);margin-bottom:0.75rem;">
      Accès refusé
    </h1>
    <p class="text-dim" style="margin-bottom:1.5rem;">
      Vous ne disposez pas des permissions nécessaires pour accéder à cette section.<br>
      Contactez l'administrateur système si vous pensez qu'il s'agit d'une erreur.
    </p>
    <div style="display:flex;gap:0.75rem;justify-content:center;">
      <a href="<?= BASE_URL ?>/modules/dashboard.php" class="btn btn-primary">← Tableau de bord</a>
      <a href="<?= BASE_URL ?>/modules/logout.php" class="btn btn-secondary">Déconnexion</a>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
