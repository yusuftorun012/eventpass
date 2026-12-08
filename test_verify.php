<?php
declare(strict_types=1);

/**
 * EventPass Uçtan Uca Doğrulama Paketi (PHP 8 CLI + Canlı Apache HTTP).
 */

require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Models/WorkshopEvent.php';
require_once __DIR__ . '/src/Models/ConferenceEvent.php';
require_once __DIR__ . '/src/Repositories/EventRepository.php';
require_once __DIR__ . '/src/Repositories/RegistrationRepository.php';
require_once __DIR__ . '/src/Repositories/ReportRepository.php';

echo "=== EventPass PHP 8 + PDO Doğrulama Başlıyor ===\n";

// 0. Temiz seed
require __DIR__ . '/sql/init_db.php';

$pdo = Database::createPdo();
$eventRepo = new EventRepository($pdo);
$regRepo = new RegistrationRepository($pdo);
$reportRepo = new ReportRepository($pdo);

// 1. Tüm tablolar InnoDB mi?
$tables = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'eventpass'")->fetchAll();
assert(count($tables) === 8, '8 tablo bekleniyor');
foreach ($tables as $t) {
    assert($t['ENGINE'] === 'InnoDB', $t['TABLE_NAME'] . ' InnoDB değil!');
}
echo "[PASS] 8/8 tablo ENGINE=InnoDB doğrulandı.\n";

// 2. OOP Kalıtım + Encapsulation + InvalidArgumentException doğrulaması
$ws = new WorkshopEvent(2, 'Test Atölyesi', 'Geçerli uzun açıklama metni.', 10, 10, 100.0, '2026-12-20 10:00:00', '2026-12-20 12:00:00', 'Eğitmen Test', 'Advanced');
assert($ws instanceof Event, 'WorkshopEvent is-a Event olmalı');
assert(str_contains($ws->getSummary(), 'Eğitmen Test'), 'Method override çalışmalı');

$invalidCaught = false;
try {
    new ConferenceEvent(1, 'Kısa', 'Geçersiz tarih aralığı testi.', 10, 10, -5.0, '2026-12-20 12:00:00', '2026-12-20 10:00:00', 'Salon A');
} catch (InvalidArgumentException) {
    $invalidCaught = true;
}
assert($invalidCaught, 'Geçersiz nesne durumunda InvalidArgumentException fırlatılmalı');
echo "[PASS] OOP Kalıtım (WorkshopEvent/ConferenceEvent extends Event), protected doğrulama ve InvalidArgumentException doğrulandı.\n";

// 3. InnoDB ROLLBACK testi (Event #1: remaining_seats = 1)
$before = $eventRepo->findEventDetail(1);
assert((int) $before['remaining_seats'] === 1);
$rbCaught = false;
try {
    $regRepo->bookTicket(1, 1, 'Rollback testi', 'CARD', true);
} catch (SimulatedRollbackException) {
    $rbCaught = true;
}
assert($rbCaught, 'SimulatedRollbackException bekleniyor');
$afterRb = $eventRepo->findEventDetail(1);
assert((int) $afterRb['remaining_seats'] === 1, 'ROLLBACK başarısız: koltuk eksilmiş!');
echo "[PASS] InnoDB ROLLBACK doğrulandı: kontenjan 1 olarak korundu, yarım kayıt oluşmadı.\n";

// 4. InnoDB COMMIT testi -> Event #1 son koltuğu sat -> SOLD_OUT olmalı -> sonra iptal et -> tekrar 1 boş!
$booked = $regRepo->bookTicket(1, 1, 'Son koltuk', 'CARD', false);
$afterCommit = $eventRepo->findEventDetail(1);
assert((int) $afterCommit['remaining_seats'] === 0 && $afterCommit['status'] === 'SOLD_OUT', 'COMMIT sonrası SOLD_OUT bekleniyor');

