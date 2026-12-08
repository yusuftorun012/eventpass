<?php
declare(strict_types=1);

/**
 * Etkinlik Detay & InnoDB Transaction Bilet Rezervasyon Ekranı (OOP Model + POST/CSRF/PRG).
 */
require_once __DIR__ . '/../src/bootstrap.php';

$eventId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if (!is_int($eventId)) {
    setFlash('warning', 'Geçersiz etkinlik kimliği.');
    redirect('index.php');
}

try {
    $event = $eventRepo->findEventDetail($eventId);
} catch (PDOException $e) {
    error_log('event_detail PDO error: ' . $e->getMessage());
    http_response_code(500);
    setFlash('danger', 'Etkinlik bilgileri yüklenirken hata oluştu.');
    redirect('index.php');
}

if ($event === null) {
    http_response_code(404);
    setFlash('warning', 'Aranan etkinlik bulunamadı.');
    redirect('index.php');
}

/** @var Event $model */
$model = $event['model'];
$occPct = $model->getOccupancyPercent();

$pageTitle = $model->getTitle();
$activeNav = 'explorer';
require __DIR__ . '/../views/layout/header.php';
?>

<div class="row-between">
    <a href="index.php" class="btn btn-secondary btn-sm">← Etkinlik Gezgini'ne Dön</a>
    <span class="badge badge-muted mono">
        PHP Sınıfı: <?= e($model::class) ?> extends Event
    </span>
</div>

