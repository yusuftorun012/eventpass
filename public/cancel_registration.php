<?php
declare(strict_types=1);

/**
 * Atomik Bilet İptali + Kontenjan İadesi (POST + CSRF + Transaction + PRG).
 */
require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Geçersiz CSRF token.');
    redirect('index.php');
}

$registrationId = filter_input(INPUT_POST, 'registration_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if (!is_int($registrationId)) {
    setFlash('danger', 'Geçersiz kayıt kimliği.');
    redirect('index.php');
}

$actorId = $currentUser ? (int) $currentUser['attendee_id'] : 0;

try {
    $eventId = $registrationRepo->cancelRegistration($registrationId, $actorId, isManager($currentUser));
    setFlash('info', 'Bilet iptal edildi, ödeme iade olarak işaretlendi ve koltuk kontenjanı +1 geri açıldı (COMMIT).');
    redirect('event_detail.php?id=' . $eventId);
} catch (InvalidArgumentException | DomainException $e) {
    setFlash('danger', $e->getMessage());
    redirect('index.php');
} catch (PDOException $e) {
    error_log('Cancel registration PDOException: ' . $e->getMessage());
    setFlash('danger', 'İptal işlemi tamamlanamadı (ROLLBACK).');
    redirect('index.php');
}
