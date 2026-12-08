<?php
declare(strict_types=1);

/**
 * Yeni Etkinlik Oluşturma (OOP Kalıtım: WorkshopEvent / ConferenceEvent + M:N event_tags + POST/CSRF/PRG).
 */
require_once __DIR__ . '/../src/bootstrap.php';
requireManager($currentUser);
require_once __DIR__ . '/../src/Models/WorkshopEvent.php';
require_once __DIR__ . '/../src/Models/ConferenceEvent.php';

$venues = $eventRepo->findAllVenues();
$tags = $eventRepo->findAllTags();

$formError = null;
$old = [
    'title' => '',
    'description' => '',
    'event_type' => 'workshop',
    'venue_id' => $venues !== [] ? (string) $venues[0]['venue_id'] : '',
    'instructor' => '',
    'skill_level' => 'Intermediate',
    'hall_name' => '',
    'has_certificate' => '1',
    'capacity' => '25',
    'ticket_price' => '150.00',
    'starts_at' => (new DateTime('+10 days 10:00'))->format('Y-m-d\TH:i'),
    'ends_at' => (new DateTime('+10 days 13:00'))->format('Y-m-d\TH:i'),
    'tag_ids' => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Geçersiz CSRF token.');
        redirect('create_event.php');
    }

    $old = [
        'title' => trim((string) ($_POST['title'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'event_type' => (string) ($_POST['event_type'] ?? 'workshop'),
        'venue_id' => (string) ($_POST['venue_id'] ?? ''),
        'instructor' => trim((string) ($_POST['instructor'] ?? '')),
        'skill_level' => (string) ($_POST['skill_level'] ?? 'Intermediate'),
        'hall_name' => trim((string) ($_POST['hall_name'] ?? '')),
        'has_certificate' => isset($_POST['has_certificate']) ? '1' : '0',
        'capacity' => (string) ($_POST['capacity'] ?? '25'),
        'ticket_price' => (string) ($_POST['ticket_price'] ?? '0'),
        'starts_at' => (string) ($_POST['starts_at'] ?? ''),
        'ends_at' => (string) ($_POST['ends_at'] ?? ''),
        'tag_ids' => array_map('intval', is_array($_POST['tag_ids'] ?? null) ? $_POST['tag_ids'] : []),
    ];

    try {
        $venueId = filter_var($old['venue_id'], FILTER_VALIDATE_INT);
        $capacity = filter_var($old['capacity'], FILTER_VALIDATE_INT);
        $price = is_numeric($old['ticket_price']) ? (float) $old['ticket_price'] : -1.0;

        if (!is_int($venueId) || !is_int($capacity)) {
            throw new InvalidArgumentException('Mekan ve kontenjan geçerli tam sayı olmalıdır.');
        }

        $startsSql = str_replace('T', ' ', $old['starts_at']);
        $endsSql = str_replace('T', ' ', $old['ends_at']);
        $hasCert = $old['has_certificate'] === '1';

        // Bölüm 5 & 6: İş kuralları doğrudan OOP kurucu (__construct) içinde doğrulanır!
        if ($old['event_type'] === 'conference') {
            $eventModel = new ConferenceEvent(
                $venueId,
                $old['title'],
                $old['description'],
                $capacity,
                $capacity,
                $price,
                $startsSql,
                $endsSql,
                $old['hall_name'],
                $hasCert
            );
        } elseif ($old['event_type'] === 'workshop') {
            $eventModel = new WorkshopEvent(
                $venueId,
                $old['title'],
                $old['description'],
                $capacity,
                $capacity,
                $price,
                $startsSql,
                $endsSql,
                $old['instructor'],
                $old['skill_level'],
                $hasCert
            );
        } else {
            throw new InvalidArgumentException('Etkinlik türü workshop veya conference olmalıdır.');
        }

        $creatorId = $currentUser ? (int) $currentUser['attendee_id'] : 1;
        $newId = $eventRepo->createEvent($eventModel, $old['tag_ids'], $creatorId);

        setFlash(
            'success',
            sprintf(
                '%s (%s) oluşturuldu ve %d etiketle InnoDB transaction içinde kaydedildi (COMMIT).',
                $eventModel->getTitle(),
                $eventModel::class,
                count($old['tag_ids'])
            )
        );
        redirect('event_detail.php?id=' . $newId);
    } catch (InvalidArgumentException $e) {
        $formError = $e->getMessage();
    } catch (PDOException $e) {
        error_log('create_event PDOException: ' . $e->getMessage());
        $formError = 'Etkinlik kaydedilirken veritabanı hatası oluştu (ROLLBACK).';
    }
}

$pageTitle = 'Yeni Etkinlik Oluştur (OOP Kalıtım + M:N Etiketler)';
$activeNav = 'create';
require __DIR__ . '/../views/layout/header.php';
?>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Yeni Etkinlik Formu (<code>WorkshopEvent</code> / <code>ConferenceEvent</code>)</h2>
            <p class="card-subtitle">
                Gönderilen veriler önce OOP alt sınıf kurucularında (<code>InvalidArgumentException</code>) doğrulanır,
                ardından <code>events</code> + <code>event_tags</code> + <code>audit_logs</code> tek transaction'da kaydedilir.
            </p>
        </div>
        <a href="index.php" class="btn btn-secondary btn-sm">← Gezgine Dön</a>
    </div>

    <?php if ($formError !== null): ?>
        <div class="alert alert-danger" style="margin-bottom: 1rem;">
            <strong>Doğrulama Hatası (<code>InvalidArgumentException</code>):</strong> <?= e($formError) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="create_event.php" class="stack-md">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

        <div class="grid-2">
            <div class="form-group">
                <label for="ev-title">Etkinlik Başlığı * (4–160 karakter)</label>
                <input id="ev-title" type="text" name="title" required maxlength="160"
                       value="<?= e((string) $old['title']) ?>"
                       placeholder="Örn: PHP PDO & InnoDB İleri Uygulama Atölyesi">
            </div>

            <div class="form-group">
                <label for="ev-type">OOP Alt Sınıf Türü *</label>
                <select id="ev-type" name="event_type" onchange="toggleSubtypeFields()">
                    <option value="workshop" <?= $old['event_type'] === 'workshop' ? 'selected' : '' ?>>
                        WorkshopEvent (Atölye — Eğitmen &amp; Seviye)
                    </option>
                    <option value="conference" <?= $old['event_type'] === 'conference' ? 'selected' : '' ?>>
                        ConferenceEvent (Konferans — Salon Adı)
                    </option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="ev-desc">Açıklama * (en az 10 karakter)</label>
            <textarea id="ev-desc" name="description" required><?= e((string) $old['description']) ?></textarea>
        </div>

        <!-- WorkshopEvent'e özel alanlar -->
        <div id="workshop-fields" class="grid-2">
            <div class="form-group">
                <label for="ev-instructor">Eğitmen Adı (WorkshopEvent) *</label>
                <input id="ev-instructor" type="text" name="instructor" maxlength="120"
                       value="<?= e((string) $old['instructor']) ?>" placeholder="Örn: Dr. Kerem Aydın">
            </div>
            <div class="form-group">
                <label for="ev-level">Seviye (WorkshopEvent)</label>
                <select id="ev-level" name="skill_level">
                    <?php foreach (['Beginner', 'Intermediate', 'Advanced'] as $lvl): ?>
                        <option value="<?= $lvl ?>" <?= $old['skill_level'] === $lvl ? 'selected' : '' ?>><?= $lvl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- ConferenceEvent'e özel alanlar -->
        <div id="conference-fields" class="form-group" style="display: none;">
            <label for="ev-hall">Salon Adı (ConferenceEvent) *</label>
            <input id="ev-hall" type="text" name="hall_name" maxlength="100"
                   value="<?= e((string) $old['hall_name']) ?>" placeholder="Örn: Büyük Konferans Salonu A">
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label for="ev-venue">Mekan *</label>
                <select id="ev-venue" name="venue_id" required>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?= (int) $v['venue_id'] ?>" <?= $old['venue_id'] === (string) $v['venue_id'] ? 'selected' : '' ?>>
                            <?= e((string) $v['name']) ?> (<?= e((string) $v['city']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="ev-cap">Kontenjan * (1–5000)</label>
                <input id="ev-cap" type="number" name="capacity" min="1" max="5000" required value="<?= e((string) $old['capacity']) ?>">
            </div>

            <div class="form-group">
                <label for="ev-price">Bilet Ücreti (TL, 0 = Ücretsiz)</label>
                <input id="ev-price" type="number" step="0.01" min="0" name="ticket_price" required value="<?= e((string) $old['ticket_price']) ?>">
            </div>
        </div>

        <div class="grid-2">
            <div class="form-group">
                <label for="ev-start">Başlangıç Tarihi &amp; Saati *</label>
                <input id="ev-start" type="datetime-local" name="starts_at" required value="<?= e((string) $old['starts_at']) ?>">
            </div>
            <div class="form-group">
                <label for="ev-end">Bitiş Tarihi &amp; Saati *</label>
                <input id="ev-end" type="datetime-local" name="ends_at" required value="<?= e((string) $old['ends_at']) ?>">
            </div>
        </div>

        <div class="form-group">
            <label>Etiketler (Çoktan Çoğa — <code>event_tags</code>)</label>
            <div class="checkbox-grid">
                <?php foreach ($tags as $t): ?>
                    <label class="checkbox-pill">
                        <input type="checkbox" name="tag_ids[]" value="<?= (int) $t['tag_id'] ?>"
                               <?= in_array((int) $t['tag_id'], $old['tag_ids'], true) ? 'checked' : '' ?>>
                        <span class="tag-dot" style="background: <?= e((string) $t['color_hex']) ?>;"></span>
                        #<?= e((string) $t['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <label class="checkbox-pill" style="width: fit-content;">
            <input type="checkbox" name="has_certificate" value="1" <?= $old['has_certificate'] === '1' ? 'checked' : '' ?>>
            Katılım Sertifikası Verilir
        </label>

        <div class="row-gap">
            <button type="submit" class="btn btn-primary">Etkinliği Oluştur (POST + PRG)</button>
            <a href="index.php" class="btn btn-secondary">İptal</a>
        </div>
    </form>
</section>

<script>
function toggleSubtypeFields() {
    const type = document.getElementById('ev-type').value;
    document.getElementById('workshop-fields').style.display = type === 'workshop' ? 'grid' : 'none';
    document.getElementById('conference-fields').style.display = type === 'conference' ? 'flex' : 'none';
}
toggleSubtypeFields();
</script>

<?php require __DIR__ . '/../views/layout/footer.php'; ?>
