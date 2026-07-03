<?php
// ============================================================
//  modules/ordonnance_print.php — Ordonnance imprimable
//  Rendu fidèle au modèle : logo clinique, Rx, signature SVG
// ============================================================

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role(['medecin', 'admin', 'secretaire']);

$pdo = Database::getInstance();
$cid = (int)($_GET['consultation_id'] ?? 0);

if (!$cid) {
    header('Location: ' . BASE_URL . '/modules/consultations.php');
    exit();
}

// ── Charger toutes les données ─────────────────────────────
$stmt = $pdo->prepare(
    "SELECT c.*,
            r.date_heure, r.patient_id,
            p.nom           AS p_nom,
            p.prenom        AS p_prenom,
            p.date_naissance,
            p.num_secu,
            p.adresse_postale,
            p.telephone,
            u.nom           AS m_nom,
            u.prenom        AS m_prenom,
            u.specialite,
            u.signature_svg,
            u.num_ordre
     FROM consultations c
     JOIN rendez_vous   r ON r.id = c.rendez_vous_id
     JOIN patients      p ON p.id = r.patient_id
     JOIN utilisateurs  u ON u.id = r.medecin_id
     WHERE c.id = :id"
);
$stmt->execute([':id' => $cid]);
$data = $stmt->fetch();

if (!$data) {
    header('Location: ' . BASE_URL . '/modules/consultations.php');
    exit();
}

// ── Ordonnance XML ─────────────────────────────────────────
$ordo_stmt = $pdo->prepare("SELECT * FROM ordonnances WHERE consultation_id = :id");
$ordo_stmt->execute([':id' => $cid]);
$ordo = $ordo_stmt->fetch();

$medicaments = [];
if ($ordo && !empty($ordo['contenu_xml'])) {
    try {
        $xmlDoc = new DOMDocument();
        $xmlDoc->loadXML($ordo['contenu_xml']);
        // Diagnostic détaillé (XML v2)
        $diag_nodes = $xmlDoc->getElementsByTagName('diagnostic_complet');
        if ($diag_nodes->length > 0) {
            $dn = $diag_nodes->item(0);
            $data['motif_consultation'] = $dn->getElementsByTagName('motif')[0]->textContent        ?? $data['motif_consultation'] ?? '';
            $data['examen_clinique']    = $dn->getElementsByTagName('examen_clinique')[0]->textContent ?? $data['examen_clinique'] ?? '';
            $data['conclusion']         = $dn->getElementsByTagName('conclusion')[0]->textContent   ?? $data['conclusion'] ?? '';
            $data['examens_demandes']   = $dn->getElementsByTagName('examens_demandes')[0]->textContent ?? $data['examens_demandes'] ?? '';
            // diagnostic principal = surcharge si présent dans XML
            $diag_xml = $dn->getElementsByTagName('diagnostic')[0]->textContent ?? '';
            if ($diag_xml) $data['diagnostic'] = $diag_xml;
        }
        $prochain_rdv_xml = $xmlDoc->getElementsByTagName('prochain_rdv')[0]->textContent ?? '';
        if ($prochain_rdv_xml) $data['prochain_rdv'] = $prochain_rdv_xml;

        foreach ($xmlDoc->getElementsByTagName('medicament') as $m) {
            $medicaments[] = [
                'nom'      => $m->getElementsByTagName('denomination')[0]->textContent ?? '',
                'dosage'   => $m->getElementsByTagName('dosage')[0]->textContent       ?? '',
                'posologie'=> $m->getElementsByTagName('posologie')[0]->textContent    ?? '',
                'voie'     => $m->getElementsByTagName('voie')[0]->textContent         ?? 'Orale',
                'duree'    => $m->getElementsByTagName('duree_jours')[0]->textContent  ?? '',
                'note'     => $m->getElementsByTagName('note_medecin')[0]->textContent ?? '',
            ];
        }
    } catch (Exception $e) { /* silencieux */ }
}

// ── Calcul âge patient ─────────────────────────────────────
$age = (int)date_diff(new DateTime($data['date_naissance']), new DateTime())->y;

