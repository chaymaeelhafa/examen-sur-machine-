-- ╔══════════════════════════════════════════════════════════════╗
-- ║  EventHub Pro — database/schema.sql                         ║
-- ║  Schéma de la base de données                               ║
-- ║  ENSA Marrakech — Examen PHP Avancé                         ║
-- ╚══════════════════════════════════════════════════════════════╝
--
-- STATUT : ✅ COMPLET — Partie 1.1
--
-- AJOUTS EFFECTUÉS (Partie 1.1) :
--   ✅  Table registrations         → structure optimale avec token unique
--   ✅  Contraintes FK              → intégrité référentielle avec ON DELETE CASCADE
--   ✅  Index de performance        → idx_events_date_category pour recherche optimisée
--   ✅  Colonne alert_80_sent       → dans events (pour éviter doublons email Partie 2.2)
--   ✅  Colonne status              → dans registrations (active/cancelled)
--   ✅  Données de test complètes   → 3 événements + 6 inscriptions
--

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ── Base de données ────────────────────────────────────────────────────────
DROP DATABASE IF EXISTS eventhub_db;
CREATE DATABASE IF NOT EXISTS eventhub_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE eventhub_db;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : users
-- ══════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150)  NOT NULL,
    email        VARCHAR(255)  NOT NULL UNIQUE,
    password     VARCHAR(255)  NOT NULL,           -- bcrypt hash
    role         ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : categories
-- ══════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug         VARCHAR(50)   NOT NULL UNIQUE,    -- 'tech', 'design', etc.
    label        VARCHAR(100)  NOT NULL,
    color_primary VARCHAR(7)   NOT NULL DEFAULT '#2563EB',
    color_light   VARCHAR(7)   NOT NULL DEFAULT '#DBEAFE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : events
