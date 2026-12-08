-- EventPass Örnek Başlangıç Verileri (Seed Data)
USE eventpass;

-- 1. Katılımcılar (Şifreler init_db.php tarafından password_hash('demo1234') ile güncellenir)
INSERT INTO attendees (attendee_id, full_name, email, password_hash, role) VALUES
(1, 'Yusuf Demir (Admin)', 'admin@eventpass.dev', 'placeholder', 'admin'),
(2, 'Elif Yılmaz', 'elif@eventpass.dev', 'placeholder', 'organizer'),
(3, 'Mert Kaya', 'mert@eventpass.dev', 'placeholder', 'member'),
(4, 'Zeynep Aksoy', 'zeynep@eventpass.dev', 'placeholder', 'member'),
(5, 'Caner Öztürk', 'caner@eventpass.dev', 'placeholder', 'member'),
(6, 'Selin Arslan', 'selin@eventpass.dev', 'placeholder', 'member');

-- 2. Mekanlar (ID 5 mekanı bilinçli olarak etkinliğe atanmadı -> LEFT JOIN IS NULL testi)
INSERT INTO venues (venue_id, name, city, is_online, max_capacity) VALUES
(1, 'Teknopark Ana Konferans Salonu', 'İstanbul', 0, 120),
(2, 'Mühendislik Lab B-204', 'İstanbul', 0, 30),
(3, 'Kültür Merkezi Atölye Salonu', 'Ankara', 0, 40),
(4, 'EventPass Canlı Yayın (Zoom)', 'Online', 1, 200),
(5, 'Yeni Açılan İzmir İnovasyon Salonu', 'İzmir', 0, 80);

-- 3. Etiketler
INSERT INTO tags (tag_id, name, color_hex) VALUES
(1, 'php-pdo', '#6366F1'),
(2, 'mysql-innodb', '#0EA5E9'),
(3, 'siber-guvenlik', '#EF4444'),
(4, 'yapay-zeka', '#10B981'),
(5, 'kariyer', '#F59E0B'),
(6, 'web-mimari', '#8B5CF6');

-- 4. Etkinlikler (Bazıları dolu/az yer, ID 6 ve 7 bilinçli olarak 0 kayıtlı -> LEFT JOIN IS NULL raporu!)
INSERT INTO events (
    event_id, venue_id, created_by, title, description, event_type,
    instructor, skill_level, hall_name, has_certificate,
    capacity, remaining_seats, ticket_price, starts_at, ends_at, status
) VALUES
(1, 2, 1,
 'PHP 8 & PDO Güvenli Veritabanı Atölyesi',
 'Prepared statements, InnoDB transaction, Repository deseni ve XSS/CSRF savunma pratikleriyle uygulamalı atölye.',
 'workshop', 'Dr. Kerem Aydın', 'Intermediate', NULL, 1,
 5, 1, 250.00, NOW() + INTERVAL 5 DAY, NOW() + INTERVAL 5 DAY + INTERVAL 3 HOUR, 'ALMOST_FULL'),

(2, 1, 1,
 'Türkiye Web Mimarisi & Backend Zirvesi 2026',
 'Yüksek trafikli PHP ve Python backend sistemlerinde ölçeklenebilirlik, önbellekleme ve veritabanı optimizasyonu.',
 'conference', NULL, NULL, 'Büyük Salon A', 1,
 20, 16, 450.00, NOW() + INTERVAL 12 DAY, NOW() + INTERVAL 12 DAY + INTERVAL 6 HOUR, 'OPEN'),

(3, 3, 2,
 'MySQL InnoDB Transaction & Sorgu Optimizasyonu',
 'EXPLAIN planları, indeks tasarımı, JOIN stratejileri ve kilitleme (FOR UPDATE) mekanizmaları üzerine derinlemesine pratik.',
 'workshop', 'Elif Yılmaz', 'Advanced', NULL, 1,
 4, 0, 300.00, NOW() + INTERVAL 3 DAY, NOW() + INTERVAL 3 DAY + INTERVAL 4 HOUR, 'SOLD_OUT'),