// ── Genre (heuristique simple sur le prénom) ───────────────
$prenoms_f = ['marie','sophie','isabelle','emma','camille','julie','anne','claire','laura','sarah'];
$genre = in_array(strtolower($data['p_prenom']), $prenoms_f) ? 'F' : 'M';

audit_log('READ', 'ordonnances', (int)($ordo['id'] ?? 0), 'Impression ordonnance');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ordonnance — <?= xss($data['p_nom'] . ' ' . $data['p_prenom']) ?></title>
  <style>
    /* ── Reset & base ── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Segoe UI', Arial, sans-serif;
      background: #e8edf2;
      display: flex;
      flex-direction: column;
      align-items: center;
      min-height: 100vh;
      padding: 2rem 1rem 4rem;
    }

    /* ── Barre d'action (masquée à l'impression) ── */
    .action-bar {
      display: flex;
      gap: 0.75rem;
      margin-bottom: 1.5rem;
      align-items: center;
    }
    .btn-print {
      background: #1a3a6b;
      color: white;
      border: none;
      padding: 0.65rem 1.6rem;
      border-radius: 6px;
      font-size: 0.95rem;
      font-weight: 600;
      cursor: pointer;
      display: flex; align-items: center; gap: 0.5rem;
      transition: background 0.2s;
    }
    .btn-print:hover { background: #122a55; }
    .btn-back {
      background: white;
      color: #1a3a6b;
      border: 1px solid #1a3a6b;
      padding: 0.65rem 1.4rem;
      border-radius: 6px;
      font-size: 0.9rem;
      cursor: pointer;
      text-decoration: none;
      font-weight: 500;
    }

    /* ── Feuille A6 ── */
    .sheet {
      background: white;
      width: 105mm;
      min-height: 148mm;
      padding: 8mm 9mm 10mm;
      box-shadow: 0 4px 30px rgba(0,0,0,0.18);
      position: relative;
      overflow: hidden;
    }

    /* ── Filigrane croix ── */
    .watermark {
      position: absolute;
      top: 50%; left: 50%;
      transform: translate(-50%, -50%);
      width: 65mm;
      height: 65mm;
      opacity: 0.055;
      pointer-events: none;
      z-index: 0;
    }

    /* Tout le contenu au-dessus du filigrane */
    .sheet > *:not(.watermark) { position: relative; z-index: 1; }

    /* ── En-tête ── */
    .header {
      display: flex;
      align-items: center;
      gap: 4mm;
      padding-bottom: 4mm;
      border-bottom: 2px solid #1a3a6b;
      margin-bottom: 4mm;
    }

    .logo-circle {
      width: 18mm; height: 18mm;
      flex-shrink: 0;
    }

    .clinic-info { flex: 1; }
    .clinic-name {
      font-size: 13pt;
      font-weight: 700;
      color: #1a3a6b;
      letter-spacing: 0.02em;
      line-height: 1.1;
    }
    .doctor-name {
      font-size: 10pt;
      font-style: italic;
      color: #1a3a6b;
      margin-top: 1mm;
      font-weight: 400;
    }
    .doctor-specialite {
      font-size: 7.5pt;
      color: #4a6090;
      margin-top: 0.5mm;
    }

    /* ── Infos patient ── */
    .patient-section {
      margin-bottom: 3mm;
    }
    .field-row {
      display: flex;
      align-items: baseline;
      gap: 3mm;
      margin-bottom: 1.8mm;
      font-size: 7.5pt;
      color: #1a3a6b;
      font-weight: 600;
    }
    .field-row .field-line {
      flex: 1;
      border-bottom: 1px solid #aab8d0;
      min-width: 0;
      padding-bottom: 0.5mm;
      font-weight: 400;
      color: #222;
      font-size: 7.5pt;
    }
    .field-row .field-label {
      white-space: nowrap;
      flex-shrink: 0;
    }

    /* ── Rx + prescriptions ── */
    .rx-section {
      margin-top: 3mm;
    }
    .rx-logo {
      font-family: 'Times New Roman', Times, serif;
      font-size: 22pt;
      font-style: italic;
      color: #1a3a6b;
      font-weight: 700;
      margin-bottom: 2mm;
      line-height: 1;
    }

    .med-list {
      list-style: none;
      margin: 0;
      padding: 0;
    }
    .med-item {
      padding: 2mm 0 2mm 3mm;
      border-left: 2px solid #1a3a6b;
      margin-bottom: 2.5mm;
    }
    .med-name {
      font-size: 8.5pt;
      font-weight: 700;
      color: #1a3a6b;
    }
    .med-dosage {
      font-size: 7.5pt;
      color: #1a3a6b;
      font-weight: 600;
    }
    .med-posologie {
      font-size: 7.5pt;
      color: #444;
      margin-top: 0.5mm;
    }
    .med-duree {
      font-size: 7pt;
      color: #666;
      font-style: italic;
    }

    .no-med {
      font-size: 8pt;
      color: #888;
      font-style: italic;
      padding: 3mm 0;
    }

    /* ── Pied (date + signature) ── */
    .footer-section {
      margin-top: auto;
      padding-top: 5mm;
      display: flex;
      justify-content: space-between;
      align-items: flex-end;
    }

    .date-bloc {
      font-size: 7pt;
      color: #444;
    }
    .date-bloc strong {
      display: block;
      font-size: 7.5pt;
      color: #1a3a6b;
      margin-bottom: 1mm;
    }

    .signature-bloc {
      text-align: center;
      min-width: 48mm;
    }
    .signature-wrap {
      width: 48mm;
      height: 18mm;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: visible;
    }
    .signature-wrap svg {
      max-width: 100%;
      max-height: 18mm;
      height: auto;
      filter: drop-shadow(0 1px 2px rgba(26,58,107,0.15));
    }
    .signature-line {
      width: 48mm;
      border-top: 1.5px solid #1a3a6b;
      margin-top: 2mm;
      padding-top: 1.5mm;
      font-size: 6.5pt;
      color: #1a3a6b;
      font-weight: 600;
      text-align: center;
      letter-spacing: 0.04em;
      text-transform: uppercase;
    }
    .signature-name {
      font-size: 6pt;
      color: #4a6090;
      margin-top: 0.5mm;
      font-style: italic;
    }

    /* ── Numéro RPPS ── */
    .rpps {
      font-size: 6pt;
      color: #888;
      text-align: center;
      margin-top: 2mm;
      border-top: 1px dashed #ccc;
      padding-top: 1.5mm;
    }

    /* ── IMPRESSION ── */
    @media print {
      body {
        background: white;
        padding: 0;
        margin: 0;
      }
      .action-bar { display: none !important; }
      .sheet {
        box-shadow: none;
        margin: 0;
        padding: 8mm 9mm 10mm;
        width: 105mm;
        min-height: 148mm;
        page-break-after: avoid;
      }
      @page {
        size: A6 portrait;
        margin: 0;
      }
    }
  </style>
</head>
<body>

<!-- ── Barre actions ── -->
<div class="action-bar">
  <button class="btn-print" onclick="window.print()">🖨 Imprimer / Enregistrer PDF</button>
  <a class="btn-back" href="<?= BASE_URL ?>/modules/consultations.php?id=<?= $cid ?>">← Retour consultation</a>
</div>

<!-- ── Feuille ordonnance A6 ── -->
<div class="sheet">

  <!-- Filigrane croix médicale -->
  <svg class="watermark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">
    <circle cx="50" cy="50" r="48" stroke="#1a3a6b" stroke-width="3" fill="none"/>
    <rect x="38" y="15" width="24" height="70" rx="5" fill="#1a3a6b"/>
    <rect x="15" y="38" width="70" height="24" rx="5" fill="#1a3a6b"/>
    <!-- Main stylisée sous la croix -->
    <path d="M25,72 Q50,85 75,72" stroke="#1a3a6b" stroke-width="3" fill="none" stroke-linecap="round"/>
  </svg>

  <!-- ── EN-TÊTE ── -->
  <div class="header">
    <!-- Logo cercle + croix -->
    <svg class="logo-circle" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">
      <circle cx="50" cy="50" r="47" stroke="#1a3a6b" stroke-width="4" fill="white"/>
      <circle cx="50" cy="50" r="40" stroke="#1a3a6b" stroke-width="1.5" fill="none"/>
      <rect x="40" y="18" width="20" height="50" rx="4" fill="#1a3a6b"/>
      <rect x="18" y="40" width="50" height="20" rx="4" fill="#1a3a6b"/>
      <!-- Vague/main stylisée -->
      <path d="M22,74 Q35,85 50,80 Q65,85 78,74" stroke="#1a3a6b" stroke-width="3.5" fill="none" stroke-linecap="round"/>
    </svg>

    <div class="clinic-info">
      <div class="clinic-name">Clinique Ishin Ashina</div>
      <div class="doctor-name">
        Dr <?= xss($data['m_prenom'] . ' ' . $data['m_nom']) ?>
      </div>
      <div class="doctor-specialite">
        <?= xss($data['specialite'] ?? 'Médecin Généraliste') ?>
      </div>
    </div>
  </div>

  <!-- ── INFOS PATIENT ── -->
  <div class="patient-section">
    <div class="field-row">
      <span class="field-label">Patient :</span>
      <span class="field-line"><?= xss($data['p_nom'] . ' ' . $data['p_prenom']) ?></span>
      <span class="field-label">Date :</span>
      <span class="field-line"><?= date('d/m/Y', strtotime($data['date_heure'])) ?></span>
    </div>
    <div class="field-row">
      <span class="field-label">Âge :</span>
      <span class="field-line" style="max-width:11mm"><?= $age ?> ans</span>
      <span class="field-label">Genre :</span>
      <span class="field-line" style="max-width:7mm"><?= $genre ?></span>
      <span class="field-label">Poids :</span>
      <span class="field-line" style="max-width:14mm"><?= xss($data['poids'] ?? '—') ?> kg</span>
      <span class="field-label">Taille :</span>
      <span class="field-line" style="max-width:14mm"><?= xss($data['taille'] ?? '—') ?> cm</span>
    </div>
    <?php if (!empty($data['motif_consultation'])): ?>
    <div class="field-row">
      <span class="field-label">Motif :</span>
      <span class="field-line"><?= xss($data['motif_consultation']) ?></span>
    </div>
    <?php endif; ?>
    <div class="field-row">
      <span class="field-label">Diagnostic :</span>
      <span class="field-line" style="font-weight:600;color:#1a3a6b;"><?= xss(mb_substr($data['diagnostic'] ?? '', 0, 90)) ?><?= mb_strlen($data['diagnostic'] ?? '') > 90 ? '…' : '' ?></span>
    </div>
    <?php
      // Constantes supplémentaires si présentes
      $extras = [];
      if (!empty($data['tension']))           $extras[] = 'TA : ' . $data['tension'];
      if (!empty($data['temperature']))       $extras[] = 'T° : ' . $data['temperature'] . '°C';
      if (!empty($data['frequence_cardiaque'])) $extras[] = 'FC : ' . $data['frequence_cardiaque'] . ' bpm';
      if (!empty($data['saturation_o2']))     $extras[] = 'SpO₂ : ' . $data['saturation_o2'] . '%';
      if (!empty($data['glycemie']))          $extras[] = 'Gly : ' . $data['glycemie'] . ' g/L';
    ?>
    <?php if (!empty($extras)): ?>
    <div style="font-size:6.5pt;color:#4a6090;margin-top:1mm;display:flex;gap:3mm;flex-wrap:wrap;">
      <?php foreach ($extras as $ex): ?>
      <span style="background:#eef2f8;padding:0.5mm 1.5mm;border-radius:2px;"><?= xss($ex) ?></span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Rx + MÉDICAMENTS ── -->
  <div class="rx-section">
    <div class="rx-logo">℞</div>

    <?php if (empty($medicaments)): ?>
      <p class="no-med">Aucun médicament prescrit pour cette consultation.</p>
    <?php else: ?>
    <ul class="med-list">
      <?php foreach ($medicaments as $i => $med): ?>
      <li class="med-item">
        <div class="med-name">
          <?= ($i + 1) ?>. <?= xss($med['nom']) ?>
          <?php if ($med['dosage']): ?>
          <span class="med-dosage"> <?= xss($med['dosage']) ?></span>
          <?php endif; ?>
          <?php if (!empty($med['voie']) && $med['voie'] !== 'Orale'): ?>
          <span style="font-size:6.5pt;color:#4a6090;font-weight:400;"> (<?= xss($med['voie']) ?>)</span>
          <?php endif; ?>
        </div>
        <?php if ($med['posologie']): ?>
        <div class="med-posologie"><?= xss($med['posologie']) ?></div>
        <?php endif; ?>
        <div style="display:flex;gap:3mm;flex-wrap:wrap;margin-top:0.5mm;">
          <?php if ($med['duree']): ?>
          <div class="med-duree">⏱ <?= xss($med['duree']) ?> jour(s)</div>
          <?php endif; ?>
          <?php if (!empty($med['note'])): ?>
          <div class="med-duree" style="color:#c0392b;">⚠ <?= xss($med['note']) ?></div>
          <?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if (!empty($data['examens_demandes'])): ?>
    <div style="margin-top:2.5mm;padding:1.5mm 2mm;background:#f0f4fa;border-left:2px solid #1a3a6b;border-radius:2px;">
      <div style="font-size:6.5pt;font-weight:700;color:#1a3a6b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.5mm;">Examens demandés</div>
      <div style="font-size:7pt;color:#333;"><?= xss($data['examens_demandes']) ?></div>
    </div>
    <?php endif; ?>

    <?php if (!empty($data['conclusion'])): ?>
    <div style="margin-top:2mm;padding:1.5mm 2mm;background:#f0faf4;border-left:2px solid #27ae60;border-radius:2px;">
      <div style="font-size:6.5pt;font-weight:700;color:#27ae60;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.5mm;">Conduite à tenir</div>
      <div style="font-size:7pt;color:#333;"><?= xss(mb_substr($data['conclusion'], 0, 160)) ?><?= mb_strlen($data['conclusion']) > 160 ? '…' : '' ?></div>
    </div>
    <?php endif; ?>

    <?php if (!empty($data['prochain_rdv'])): ?>
    <div style="margin-top:1.5mm;font-size:6.5pt;color:#555;">
      🗓 Prochain RDV : <strong><?= xss($data['prochain_rdv']) ?></strong>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── PIED : date + signature ── -->
  <div class="footer-section" style="margin-top:<?= count($medicaments) < 2 ? '15mm' : '5mm' ?>">

    <div class="date-bloc">
      <strong>Fait à :</strong>
      Clinique Ishin Ashina<br>
      Le <?= date('d/m/Y') ?><br>
      <?php if ($data['num_ordre']): ?>
      N° <?= xss($data['num_ordre']) ?>
      <?php endif; ?>
    </div>

    <div class="signature-bloc">
      <div class="signature-wrap">
        <?php if (!empty($data['signature_svg'])): ?>
          <?= $data['signature_svg'] ?>
        <?php else: ?>
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 60" width="180" height="54">
            <path d="M10,45 C25,15 40,48 60,25 C78,8 85,42 110,28 C130,18 140,44 170,35 C182,30 190,42 195,40"
                  stroke="#1a3a6b" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
            <path d="M10,49 C70,47 140,50 195,48" stroke="#1a3a6b" stroke-width="0.8" fill="none" opacity="0.4"/>
          </svg>
        <?php endif; ?>
      </div>
      <div class="signature-line">Signature &amp; Cachet</div>
      <div class="signature-name">Dr <?= xss($data['m_prenom'] . ' ' . $data['m_nom']) ?></div>
    </div>
  </div>

  <!-- RPPS / identifiant -->
  <div class="rpps">
    Clinique Ishin Ashina · <?= xss($data['specialite'] ?? 'Médecine Générale') ?>
    <?php if ($data['num_ordre']): ?>· N° <?= xss($data['num_ordre']) ?><?php endif; ?>
    · Confidentiel — usage médical exclusif
  </div>

</div><!-- /sheet -->

</body>
</html>