<section class="card">
    <div class="row-between" style="margin-bottom: 0.75rem;">
        <div class="row-gap">
            <span class="badge <?= $model->getEventType() === 'conference' ? 'badge-conference' : 'badge-workshop' ?>">
                <?= e($model->getTypeLabel()) ?>
            </span>
            <span class="badge <?= $model->getStatus() === 'SOLD_OUT' ? 'badge-soldout' : ($model->getStatus() === 'ALMOST_FULL' ? 'badge-warn' : 'badge-open') ?>">
                <?= e($model->getStatus()) ?>
            </span>
            <span class="small muted">Organizatör: <strong><?= e((string) $event['creator_name']) ?></strong></span>
        </div>
        <div class="mono" style="font-size: 1.25rem; font-weight: 800; color: var(--emerald);">
            <?= e(formatTry($model->getTicketPrice())) ?>
        </div>
    </div>

    <h1 style="font-size: 1.4rem; font-weight: 800; letter-spacing: -0.02em;"><?= e($model->getTitle()) ?></h1>
    <p class="muted" style="margin-top: 0.45rem;"><?= e($model->getDescription()) ?></p>

    <div class="tag-list" style="margin-top: 0.75rem;">
        <?php foreach ($event['tags'] as $t): ?>
            <a href="index.php?search=1&amp;tag_id=<?= (int) $t['tag_id'] ?>" class="tag-chip">
                <span class="tag-dot" style="background: <?= e((string) $t['color_hex']) ?>;"></span>
                #<?= e((string) $t['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="kpi-grid" style="margin-top: 1rem;">
        <div class="kpi-card" style="padding: 0.85rem;">
            <span class="kpi-label">Mekan</span>
            <span style="font-weight: 700;"><?= e((string) $event['venue_name']) ?></span>
            <span class="kpi-meta"><?= e((string) $event['venue_city']) ?> <?= (int) $event['is_online'] === 1 ? '• Online' : '• Fiziksel' ?></span>
        </div>
        <div class="kpi-card" style="padding: 0.85rem;">
            <span class="kpi-label">Tarih &amp; Süre (SQL + DateTime)</span>
            <span class="mono" style="font-weight: 700;"><?= e(formatDateTr((string) $event['starts_at'])) ?></span>
            <span class="kpi-meta"><?= (int) $event['duration_minutes'] ?> dk • <?= e(timeUntilEventTr((string) $event['starts_at'])) ?></span>
        </div>
        <div class="kpi-card" style="padding: 0.85rem;">
            <span class="kpi-label">Kontenjan Durumu</span>
            <span class="mono" style="font-weight: 800;"><?= $model->getRemainingSeats() ?> / <?= $model->getCapacity() ?> boş</span>
            <div class="progress-track" style="margin-top: 0.3rem;">
                <div class="progress-fill <?= $occPct >= 100 ? 'over' : ($occPct >= 75 ? 'warn' : '') ?>"
                     style="width: <?= min(100, $occPct) ?>%;"></div>
            </div>
        </div>
        <div class="kpi-card" style="padding: 0.85rem;">
            <span class="kpi-label">OOP Alt Sınıf Özelliği</span>
            <?php if ($model instanceof WorkshopEvent): ?>
                <span style="font-weight: 700;"><?= e($model->getInstructor()) ?></span>
                <span class="kpi-meta">Seviye: <?= e($model->getSkillLevel()) ?> • <?= $model->hasCertificate() ? 'Sertifikalı' : 'Sertifikasız' ?></span>
            <?php elseif ($model instanceof ConferenceEvent): ?>
                <span style="font-weight: 700;"><?= e($model->getHallName()) ?></span>
                <span class="kpi-meta"><?= $model->hasCertificate() ? 'Katılım Sertifikalı' : 'Sertifikasız' ?></span>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="grid-sidebar">
    <!-- Left: Transactional Ticket Booking Form (POST + CSRF + PRG) -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Bilet Rezervasyonu (InnoDB <code>FOR UPDATE</code> Transaction)</h2>
                <p class="card-subtitle">
                    Tek atomik işlemde: 1) Satır kilitlenir → 2) Kontenjan 1 azalır → 3) <code>registrations</code> + <code>payments</code> + <code>audit_logs</code> yazılır → PRG yönlendirme yapılır.
                </p>
            </div>
        </div>

        <?php if ($model->isSoldOut()): ?>
            <div class="alert alert-danger">
                Bu etkinliğin kontenjanı tamamen dolmuştur (<strong>SOLD_OUT</strong>).
                Sağdaki listeden bir kaydı iptal ederseniz kontenjan atomik olarak geri açılır.
            </div>
        <?php else: ?>
            <form method="post" action="register.php" class="stack-md">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">

                <?php if (isManager($currentUser)): ?>
                <div class="form-group">
                    <label for="book-attendee">Katılımcı (Gişe / Organizatör Yetkisi)</label>
                    <select id="book-attendee" name="attendee_id" required>
                        <?php foreach ($allAttendees as $u): ?>
                            <option value="<?= (int) $u['attendee_id'] ?>"
                                <?= ($currentUser && (int) $u['attendee_id'] === (int) $currentUser['attendee_id']) ? 'selected' : '' ?>>
                                <?= e((string) $u['full_name']) ?> (<?= e((string) $u['email']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                <div class="form-group">
                    <label>Katılımcı (Self-Servis — Yalnızca Kendi Adınıza)</label>
                    <input type="hidden" name="attendee_id" value="<?= (int) ($currentUser['attendee_id'] ?? 0) ?>">
                    <input type="text" value="<?= e((string) ($currentUser['full_name'] ?? '')) ?> (<?= e((string) ($currentUser['email'] ?? '')) ?>)" disabled>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="book-method">Ödeme Yöntemi</label>
                    <select id="book-method" name="payment_method" required>
                        <?php if ($model->getTicketPrice() <= 0.0): ?>
                            <option value="FREE" selected>Ücretsiz Kayıt (0,00 TL)</option>
                        <?php else: ?>
                            <option value="CARD">Kredi / Banka Kartı (<?= e(formatTry($model->getTicketPrice())) ?>)</option>
                            <option value="TRANSFER">Havale / EFT (<?= e(formatTry($model->getTicketPrice())) ?>)</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="book-note">Katılım / Koltuk Notu (İsteğe bağlı, maks 120 karakter)</label>
                    <input id="book-note" type="text" name="seat_note" maxlength="120"
                           placeholder="Örn: Ön sıra, laptop priz yakınında...">
                </div>

                <?php if (isManager($currentUser)): ?>
                <label class="rollback-box">
                    <input type="checkbox" name="simulate_error" value="1">
                    <span>
                        <strong>Savunma / Demo Modu — Hata Simüle Et (<code>ROLLBACK</code> Testi)</strong><br>
                        <span class="muted">
                            İşaretlenirse kontenjan düşülüp ödeme yazıldıktan hemen sonra kasıtlı istisna fırlatılır;
                            InnoDB <code>rollBack()</code> ile kontenjanın eksilmediği ve yarım kayıt oluşmadığı canlı gösterilir.
                        </span>
                    </span>
                </label>
                <?php endif; ?>

                <button type="submit" class="btn btn-emerald">
                    Bilet Kes &amp; Transaction Başlat (POST + PRG)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Right: Registered Participants + Transactional Cancellation -->
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Kayıtlı Katılımcılar (<?= count($event['registrations']) ?>)</h2>
                <p class="card-subtitle">İptal işlemi ödeme iadesi + koltuk artışını tek transaction'da yapar.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Katılımcı &amp; Bilet</th>
                        <th scope="col">Ödeme</th>
                        <th scope="col">Durum</th>
                        <th scope="col">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($event['registrations'] === []): ?>
                    <tr>
                        <td colspan="4" class="empty-state">
                            Henüz kayıt yok. (Bu etkinlik <code>LEFT JOIN ... IS NULL</code> raporunda görünür.)
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($event['registrations'] as $reg): ?>
                    <tr>
                        <td>
                            <strong><?= e((string) $reg['full_name']) ?></strong>
                            <div class="small mono muted"><?= e((string) $reg['ticket_code']) ?></div>
                            <?php if ((string) $reg['seat_note'] !== ''): ?>
                                <div class="small muted">Not: <?= e((string) $reg['seat_note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <span class="mono"><?= e(formatTry($reg['amount'] ?? 0)) ?></span>
                            <div class="muted"><?= e((string) ($reg['payment_method'] ?? '-')) ?> / <?= e((string) ($reg['payment_status'] ?? '-')) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $reg['status'] === 'CONFIRMED' ? 'badge-open' : 'badge-muted' ?>">
                                <?= e((string) $reg['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            $canCancel = $reg['status'] === 'CONFIRMED'
                                && (isManager($currentUser) || ($currentUser && (int) $reg['attendee_id'] === (int) $currentUser['attendee_id']));
                            ?>
                            <?php if ($canCancel): ?>
                                <form method="post" action="cancel_registration.php"
                                      onsubmit="return confirm('Bu bilet iptal edilecek ve kontenjan +1 geri açılacak. Onaylıyor musunuz?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="registration_id" value="<?= (int) $reg['registration_id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">İptal Et</button>
                                </form>
                            <?php elseif ($reg['status'] === 'CONFIRMED'): ?>
                                <span class="small muted">Yetki yok</span>
                            <?php else: ?>
                                <span class="small muted">İade edildi</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../views/layout/footer.php'; ?>