(4, 4, 2,
 'Web Uygulamalarında OWASP & SQL Injection Savunması',
 'Canlı saldırı simülasyonları, parametreli sorgular, PRG deseni ve oturum güvenliği üzerine ücretsiz online atölye.',
 'workshop', 'Caner Öztürk', 'Beginner', NULL, 0,
 50, 47, 0.00, NOW() + INTERVAL 8 DAY, NOW() + INTERVAL 8 DAY + INTERVAL 2 HOUR, 'OPEN'),

(5, 1, 1,
 'Üretken Yapay Zeka ve Modern API Entegrasyonları',
 'Kurumsal uygulamalara LLM entegrasyonu, maliyet takibi ve güvenli REST API tasarımı konferansı.',
 'conference', NULL, NULL, 'Teknoloji Amfisi', 1,
 15, 13, 350.00, NOW() + INTERVAL 18 DAY, NOW() + INTERVAL 18 DAY + INTERVAL 5 HOUR, 'OPEN'),

(6, 2, 2,
 'Temiz OOP Tasarımı: Kalıtım vs Composition Lab',
 'PHP 8 strict_types, kapsülleme, protected metotlar ve bağımlılık enjeksiyonu laboratuvarı. (Henüz kayıt alınmadı)',
 'workshop', 'Elif Yılmaz', 'Intermediate', NULL, 1,
 12, 12, 180.00, NOW() + INTERVAL 22 DAY, NOW() + INTERVAL 22 DAY + INTERVAL 3 HOUR, 'OPEN'),

(7, 4, 1,
 'Genç Yazılımcılar İçin Kariyer & Portföy Zirvesi',
 'GitHub portföy incelemesi, teknik mülakat stratejileri ve canlı soru-cevap oturumu. (Henüz kayıt alınmadı)',
 'conference', NULL, NULL, 'Online Ana Sahne', 0,
 100, 100, 0.00, NOW() + INTERVAL 27 DAY, NOW() + INTERVAL 27 DAY + INTERVAL 3 HOUR, 'OPEN');

-- 5. Çoktan Çoğa Etkinlik-Etiket Bağlantıları (event_tags)
INSERT INTO event_tags (event_id, tag_id) VALUES
(1, 1), (1, 2), (1, 6),
(2, 1), (2, 6), (2, 5),
(3, 2), (3, 6),
(4, 3), (4, 1),
(5, 4), (5, 6),
(6, 1), (6, 6),
(7, 5);

-- 6. Kayıtlar (Events 1, 2, 3, 4, 5 için; 6 ve 7 kasten boş!)
INSERT INTO registrations (registration_id, event_id, attendee_id, ticket_code, seat_note, status, registered_at) VALUES
(1, 1, 3, 'EP-2026-1001', 'Ön sıra tercih ederim', 'CONFIRMED', NOW() - INTERVAL 4 DAY),
(2, 1, 4, 'EP-2026-1002', 'Laptop priz yakınında', 'CONFIRMED', NOW() - INTERVAL 3 DAY),
(3, 1, 5, 'EP-2026-1003', '', 'CONFIRMED', NOW() - INTERVAL 2 DAY),
(4, 1, 6, 'EP-2026-1004', 'PDO sorum var', 'CONFIRMED', NOW() - INTERVAL 1 DAY),

(5, 2, 3, 'EP-2026-2001', 'Sertifika istiyorum', 'CONFIRMED', NOW() - INTERVAL 5 DAY),
(6, 2, 4, 'EP-2026-2002', '', 'CONFIRMED', NOW() - INTERVAL 4 DAY),
(7, 2, 5, 'EP-2026-2003', 'VIP giriş', 'CONFIRMED', NOW() - INTERVAL 2 DAY),
(8, 2, 6, 'EP-2026-2004', '', 'CONFIRMED', NOW() - INTERVAL 1 DAY),

