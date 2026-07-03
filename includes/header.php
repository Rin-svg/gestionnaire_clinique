<?php
// ============================================================
//  includes/header.php — En-tête commun à toutes les pages
//  Variables attendues du fichier appelant :
//    $page_title   (string) — titre de l'onglet
//    $bg_image     (string) — chemin relatif de l'image de fond (depuis assets/images/)
//    $active_menu  (string) — identifiant du menu actif
// ============================================================
if (!isset($page_title))  $page_title  = 'Clinique Ishin Ashina';
if (!isset($bg_image))    $bg_image    = 'bg_accueil.jpg';
if (!isset($active_menu)) $active_menu = '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= xss($page_title) ?> — Clinique Ishin Ashina</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
</head>
<body>

<!-- ══ LOADER ══════════════════════════════════════════════ -->
<div id="page-loader">
  <div class="loader-inner">
    <div class="loader-logo-wrap">
      <img src="<?= BASE_URL ?>/assets/images/logo_ishin.svg"
           alt="Logo" class="loader-logo-img">
    </div>
    <p class="loader-text">Clinique <strong>Ishin Ashina</strong></p>
    <div class="loader-bar"><div class="loader-fill"></div></div>
  </div>
</div>

<!-- ══ FOND ASSOMBRI ════════════════════════════════════════ -->
<div class="page-bg" style="background-image:url('<?= BASE_URL ?>/assets/images/<?= xss($bg_image) ?>')"></div>
<div class="page-bg-overlay"></div>

<!-- ══ NAVBAR ═══════════════════════════════════════════════ -->
<?php if (is_logged_in()): ?>
<nav class="navbar">
  <a href="<?= BASE_URL ?>/modules/dashboard.php" class="navbar-brand">
    <img src="<?= BASE_URL ?>/assets/images/logo_ishin.svg"
         alt="Logo Clinique Ishin Ashina"
         style="width:36px;height:36px;flex-shrink:0;">
    <span class="brand-name" style="font-size:1.1rem;">Ishin <strong>Ashina</strong></span>
  </a>

  <ul class="navbar-links">
    <?php if (has_role(['admin','medecin','secretaire'])): ?>
    <li>
      <a href="<?= BASE_URL ?>/modules/dashboard.php"
         class="<?= $active_menu === 'dashboard' ? 'active' : '' ?>">
        Tableau de bord
      </a>
    </li>
    <?php endif; ?>

    <?php if (has_role(['admin','medecin','secretaire'])): ?>
    <li>
      <a href="<?= BASE_URL ?>/modules/patients.php"
         class="<?= $active_menu === 'patients' ? 'active' : '' ?>">
        Patients
      </a>
    </li>
    <?php endif; ?>

    <?php if (has_role(['admin','medecin','secretaire'])): ?>
    <li>
      <a href="<?= BASE_URL ?>/modules/agenda.php"
         class="<?= $active_menu === 'agenda' ? 'active' : '' ?>">
        Agenda
      </a>
    </li>
    <?php endif; ?>

    <?php if (has_role(['medecin'])): ?>
    <li>
      <a href="<?= BASE_URL ?>/modules/consultations.php"
         class="<?= $active_menu === 'consultations' ? 'active' : '' ?>">
        Consultations
      </a>
    </li>
    <?php endif; ?>

    <?php if (has_role(['admin'])): ?>
    <li>
      <a href="<?= BASE_URL ?>/modules/admin.php"
         class="<?= $active_menu === 'admin' ? 'active' : '' ?>">
        Administration
      </a>
    </li>
    <?php endif; ?>
  </ul>

  <div class="navbar-user">
    <span class="user-badge <?= xss($_SESSION['role']) ?>">
      <?= xss(strtoupper($_SESSION['role'])) ?>
    </span>
    <span class="user-name"><?= xss($_SESSION['prenom'] . ' ' . $_SESSION['nom']) ?></span>
    <a href="<?= BASE_URL ?>/modules/logout.php" class="btn-logout" title="Déconnexion">⏻</a>
  </div>
</nav>
<?php endif; ?>

<!-- ══ CONTENU PRINCIPAL ════════════════════════════════════ -->
<main class="page-content">
