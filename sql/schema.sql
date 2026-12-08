-- EventPass Veritabanı Şeması (MySQL 8 / MariaDB - ENGINE=InnoDB)
-- Bölüm 1 & 2 Kuralları: DECIMAL parasal tutarlar, UNSIGNED tamsayılar, PK/FK, M:N ve InnoDB Transaction.

CREATE DATABASE IF NOT EXISTS eventpass
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE eventpass;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS event_tags;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS tags;
DROP TABLE IF EXISTS venues;
DROP TABLE IF EXISTS attendees;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Katılımcılar / Kullanıcılar
CREATE TABLE attendees (
    attendee_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('member', 'organizer', 'admin') NOT NULL DEFAULT 'member',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attendee_id),
    UNIQUE KEY uq_attendees_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Mekanlar (Bazı mekanlar bilinçli olarak etkinliğe atanmayacak -> LEFT JOIN IS NULL raporu)
CREATE TABLE venues (
    venue_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    city VARCHAR(80) NOT NULL,
    is_online TINYINT(1) NOT NULL DEFAULT 0,
    max_capacity SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (venue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Etkinlikler (workshop / conference -> PHP OOP Kalıtım: WorkshopEvent & ConferenceEvent extends Event)
CREATE TABLE events (
    event_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    venue_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    event_type ENUM('workshop', 'conference') NOT NULL DEFAULT 'workshop',
    -- Workshop'a özel alanlar
    instructor VARCHAR(120) NULL,
    skill_level ENUM('Beginner', 'Intermediate', 'Advanced') NULL,
    -- Conference'a özel alanlar
    hall_name VARCHAR(100) NULL,
    has_certificate TINYINT(1) NOT NULL DEFAULT 0,
    -- Kapasite, ücret, tarih ve durum
    capacity SMALLINT UNSIGNED NOT NULL,
    remaining_seats SMALLINT UNSIGNED NOT NULL,
    ticket_price DECIMAL(8, 2) NOT NULL DEFAULT 0.00,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('OPEN', 'ALMOST_FULL', 'SOLD_OUT') NOT NULL DEFAULT 'OPEN',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    INDEX idx_events_type_status (event_type, status),
    INDEX idx_events_starts_at (starts_at),
    CONSTRAINT fk_events_venue
        FOREIGN KEY (venue_id) REFERENCES venues(venue_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_events_creator
        FOREIGN KEY (created_by) REFERENCES attendees(attendee_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Etiketler (Tags)
CREATE TABLE tags (
    tag_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    color_hex VARCHAR(7) NOT NULL DEFAULT '#4F46E5',
    PRIMARY KEY (tag_id),
    UNIQUE KEY uq_tags_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Çoktan Çoğa Bağlantı Tablosu: events <-> tags
CREATE TABLE event_tags (
    event_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (event_id, tag_id),
    INDEX idx_event_tags_tag (tag_id),
    CONSTRAINT fk_event_tags_event
        FOREIGN KEY (event_id) REFERENCES events(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_event_tags_tag
        FOREIGN KEY (tag_id) REFERENCES tags(tag_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Kayıtlar / Biletler (InnoDB Transaction ile oluşturulur)
CREATE TABLE registrations (
    registration_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    event_id INT UNSIGNED NOT NULL,
    attendee_id INT UNSIGNED NOT NULL,
    ticket_code VARCHAR(32) NOT NULL,
    seat_note VARCHAR(120) NOT NULL DEFAULT '',
    status ENUM('CONFIRMED', 'CANCELLED') NOT NULL DEFAULT 'CONFIRMED',
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (registration_id),
    UNIQUE KEY uq_ticket_code (ticket_code),
    INDEX idx_registrations_event (event_id, status),
    INDEX idx_registrations_attendee (attendee_id),
    CONSTRAINT fk_registrations_event
        FOREIGN KEY (event_id) REFERENCES events(event_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_registrations_attendee
        FOREIGN KEY (attendee_id) REFERENCES attendees(attendee_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Ödemeler (4 tabloluk INNER JOIN ve GROUP BY / HAVING gelir raporları için)
CREATE TABLE payments (
    payment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    registration_id INT UNSIGNED NOT NULL,
    amount DECIMAL(8, 2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('CARD', 'TRANSFER', 'FREE') NOT NULL DEFAULT 'CARD',
    payment_status ENUM('PAID', 'REFUNDED') NOT NULL DEFAULT 'PAID',
    paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uq_payments_registration (registration_id),
    CONSTRAINT fk_payments_registration
        FOREIGN KEY (registration_id) REFERENCES registrations(registration_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Denetim Kayıtları (Transaction COMMIT doğrulaması)
CREATE TABLE audit_logs (
    log_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    attendee_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    entity_type VARCHAR(40) NOT NULL,
    entity_id INT UNSIGNED NOT NULL,
    details VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    INDEX idx_audit_action (action),
    INDEX idx_audit_created_at (created_at),
    CONSTRAINT fk_audit_attendee
        FOREIGN KEY (attendee_id) REFERENCES attendees(attendee_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