// Overbooking engeli (kontenjan 0 iken 2. katılımcı reddedilmeli)
$soldOutCaught = false;
try {
    $regRepo->bookTicket(1, 2, 'Fazla bilet', 'CARD', false);
} catch (DomainException) {
    $soldOutCaught = true;
}
assert($soldOutCaught, 'Kontenjan doluyken overbooking engellenmeli!');

// Yetkilendirme (Authorization) testi: başka bir member (ID 3), ID 1'in biletini iptal edememeli!
$unauthCaught = false;
try {
    $regRepo->cancelRegistration($booked['registration_id'], 3, false);
} catch (DomainException) {
    $unauthCaught = true;
}
assert($unauthCaught, 'Member başkasının biletini iptal edememeli (Authorization)!');

// Atomik iptal + kontenjan iadesi (owner veya manager yetkisiyle)
$regRepo->cancelRegistration($booked['registration_id'], 1, true);
$afterCancel = $eventRepo->findEventDetail(1);
assert((int) $afterCancel['remaining_seats'] === 1 && $afterCancel['status'] === 'ALMOST_FULL', 'İptal sonrası koltuk geri açılmalı');
echo "[PASS] InnoDB COMMIT, Overbooking Engeli (FOR UPDATE), Authorization ve Atomik İptal/İade doğrulandı.\n";

// 5. UPDATE ... CASE + GROUP BY / HAVING + LEFT JOIN IS NULL + 4-Table INNER JOIN
$eventRepo->syncEventStatusesWithCase(1);
$rev = $reportRepo->getEventRevenueReport(500.0, 2, 0.0);
assert(count($rev) >= 3, 'GROUP BY / HAVING en az 3 yüksek gelirli etkinlik döndürmeli');

$zeroEvents = $reportRepo->getZeroRegistrationEvents();
assert(count($zeroEvents) === 2, 'LEFT JOIN IS NULL tam 2 boş etkinlik döndürmeli');

$unusedVenues = $reportRepo->getUnusedVenues();
assert(count($unusedVenues) === 1, 'LEFT JOIN IS NULL tam 1 boş mekan döndürmeli');

$history = $reportRepo->getFourTableRegistrationHistory(10);
assert(count($history) === 10, '4 tabloluk INNER JOIN + PARAM_INT LIMIT 10 satır döndürmeli');
echo "[PASS] UPDATE CASE, GROUP BY/HAVING, LEFT JOIN IS NULL ve 4-Table INNER JOIN doğrulandı.\n";

// 6. Canlı Apache HTTP 200 & Sticky GET kontrolü
$urls = [
    'http://127.0.0.1/eventpass/public/index.php',
    'http://127.0.0.1/eventpass/public/index.php?search=1&q=PHP&tag_id=1&sort=price_asc&limit=10',
    'http://127.0.0.1/eventpass/public/event_detail.php?id=1',
    'http://127.0.0.1/eventpass/public/create_event.php',
    'http://127.0.0.1/eventpass/public/reports.php?min_revenue=500&min_attendees=2',
    'http://127.0.0.1/eventpass/public/audit.php',
    'http://127.0.0.1/eventpass/public/auth.php',
];

foreach ($urls as $url) {
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    $body = file_get_contents($url, false, $ctx);
    $statusLine = $http_response_header[0] ?? '';
    assert($body !== false && str_contains($statusLine, '200'), "HTTP 200 başarısız: {$url} ({$statusLine})");
    if (str_contains($url, 'q=PHP')) {
        assert(str_contains($body, 'value="PHP"'), 'Sticky GET değeri korunmadı!');
    }
}
echo "[PASS] Canlı Apache üzerinde 7/7 PHP sayfası HTTP 200 ve Sticky GET doğrulandı.\n";

// Temiz başlangıç verisiyle bırak
require __DIR__ . '/sql/init_db.php';
echo "=== TÜM EVENTPASS DOĞRULAMA TESTLERİ BAŞARIYLA GEÇTİ ===\n";
