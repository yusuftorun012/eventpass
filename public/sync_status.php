<?php
declare(strict_types=1);

/**
 * Bölüm 2.2: UPDATE ... CASE ile tüm etkinliklerin doluluk durumlarını senkronize etme (POST + CSRF + PRG).
 */
require_once __DIR__ . '/../src/bootstrap.php';
requireManager($currentUser);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Geçersiz CSRF token.');
    redirect('index.php');
}

$actorId = $currentUser ? (int) $currentUser['attendee_id'] : 1;

try {
    $affected = $eventRepo->syncEventStatusesWithCase($actorId);
    setFlash(
        'success',
        sprintf('UPDATE ... CASE tamamlandı: %d etkinlik satırının durumu kontenjana göre güncellendi.', $affected)
    );
} catch (PDOException $e) {
    error_log('Status sync error: ' . $e->getMessage());
    setFlash('danger', 'Durum güncellemesi başarısız oldu.');
}

redirect('index.php');
