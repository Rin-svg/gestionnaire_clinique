# ✚ CliniqueWeb — Application de Gestion de Clinique
## Guide d'installation WAMP complet

---

## 📁 Structure du projet

```
clinique/
├── index.php                  ← Page de connexion (accueil)
├── init_demo.php              ← Initialisation des données démo
├── clinique_db.sql            ← Schéma SQL complet
├── generate_bg.sh             ← Génère les fonds SVG (déjà exécuté)
│
├── includes/
│   ├── config.php             ← Configuration BDD & constantes
│   ├── db.php                 ← Singleton PDO
│   ├── auth.php               ← Authentification, RBAC, CSRF, Audit
│   ├── header.php             ← En-tête commun (navbar + loader)
│   └── footer.php             ← Pied de page commun
│
├── modules/
│   ├── dashboard.php          ← Tableau de bord
│   ├── patients.php           ← Liste + création patients
│   ├── dossier_patient.php    ← Dossier médical complet
│   ├── agenda.php             ← Calendrier mensuel + RDV
│   ├── consultations.php      ← Consultations + ordonnances XML
│   ├── admin.php              ← Administration (admin uniquement)
│   ├── logout.php             ← Déconnexion sécurisée
│   └── 403.php                ← Page accès refusé
│
├── ajax/
│   ├── search_patient.php     ← Recherche prédictive → XML
│   └── check_creneau.php      ← Vérification conflits → XML
│
└── assets/
    ├── css/main.css           ← Design system complet
    ├── js/main.js             ← Loader, AJAX, debounce, modals
    └── images/                ← Fonds de page (SVG/JPEG)
        ├── bg_accueil.jpg
        ├── bg_dashboard.jpg
        ├── bg_patients.jpg
        ├── bg_dossier.jpg
        ├── bg_agenda.jpg
        ├── bg_consultation.jpg
        └── bg_admin.jpg
```

---

## 🚀 Installation pas à pas sur WAMP

### Étape 1 — Copier le projet
```
Copier le dossier `clinique/` dans :
C:\wamp64\www\clinique\
```

### Étape 2 — Créer la base de données
1. Ouvrir **phpMyAdmin** : `http://localhost/phpmyadmin`
2. Cliquer sur **Importer**
3. Sélectionner le fichier `clinique_db.sql`
4. Cliquer **Exécuter**

### Étape 3 — Configurer la connexion (si besoin)
Ouvrir `includes/config.php` et adapter :
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'clinique_db');
define('DB_USER', 'root');   // utilisateur WAMP par défaut
define('DB_PASS', '');       // mot de passe vide par défaut sous WAMP
define('BASE_URL', 'http://localhost/clinique');
```

### Étape 4 — Initialiser les données de démonstration
Ouvrir dans le navigateur :
```
http://localhost/clinique/init_demo.php
```
Ce script crée les comptes avec de vrais hash Argon2id et insère des données de démonstration.

### Étape 5 — Se connecter
```
http://localhost/clinique/index.php
```

---

## 👤 Comptes de démonstration
| Email | Mot de passe | Rôle |
|-------|-------------|------|
| `admin@clinique.fr` | `Admin2026!` | Administrateur |
| `p.martin@clinique.fr` | `Admin2026!` | Médecin |
| `t.leclerc@clinique.fr` | `Admin2026!` | Médecin |
| `s.bernard@clinique.fr` | `Admin2026!` | Secrétaire |

---

## 🎨 Personnaliser les fonds de page
Les fichiers `assets/images/bg_*.jpg` sont actuellement des SVG vectoriels.
Pour les remplacer par de vraies photos :
1. Télécharger des photos libres de droits sur [Unsplash](https://unsplash.com) :
   - `bg_accueil.jpg` → Photo d'un médecin/infirmier en laboratoire
   - `bg_dashboard.jpg` → Couloir d'hôpital
   - `bg_patients.jpg` → Salle d'attente clinique
   - `bg_agenda.jpg` → Bureau médical
   - `bg_consultation.jpg` → Salle d'examen
   - `bg_admin.jpg` → Serveurs / datacenter
2. Les nommer exactement comme ci-dessus
3. Les placer dans `assets/images/`

---

## 🔐 Architecture de sécurité
| Mesure | Implémentation |
|--------|----------------|
| Injections SQL | PDO + requêtes préparées exclusivement |
| XSS | `htmlspecialchars()` ENT_QUOTES\|ENT_HTML5 partout |
| CSRF | Token cryptographique 64 chars (X-CSRF-TOKEN) |
| Session | HttpOnly, SameSite=Strict, régénération à la connexion |
| Mots de passe | `PASSWORD_ARGON2ID` (PHP 7.3+) |
| RBAC | 3 rôles : admin / médecin / secrétaire |
| Audit | Chaque action loguée avec horodatage + IP |

---

## 🗂 Rôles et permissions
| Fonctionnalité | Admin | Médecin | Secrétaire |
|----------------|-------|---------|------------|
| Tableau de bord | ✅ | ✅ | ✅ |
| Voir patients | ✅ | ✅ | ✅ |
| Créer/modifier patient | ✅ | ❌ | ✅ |
| Agenda & RDV | ✅ | ✅ | ✅ |
| Consultations & ordonnances | ✅ | ✅ | ❌ |
| Administration | ✅ | ❌ | ❌ |

---

## ⚠ Avant la mise en production
- [ ] Supprimer `init_demo.php`
- [ ] Changer tous les mots de passe de démonstration
- [ ] Activer HTTPS (modifier `session.cookie_secure`)
- [ ] Remplacer les images SVG par de vraies photos
- [ ] Configurer Redis/APCu pour le cache XSD
- [ ] Activer la compression Gzip/Brotli dans Apache
- [ ] Restreindre les droits MySQL (ne pas utiliser `root`)
