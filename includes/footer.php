<?php
// ============================================================
//  includes/footer.php — Pied de page commun
// ============================================================
?>
</main><!-- /page-content -->

<footer class="page-footer">
  <span>© <?= date('Y') ?> Clinique Ishin Ashina — Système de Gestion Médicale</span>
  <span class="footer-sep">|</span>
  <span>PHP <?= PHP_MAJOR_VERSION ?>.<?= PHP_MINOR_VERSION ?> · MySQL · XML · AJAX</span>
  <?php if (is_logged_in()): ?>
  <span class="footer-sep">|</span>
  <span>Connecté en tant que <strong><?= xss($_SESSION['role']) ?></strong></span>
  <?php endif; ?>
</footer>

<script src="<?= BASE_URL ?>/assets/js/main.js"></script>
</body>
</html>