(9, 3, 2, 'EP-2026-3001', '', 'CONFIRMED', NOW() - INTERVAL 6 DAY),
(10, 3, 3, 'EP-2026-3002', '', 'CONFIRMED', NOW() - INTERVAL 5 DAY),
(11, 3, 4, 'EP-2026-3003', 'InnoDB lock örneği', 'CONFIRMED', NOW() - INTERVAL 3 DAY),
(12, 3, 6, 'EP-2026-3004', '', 'CONFIRMED', NOW() - INTERVAL 2 DAY),

(13, 4, 3, 'EP-2026-4001', 'Online katılım', 'CONFIRMED', NOW() - INTERVAL 3 DAY),
(14, 4, 5, 'EP-2026-4002', '', 'CONFIRMED', NOW() - INTERVAL 2 DAY),
(15, 4, 6, 'EP-2026-4003', '', 'CONFIRMED', NOW() - INTERVAL 1 DAY),

(16, 5, 4, 'EP-2026-5001', '', 'CONFIRMED', NOW() - INTERVAL 2 DAY),
(17, 5, 5, 'EP-2026-5002', 'API demosunu merak ediyorum', 'CONFIRMED', NOW() - INTERVAL 1 DAY);

-- 7. Ödemeler
INSERT INTO payments (registration_id, amount, payment_method, payment_status, paid_at) VALUES
(1, 250.00, 'CARD', 'PAID', NOW() - INTERVAL 4 DAY),
(2, 250.00, 'CARD', 'PAID', NOW() - INTERVAL 3 DAY),
(3, 250.00, 'TRANSFER', 'PAID', NOW() - INTERVAL 2 DAY),
(4, 250.00, 'CARD', 'PAID', NOW() - INTERVAL 1 DAY),

(5, 450.00, 'CARD', 'PAID', NOW() - INTERVAL 5 DAY),
(6, 450.00, 'CARD', 'PAID', NOW() - INTERVAL 4 DAY),
(7, 450.00, 'TRANSFER', 'PAID', NOW() - INTERVAL 2 DAY),
(8, 450.00, 'CARD', 'PAID', NOW() - INTERVAL 1 DAY),

(9, 300.00, 'CARD', 'PAID', NOW() - INTERVAL 6 DAY),
(10, 300.00, 'CARD', 'PAID', NOW() - INTERVAL 5 DAY),
(11, 300.00, 'TRANSFER', 'PAID', NOW() - INTERVAL 3 DAY),
(12, 300.00, 'CARD', 'PAID', NOW() - INTERVAL 2 DAY),

(13, 0.00, 'FREE', 'PAID', NOW() - INTERVAL 3 DAY),
(14, 0.00, 'FREE', 'PAID', NOW() - INTERVAL 2 DAY),
(15, 0.00, 'FREE', 'PAID', NOW() - INTERVAL 1 DAY),

(16, 350.00, 'CARD', 'PAID', NOW() - INTERVAL 2 DAY),
(17, 350.00, 'CARD', 'PAID', NOW() - INTERVAL 1 DAY);

-- 8. Başlangıç Denetim Kayıtları
INSERT INTO audit_logs (attendee_id, action, entity_type, entity_id, details, created_at) VALUES
(1, 'CREATE_EVENT', 'event', 1, 'PHP 8 & PDO Güvenli Veritabanı Atölyesi oluşturuldu (COMMIT)', NOW() - INTERVAL 6 DAY),
(3, 'REGISTER_TICKET', 'registration', 1, 'EP-2026-1001 bileti kesildi, kontenjan kilitlendi ve düşüldü (COMMIT)', NOW() - INTERVAL 4 DAY),
(6, 'REGISTER_TICKET', 'registration', 12, 'EP-2026-3004 son koltuk satıldı, etkinlik SOLD_OUT oldu (COMMIT)', NOW() - INTERVAL 2 DAY);
