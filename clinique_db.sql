-- ============================================================
--  CLINIQUE DB — Script de création complet
--  Compatible MySQL 8+ (WAMP)
-- ============================================================

CREATE DATABASE IF NOT EXISTS clinique_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE clinique_db;

-- ─────────────────────────────────────────
-- TABLE : utilisateurs
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS utilisateurs (
  id           INT          NOT NULL AUTO_INCREMENT,
  nom          VARCHAR(100) NOT NULL,
  prenom       VARCHAR(100) NOT NULL,
  email        VARCHAR(180) NOT NULL,
  mot_de_passe VARCHAR(255) NOT NULL,
  role         ENUM('admin','medecin','secretaire') NOT NULL DEFAULT 'secretaire',
  actif        TINYINT(1)   NOT NULL DEFAULT 1,
  cree_le      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TABLE : patients
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS patients (
  id              INT          NOT NULL AUTO_INCREMENT,
  num_secu        CHAR(15)     NOT NULL,
  nom             VARCHAR(100) NOT NULL,
  prenom          VARCHAR(100) NOT NULL,
  date_naissance  DATE         NOT NULL,
  telephone       VARCHAR(20)           DEFAULT NULL,
  adresse_postale TEXT                  DEFAULT NULL,
  cree_le         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_num_secu (num_secu),
  INDEX idx_nom_prenom (nom, prenom)   -- BTREE implicite sous InnoDB
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TABLE : rendez_vous
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS rendez_vous (
  id          INT      NOT NULL AUTO_INCREMENT,
  patient_id  INT      NOT NULL,
  medecin_id  INT      NOT NULL,
  date_heure  DATETIME NOT NULL,
  duree_min   SMALLINT NOT NULL DEFAULT 30,
  statut      ENUM('attente','honore','annule') NOT NULL DEFAULT 'attente',
  note        TEXT              DEFAULT NULL,
  cree_le     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_medecin_horaire (medecin_id, date_heure),
  INDEX idx_rdv_date (date_heure),
  CONSTRAINT fk_rdv_patient  FOREIGN KEY (patient_id) REFERENCES patients(id)    ON DELETE CASCADE,
  CONSTRAINT fk_rdv_medecin  FOREIGN KEY (medecin_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TABLE : consultations
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS consultations (
  id              INT       NOT NULL AUTO_INCREMENT,
  rendez_vous_id  INT       NOT NULL,
  symptomes       TEXT              DEFAULT NULL,
  diagnostic      TEXT              DEFAULT NULL,
  tension         VARCHAR(20)       DEFAULT NULL,
  temperature     DECIMAL(4,1)      DEFAULT NULL,
  poids           DECIMAL(5,2)      DEFAULT NULL,
  date_visite     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rdv_consultation (rendez_vous_id),
  CONSTRAINT fk_consult_rdv FOREIGN KEY (rendez_vous_id) REFERENCES rendez_vous(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TABLE : ordonnances
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS ordonnances (
  id               INT          NOT NULL AUTO_INCREMENT,
  consultation_id  INT          NOT NULL,
  contenu_xml      LONGTEXT     NOT NULL,
  cle_signature    VARCHAR(255)          DEFAULT NULL,
  cree_le          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_ordo_consult FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TABLE : audit_logs
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS audit_logs (
  id           INT          NOT NULL AUTO_INCREMENT,
  user_id      INT                   DEFAULT NULL,
  action       VARCHAR(100) NOT NULL,
  table_cible  VARCHAR(60)           DEFAULT NULL,
  enreg_id     INT                   DEFAULT NULL,
  ip           VARCHAR(45)           DEFAULT NULL,
  detail       TEXT                  DEFAULT NULL,
  cree_le      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_log_date (cree_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- DONNÉES DE DÉMO
-- ─────────────────────────────────────────

-- Utilisateurs (mots de passe hachés Argon2id — valeur de démo : "Admin2026!")
INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, role) VALUES
('Dupuis',   'Camille', 'admin@clinique.fr',      '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescryptedHashAdmin',   'admin'),
('Martin',   'Pierre',  'p.martin@clinique.fr',   '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescryptedHashMedecin', 'medecin'),
('Bernard',  'Sophie',  's.bernard@clinique.fr',  '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescryptedHashSecr',    'secretaire');

-- NOTE : Remplacez les hachages ci-dessus en exécutant init_demo.php depuis le navigateur.
-- init_demo.php régénère les vrais hachages Argon2id et insère des patients de démo.
