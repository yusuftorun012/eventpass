<?php
declare(strict_types=1);

/**
 * Bölüm 6, 8 & 9: POST + CSRF + InnoDB Transaction + Özel->Genel Catch + PRG (Post/Redirect/Get).
 */
require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

$eventId = filter_input(INPUT_POST, 'event_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$targetUrl = is_int($eventId) ? 'event_detail.php?id=' . $eventId : 'index.php';

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Güvenlik doğrulaması (CSRF) başarısız oldu.');
    redirect($targetUrl);
}

$attendeeId = filter_input(INPUT_POST, 'attendee_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if (!is_int($eventId) || !is_int($attendeeId)) {
    setFlash('danger', 'Etkinlik veya katılımcı kimliği geçersiz.');
    redirect($targetUrl);
}

$sessionAttendeeId = $currentUser ? (int) $currentUser['attendee_id'] : 0;
if (!isManager($currentUser) && $attendeeId !== $sessionAttendeeId) {
    setFlash('danger', 'Yetkisiz işlem (Authorization): Member rolü yalnızca kendi adına bilet alabilir.');
    redirect($targetUrl);
}

$seatNote = trim((string) ($_POST['seat_note'] ?? ''));
$paymentMethod = (string) ($_POST['payment_method'] ?? 'CARD');
$simulateError = isManager($currentUser) && isset($_POST['simulate_error']) && $_POST['simulate_error'] === '1';

// Bölüm 6.1: Özel istisna türleri genel istisna türlerinden ÖNCE yakalanır.
try {
    $result = $registrationRepo->bookTicket(
        $eventId,
        $attendeeId,
        $seatNote,
        $paymentMethod,
        $simulateError
    );
    setFlash(
        'success',
        sprintf(
            'InnoDB COMMIT başarılı! Bilet kodu: %s (%s). Sayfayı yenileseniz bile PRG sayesinde çifte bilet kesilmez.',
            $result['ticket_code'],
            formatTry($result['amount'])
        )
    );
} catch (SimulatedRollbackException $e) {
    setFlash('warning', $e->getMessage());
} catch (InvalidArgumentException | DomainException $e) {
    setFlash('danger', $e->getMessage());
} catch (PDOException $e) {
    error_log('Registration PDOException: ' . $e->getMessage());
    setFlash('danger', 'Rezervasyon sırasında beklenmeyen bir veritabanı hatası oluştu (ROLLBACK uygulandı).');
}

// PRG: Başarılı veya hatalı POST sonrası GET sayfasına yönlendir
redirect($targetUrl);
