/* ============================================================
   main.js — Clinique Ishin Ashina Frontend
   Gestion : Loader · CSRF · AJAX helpers · Debounce · UI
   ============================================================ */

'use strict';

// ── PAGE LOADER ───────────────────────────────────────────
window.addEventListener('load', () => {
  const loader = document.getElementById('page-loader');
  if (loader) {
    setTimeout(() => loader.classList.add('hidden'), 900);
  }
});

// ── CSRF TOKEN (injecté via meta tag) ─────────────────────
function getCsrfToken() {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? meta.getAttribute('content') : '';
}

// ── DEBOUNCE ──────────────────────────────────────────────
function debounce(fn, delay = 300) {
  let timer;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), delay);
  };
}

// ── AJAX FETCH avec CSRF ──────────────────────────────────
async function apiFetch(url, options = {}) {
  const defaults = {
    headers: {
      'X-CSRF-TOKEN': getCsrfToken(),
      'X-Requested-With': 'XMLHttpRequest',
      ...options.headers,
    },
  };
  const response = await fetch(url, { ...defaults, ...options });
  if (!response.ok) {
    throw new Error(`HTTP ${response.status}`);
  }
  return response;
}

// ── RECHERCHE PATIENT PRÉDICTIVE (AJAX + XML) ─────────────
const rechercherPatient = debounce(function(valeur) {
  const zone = document.getElementById('zone-resultats');
  if (!zone) return;

  if (valeur.length < 2) {
    zone.innerHTML = '';
    return;
  }

  zone.innerHTML = '<span class="spinner"></span>';

  apiFetch(`../ajax/search_patient.php?q=${encodeURIComponent(valeur)}`)
    .then(r => r.text())
    .then(strXml => {
      const parser = new DOMParser();
      const xmlDoc = parser.parseFromString(strXml, 'text/xml');
      const root   = xmlDoc.getElementsByTagName('recherche')[0];
      if (!root) { zone.innerHTML = '<p class="no-result">Erreur de réponse serveur.</p>'; return; }

      const statut = root.getAttribute('status');

      if (statut === 'success') {
        const patients = xmlDoc.getElementsByTagName('patient');
        let html = "<div class='table-wrap'><table class='table-sub'>";
        html += "<thead><tr><th>Nom</th><th>Prénom</th><th>Né(e) le</th><th>N° Sécu</th><th></th></tr></thead><tbody>";

        for (let i = 0; i < patients.length; i++) {
          const id      = patients[i].getAttribute('id');
          const nom     = patients[i].getElementsByTagName('nom')[0].textContent;
          const prenom  = patients[i].getElementsByTagName('prenom')[0].textContent;
          const naiss   = patients[i].getElementsByTagName('naissance')[0].textContent;
          const secu    = patients[i].getElementsByTagName('secu')[0].textContent;
          html += `<tr onclick="chargerDossier(${id})">
            <td><strong>${nom}</strong></td>
            <td>${prenom}</td>
            <td>${naiss}</td>
            <td><code>${secu}</code></td>
            <td><span class="btn btn-secondary btn-sm">Voir →</span></td>
          </tr>`;
        }
        html += '</tbody></table></div>';
        zone.innerHTML = html;

      } else if (statut === 'empty') {
        zone.innerHTML = '';
      } else {
        zone.innerHTML = '<p class="no-result">Aucun patient trouvé.</p>';
      }
    })
    .catch(err => {
      console.error('[Recherche patient]', err);
      zone.innerHTML = '<p class="no-result text-red">Erreur de connexion.</p>';
    });
}, 300);

// Bind sur l'input de recherche si présent
document.addEventListener('DOMContentLoaded', () => {
  const inp = document.getElementById('input-recherche');
  if (inp) {
    inp.addEventListener('input', e => rechercherPatient(e.target.value));
  }
});

// ── CHARGER LE DOSSIER D'UN PATIENT ──────────────────────
function chargerDossier(patientId) {
  window.location.href = `../modules/dossier_patient.php?id=${patientId}`;
}

// ── MODAL HELPERS ─────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}
// Fermer en cliquant le backdrop
document.addEventListener('click', e => {
  if (e.target.classList.contains('modal-backdrop')) {
    e.target.classList.remove('open');
  }
});
// Fermer avec Échap
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-backdrop.open')
      .forEach(m => m.classList.remove('open'));
  }
});

// ── VÉRIF DISPONIBILITÉ CRÉNEAU (AGENDA AJAX) ────────────
function verifierCreneau(medecinId, dateHeure, dureeMin = 30) {
  return apiFetch(
    `../ajax/check_creneau.php?medecin_id=${medecinId}&date_heure=${encodeURIComponent(dateHeure)}&duree=${dureeMin}`
  ).then(r => r.text()).then(strXml => {
    const parser  = new DOMParser();
    const xmlDoc  = parser.parseFromString(strXml, 'text/xml');
    const statut  = xmlDoc.getElementsByTagName('disponibilite')[0].getAttribute('status');
    return statut === 'libre';
  });
}

// ── ORDONNANCE : ajouter une ligne médicament ─────────────
let ordoCount = 0;
function ajouterLigneMed() {
  ordoCount++;
  const container = document.getElementById('ordo-lines');
  if (!container) return;
  const div = document.createElement('div');
  div.className = 'ordo-line';
  div.id = `ordo-${ordoCount}`;
  div.innerHTML = `
    <input type="text"   class="form-control" name="med_nom[]"    placeholder="Médicament / DCI"  required>
    <input type="text"   class="form-control" name="med_dose[]"   placeholder="Dosage (ex: 500mg)">
    <input type="text"   class="form-control" name="med_posologie[]" placeholder="Posologie">
    <input type="number" class="form-control" name="med_duree[]"  placeholder="Durée (j)" style="max-width:80px">
    <button type="button" class="btn btn-danger btn-icon" onclick="supprimerLigne('ordo-${ordoCount}')">✕</button>
  `;
  container.appendChild(div);
}
function supprimerLigne(id) {
  const el = document.getElementById(id);
  if (el) el.remove();
}

// ── NOTIFICATIONS FLASH ────────────────────────────────────
function showFlash(message, type = 'info') {
  const div = document.createElement('div');
  div.className = `alert alert-${type} animate-in`;
  div.style.cssText = 'position:fixed;top:80px;right:1.5rem;z-index:9000;max-width:360px;';
  div.textContent = message;
  document.body.appendChild(div);
  setTimeout(() => div.remove(), 4000);
}

// ── CONFIRMATION SUPPRESSION ──────────────────────────────
function confirmDelete(msg, url) {
  if (confirm(msg || 'Confirmer la suppression ?')) {
    window.location.href = url;
  }
}
