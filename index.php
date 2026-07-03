<?php
// ============================================================
//  index.php — Page de connexion (page d'accueil)
// ============================================================

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

session_secure_start();

// Déjà connecté → dashboard
if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/modules/dashboard.php');
    exit();
}

$error   = '';
$expired = isset($_GET['expired']);

// ── Traitement du formulaire de connexion ────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($email && $password) {
        try {
            $pdo  = Database::getInstance();
            $stmt = $pdo->prepare(
                "SELECT id, nom, prenom, email, mot_de_passe, role, actif
                 FROM utilisateurs WHERE email = :email LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && $user['actif'] && password_verify($password, $user['mot_de_passe'])) {
                // Régénérer l'ID de session (anti-fixation)
                session_regenerate_id(true);

                $_SESSION['user_id']  = $user['id'];
                $_SESSION['nom']      = $user['nom'];
                $_SESSION['prenom']   = $user['prenom'];
                $_SESSION['role']     = $user['role'];
                $_SESSION['email']    = $user['email'];
                $_SESSION['last_activity'] = time();
                $_SESSION['csrf_token']    = bin2hex(random_bytes(32));

                audit_log('LOGIN', 'utilisateurs', $user['id'], 'Connexion réussie');

                header('Location: ' . BASE_URL . '/modules/dashboard.php');
                exit();
            } else {
                $error = 'Identifiants incorrects ou compte désactivé.';
                audit_log('LOGIN_FAIL', null, null, "Tentative échouée pour : $email");
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = 'Erreur système, veuillez réessayer.';
        }
    } else {
        $error = 'Veuillez renseigner tous les champs.';
    }
}

$page_title  = 'Connexion';
$bg_image    = 'bg_accueil.jpg';
$active_menu = '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Clinique Ishin Ashina — Connexion</title>
  <meta name="csrf-token" content="<?= csrf_token() ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css">
  <style>
    .page-bg-video {
      position: fixed;
      inset: 0;
      z-index: 0;
      overflow: hidden;
    }
    .page-bg-video video {
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: center;
    }
  </style>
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

<!-- ══ FOND VIDÉO ════════════════════════════════════════════
     Fichier attendu : assets/videos/bg_accueil.mp4
     Fallback automatique : assets/images/bg_accueil.jpg
     ════════════════════════════════════════════════════════ -->
<div class="page-bg-video">
  <video autoplay muted loop playsinline
         poster="<?= BASE_URL ?>/assets/images/bg_accueil.jpg">
    <source src="<?= BASE_URL ?>/assets/videos/bg_video.mp4" type="video/mp4">
  </video>
</div>
<div class="page-bg-overlay" style="background:linear-gradient(160deg,rgba(4,10,18,0.88) 0%,rgba(6,14,24,0.78) 100%)"></div>

<!-- ══ HERO TEXT ════════════════════════════════════════════ -->
<div style="position:fixed;bottom:120px;left:3rem;z-index:10;max-width:400px;">
  <p style="font-family:'Cormorant Garamond',serif;font-size:2.6rem;font-weight:700;color:#f5f0e8;line-height:1.1;letter-spacing:0.01em;">
    Soins & <span style="color:#4ecdc4;">Excellence</span><br>au service du patient.
  </p>
  <p style="font-size:0.875rem;color:#7a92a4;margin-top:0.75rem;">
    Gestion complète des dossiers médicaux, rendez-vous et consultations.
  </p>
</div>

<!-- ══ FORMULAIRE DE CONNEXION ═════════════════════════════ -->
<main style="position:relative;z-index:10;min-height:100vh;display:flex;align-items:center;justify-content:flex-end;padding:2rem 4rem 2rem 2rem;">
  <div class="login-card card animate-in" style="margin:0;">

    <div class="login-logo">
      <img src="<?= BASE_URL ?>/assets/images/logo_ishin.svg"
           alt="Logo Clinique Ishin Ashina"
           style="width:72px;height:72px;margin:0 auto 0.75rem;display:block;">
      <div class="login-brand">Ishin <strong>Ashina</strong></div>
      <div class="login-tagline">Clinique · Système de Gestion Médicale Sécurisé</div>
    </div>

    <?php if ($expired): ?>
    <div class="alert alert-warning">⏱ Session expirée. Veuillez vous reconnecter.</div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error">⚠ <?= xss($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= BASE_URL ?>/index.php" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

      <div class="form-group">
        <label class="form-label" for="email">Adresse e-mail</label>
        <input
          id="email"
          type="email"
          name="email"
          class="form-control"
          placeholder="votre@email.fr"
          value="<?= xss($_POST['email'] ?? '') ?>"
          required autofocus
        >
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Mot de passe</label>
        <input
          id="password"
          type="password"
          name="password"
          class="form-control"
          placeholder="••••••••"
          required
        >
      </div>

      <button type="submit" class="btn btn-primary w-full mt-2" style="justify-content:center;padding:.8rem;">
        Se connecter →
      </button>
    </form>

    <p class="text-center text-dim text-sm mt-3">
      Accès réservé au personnel autorisé de la clinique.<br>
      Données protégées — Conformité RGPD.
    </p>

    <!-- Comptes démo (à supprimer en production) -->
    <div style="margin-top:1.5rem;padding:1rem;background:rgba(78,205,196,0.06);border:1px dashed rgba(78,205,196,0.2);border-radius:8px;font-size:0.75rem;color:#7a92a4;">
      <strong style="color:#4ecdc4;">Comptes de démonstration</strong><br>
      Exécutez d'abord <code>init_demo.php</code> pour créer les données.<br>
      Admin : <code>admin@clinique.fr</code> / <code>Admin2026!</code><br>
      Médecin : <code>p.martin@clinique.fr</code> / <code>Admin2026!</code><br>
      Secrétaire : <code>s.bernard@clinique.fr</code> / <code>Admin2026!</code>
    </div>
  </div>
</main>

<footer class="page-footer">
  <span>© <?= date('Y') ?> Clinique Ishin Ashina</span>
  <span class="footer-sep">|</span>
  <span>PHP <?= PHP_MAJOR_VERSION ?>.<?= PHP_MINOR_VERSION ?> · MySQL · XML · AJAX</span>
</footer>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
<script>
// Fallback : si la vidéo ne charge pas → affiche l'image
(function () {
  var v = document.querySelector('.page-bg-video video');
  if (!v) return;
  v.addEventListener('error', function () {
    var wrap = document.querySelector('.page-bg-video');
    v.style.display = 'none';
    wrap.style.backgroundImage = "url('<?= BASE_URL ?>/assets/images/bg_accueil.jpg')";
    wrap.style.backgroundSize = 'cover';
    wrap.style.backgroundPosition = 'center';
  });
})();
</script>
</body>
</html>
