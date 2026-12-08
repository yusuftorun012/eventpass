<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Support/helpers.php';
require_once __DIR__ . '/Repositories/EventRepository.php';
require_once __DIR__ . '/Repositories/RegistrationRepository.php';
require_once __DIR__ . '/Repositories/ReportRepository.php';

// Bölüm 4.6: Session her zaman herhangi bir HTML çıktısından ÖNCE başlatılır.
startAppSession();

try {
    $pdo = Database::createPdo();
} catch (PDOException $e) {
    error_log('EventPass DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    echo '<!doctype html><html lang="tr"><meta charset="UTF-8"><body style="font-family:sans-serif;padding:2rem;">'
        . '<h1>Veritabanı Bağlantısı Kurulamadı</h1>'
        . '<p>XAMPP MySQL servisinin çalıştığından ve <code>sql/init_db.php</code> kurulumunun yapıldığından emin olun.</p>'
        . '</body></html>';
    exit;
}

$eventRepo = new EventRepository($pdo);
$registrationRepo = new RegistrationRepository($pdo);
$reportRepo = new ReportRepository($pdo);

$allAttendees = $eventRepo->findAllAttendees();
$sessionUserId = isset($_SESSION['attendee_id']) ? (int) $_SESSION['attendee_id'] : 0;
$currentUser = $sessionUserId > 0 ? $eventRepo->findAttendeeById($sessionUserId) : null;

if ($currentUser === null && $allAttendees !== []) {
    $currentUser = $allAttendees[0];
    $_SESSION['attendee_id'] = (int) $currentUser['attendee_id'];
}

$currentTheme = getPreferredTheme();
$preferredLimit = getPreferredLimit();