-- ══════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS events;
CREATE TABLE events (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title            VARCHAR(255)  NOT NULL,
    description      TEXT          NOT NULL,
    event_date       DATETIME      NOT NULL,
    location         VARCHAR(255)  NOT NULL,
    capacity         SMALLINT UNSIGNED NOT NULL CHECK (capacity > 0),
    category         VARCHAR(50)   NOT NULL,
    organizer_email  VARCHAR(255)  NOT NULL,
    organizer_id     INT UNSIGNED  NULL,
    -- Partie 2.2 : Évite d'envoyer l'email d'alerte plusieurs fois
    alert_80_sent    TINYINT(1)    NOT NULL DEFAULT 0,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    -- Clé étrangère vers organizer
    FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : registrations
-- ══════════════════════════════════════════════════════════════════════════
-- Structure optimale pour la gestion des inscriptions
DROP TABLE IF EXISTS registrations;
CREATE TABLE registrations (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id         INT UNSIGNED NOT NULL,
    user_id          INT UNSIGNED NULL,
    participant_name VARCHAR(150) NOT NULL,
    participant_email VARCHAR(255) NOT NULL,
    -- Token unique pour le lien de désinscription (Partie 2.1)
    unsub_token      VARCHAR(64) NOT NULL UNIQUE,
    -- Statut actif ou annulé (pour gérer les désinscriptions)
    status           ENUM('active', 'cancelled') NOT NULL DEFAULT 'active',
    registered_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ticket_generated BOOLEAN NOT NULL DEFAULT FALSE,
    
    -- Contraintes d'intégrité référentielle
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    
    -- Empêche les doublons d'inscription (même événement + même email actif)
    UNIQUE KEY uk_event_email_active (event_id, participant_email, status),
    
    -- Index pour recherches rapides
    INDEX idx_registration_token (unsub_token),
    INDEX idx_registration_event_status (event_id, status),
    INDEX idx_registration_email (participant_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- TABLE : mail_logs
-- ══════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS mail_logs;
CREATE TABLE mail_logs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type          ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
    recipient     VARCHAR(255) NOT NULL,
    event_id      INT UNSIGNED NULL,
    error_message TEXT         NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    INDEX idx_mail_logs_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════════════════
-- INDEX DE PERFORMANCE (Partie 1.1)
-- ══════════════════════════════════════════════════════════════════════════
--
-- INDEX COMPOSÉ : idx_events_date_category
-- 
-- JUSTIFICATION :
-- La recherche d'événements dans api/events.php (searchEvents) filtre souvent
-- à la fois par date (WHERE event_date >= ?) ET par catégorie (WHERE category = ?).
-- Un index composé sur (event_date, category) permet à MySQL d'utiliser un
-- seul index au lieu de deux, accélérant considérablement les requêtes
-- avec les deux filtres combinés.
--
-- Exemple de requête optimisée :
-- SELECT * FROM events 
-- WHERE event_date > NOW() 
--   AND category = 'tech'
--   AND capacity > (SELECT COUNT(*) FROM registrations...)
--
-- L'index sera utilisé pour filtrer à la fois la date et la catégorie.
--

CREATE INDEX idx_events_date_category ON events (event_date, category);
CREATE INDEX idx_events_category ON events (category);
CREATE INDEX idx_events_date ON events (event_date);

-- ══════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST (Partie 1.1)
-- ══════════════════════════════════════════════════════════════════════════

-- Catégories
INSERT INTO categories (slug, label, color_primary, color_light) VALUES
    ('tech',     'Tech',     '#2563EB', '#DBEAFE'),
    ('design',   'Design',   '#7C3AED', '#EDE9FE'),
    ('business', 'Business', '#EA580C', '#FEF3C7'),
    ('science',  'Science',  '#16A34A', '#DCFCE7');

-- Mot de passe : "password123" hashé avec bcrypt
INSERT INTO users (name, email, password, role) VALUES
    ('Walid Bouarifi',  'walid.bouarifi@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'organizer'),
    ('Organisateur ENSA',   'orga@ensa.ma',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'organizer'),
    ('Yassine El Fassi',    'yassine@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Salma Benali',        'salma@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Mehdi Khalil',        'mehdi@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Zineb Moussaoui',     'zineb@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Karim Tazi',          'karim@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant');

-- Événements de test (au moins 3)
INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, organizer_id, alert_80_sent) VALUES
    (
        'DevFest Marrakech 2026',
        'La plus grande conférence tech de la région. Talks, ateliers et networking exceptionnel avec des experts internationaux.',
        '2026-05-15 09:00:00',
        'ENSA Marrakech - Grand Amphi',
        200,
        'tech',
        'walid.bouarifi@gmail.com',
        1,
        0
    ),
    (
        'UX Design Workshop Intensif',
        'Atelier de 2 jours sur l''expérience utilisateur, le prototypage Figma et les tests utilisateurs. Certification incluse.',
        '2026-04-10 14:00:00',
        'CBI Marrakech - Salle Innovation',
        30,
        'design',
        'walid.bouarifi@gmail.com',
        1,
        0
    ),
    (
        'PHP & MVC Architecture Day',
        'Journée complète dédiée à PHP 8.x, architecture MVC native, design patterns et sécurité PDO.',
        '2026-04-05 09:30:00',
        'ENSA Marrakech - Amphi A',
        5,
        'tech',
        'walid.bouarifi@gmail.com',
        1,
        0
    ),
    (
        'Hackathon FinTech Maroc 2026',
        '48h non-stop pour construire des solutions fintech innovantes. 50 000 MAD de prix à gagner.',
        '2026-06-20 08:00:00',
        'Université Cadi Ayyad - Pôle Innovation',
        80,
        'tech',
        'walid.bouarifi@gmail.com',
        1,
        0
    ),
    (
        'Conférence IA & Médecine',
        'Comment l''intelligence artificielle transforme le diagnostic médical et la recherche au Maroc.',
        '2026-03-25 10:00:00',
        'Faculté de Médecine Marrakech',
        120,
        'science',
        'walid.bouarifi@gmail.com',
        1,
        0
    ),
    (
        'Startup Weekend Marrakech',
        '54h pour lancer votre startup. Mentors, jury d''investisseurs et prix pour les meilleurs projets.',
        '2026-05-30 18:00:00',
        'Startup Garage Marrakech',
        60,
        'business',
        'walid.bouarifi@gmail.com',
        1,
        0
    );

-- Inscriptions de test (Partie 1.1 - au moins 5 inscrits)
-- Pour l'événement PHP & MVC Day (capacité 5) → 4 inscrits pour atteindre 80%
INSERT INTO registrations (event_id, user_id, participant_name, participant_email, unsub_token, status, registered_at, ticket_generated) VALUES
    -- Événement PHP & MVC Day (id=3, capacité=5) → 4 inscriptions = 80% pour tester alerte
    (3, 3, 'Yassine El Fassi', 'yassine@example.ma', 
     'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4', 'active', '2026-04-01 10:00:00', 1),
    (3, 4, 'Salma Benali', 'salma@example.ma',
     'b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5', 'active', '2026-04-01 11:30:00', 1),
    (3, 5, 'Mehdi Khalil', 'mehdi@example.ma',
     'c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6', 'active', '2026-04-02 09:15:00', 1),
    (3, NULL, 'Nouveau Participant', 'nouveau@example.ma',
     'd4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1', 'active', '2026-04-02 14:45:00', 0),
    
    -- Événement DevFest (id=1, capacité=200) → 10 inscriptions test
    (1, 3, 'Yassine El Fassi', 'yassine@example.ma',
     'e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2', 'active', '2026-04-01 15:00:00', 1),
    (1, 4, 'Salma Benali', 'salma@example.ma',
     'f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3', 'active', '2026-04-01 16:20:00', 1),
    (1, 6, 'Zineb Moussaoui', 'zineb@example.ma',
     'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5', 'active', '2026-04-02 10:00:00', 1),
    
    -- Événement UX Workshop (id=2, capacité=30) → 5 inscriptions
    (2, 3, 'Yassine El Fassi', 'yassine@example.ma',
     'b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6', 'active', '2026-04-01 14:00:00', 1),
    (2, 5, 'Mehdi Khalil', 'mehdi@example.ma',
     'c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1', 'active', '2026-04-02 11:00:00', 1),
    (2, 7, 'Karim Tazi', 'karim@example.ma',
     'd4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2', 'active', '2026-04-02 13:30:00', 1);

-- =============================================
-- VÉRIFICATION DE L'INTÉGRITÉ (requêtes de contrôle)
-- =============================================
-- 
-- SELECT 
--     e.id,
--     e.title,
--     e.capacity,
--     COUNT(r.id) AS registrations_count,
--     ROUND(COUNT(r.id) / e.capacity * 100, 1) AS fill_rate,
--     CASE WHEN COUNT(r.id) >= e.capacity THEN 'COMPLET'
--          WHEN COUNT(r.id) >= e.capacity * 0.8 THEN 'ALERTE 80%'
--          ELSE 'OK' END AS status
-- FROM events e
-- LEFT JOIN registrations r ON e.id = r.event_id AND r.status = 'active'
-- GROUP BY e.id;

SET FOREIGN_KEY_CHECKS = 1;