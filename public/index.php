<?php
declare(strict_types=1);

/**
 * Bölüm 8, 9, 10 & 11: Sticky GET Etkinlik Gezgini.
 * - İlk açılış vs form gönderimi: <input type="hidden" name="search" value="1">
 * - filter_input(INPUT_GET, ..., FILTER_VALIDATE_INT)
 * - Dinamik <select> etiketleri (M:N), allow-list sıralama ve Cookie tercihli LIMIT
 */
require_once __DIR__ . '/../src/bootstrap.php';

$formSubmitted = ($_SERVER['REQUEST_METHOD'] === 'GET') && isset($_GET['search']);

$query = trim((string) ($_GET['q'] ?? ''));

$tagId = filter_input(INPUT_GET, 'tag_id', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$tagId = is_int($tagId) ? $tagId : null;

$eventType = (string) ($_GET['event_type'] ?? '');
if (!in_array($eventType, ['workshop', 'conference'], true)) {
    $eventType = '';
}

$maxPriceRaw = trim((string) ($_GET['max_price'] ?? ''));
$maxPrice = null;
if ($maxPriceRaw !== '' && is_numeric($maxPriceRaw) && (float) $maxPriceRaw >= 0) {
    $maxPrice = (float) $maxPriceRaw;
}

$minSeats = filter_input(INPUT_GET, 'min_seats', FILTER_VALIDATE_INT, [
    'options' => [
        'default' => 0,
        'min_range' => 0,
        'max_range' => 500,
    ],
]);
$minSeats = is_int($minSeats) ? $minSeats : 0;

$onlyOnline = isset($_GET['only_online']) && $_GET['only_online'] === '1';

$allowedSorts = ['date_asc', 'price_asc', 'price_desc', 'seats_desc', 'popular_desc'];
$sort = (string) ($_GET['sort'] ?? 'date_asc');
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'date_asc';
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, [
    'options' => [
        'default' => $preferredLimit,
        'min_range' => 5,
        'max_range' => 50,
    ],
]);
$limit = is_int($limit) ? $limit : $preferredLimit;

$errorMessage = null;
$events = [];
$tags = [];
$kpis = [];

try {
    $tags = $eventRepo->findAllTags();
    $kpis = $reportRepo->getKpiSummary();
    $events = $eventRepo->searchEvents(
        $query,
        $tagId,
        $eventType,
        $maxPrice,
        $minSeats,
        $onlyOnline,
        $sort,
        $limit
    );
} catch (PDOException $e) {
    error_log('EventPass index query error: ' . $e->getMessage());
    http_response_code(500);
    $errorMessage = 'Etkinlikler yüklenirken bir veritabanı hatası oluştu.';
}

$pageTitle = 'Etkinlik Gezgini (Sticky GET + PDO + OOP)';
$activeNav = 'explorer';
require __DIR__ . '/../views/layout/header.php';
?>

<section class="kpi-grid">
    <div class="kpi-card">
        <span class="kpi-label">Toplam Etkinlik</span>
        <span class="kpi-value"><?= (int) ($kpis['total_events'] ?? 0) ?></span>
        <span class="kpi-meta"><?= (int) ($kpis['sold_out_events'] ?? 0) ?> etkinlik tamamen dolu</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Onaylı Biletler</span>
        <span class="kpi-value"><?= (int) ($kpis['confirmed_registrations'] ?? 0) ?></span>
        <span class="kpi-meta">InnoDB FOR UPDATE ile kesilen kayıtlar</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Toplam Bilet Geliri</span>
        <span class="kpi-value mono"><?= e(formatTry($kpis['total_revenue'] ?? 0)) ?></span>
        <span class="kpi-meta">DECIMAL(8,2) kesin parasal toplam</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">0 Kayıtlı Etkinlik</span>
        <span class="kpi-value" style="color: var(--amber);"><?= (int) ($kpis['zero_reg_events'] ?? 0) ?></span>
        <span class="kpi-meta"><a href="reports.php#zero-reg">LEFT JOIN IS NULL ile izle →</a></span>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Etkinlik Ara ve Filtrele (Sticky <code>GET</code> Formu)</h2>
            <p class="card-subtitle">
                <code>&lt;input type="hidden" name="search" value="1"&gt;</code>, <code>filter_input(INPUT_GET)</code>,
                dinamik <code>&lt;select&gt;</code> ve allow-list <code>ORDER BY</code> kullanır.
            </p>
        </div>
        <div class="row-gap">
            <?php if ($formSubmitted): ?>
                <span class="badge badge-workshop">Filtre Uygulandı (<?= count($events) ?> sonuç)</span>
                <a href="index.php" class="btn btn-secondary btn-sm">Filtreleri Sıfırla</a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="index.php" class="form-grid">
        <input type="hidden" name="search" value="1">

        <div class="form-group" style="grid-column: span 2;">
            <label for="f-q">Arama (Başlık, Açıklama, Şehir)</label>
            <input id="f-q" type="text" name="q" value="<?= e($query) ?>" placeholder="Örn: PHP, MySQL, İstanbul, OWASP...">
        </div>

        <div class="form-group">
            <label for="f-tag">Etiket (M:N <code>event_tags</code>)</label>
            <select id="f-tag" name="tag_id">
                <option value="">Tüm Etiketler</option>
                <?php foreach ($tags as $t): ?>
                    <option value="<?= (int) $t['tag_id'] ?>" <?= $tagId === (int) $t['tag_id'] ? 'selected' : '' ?>>
                        #<?= e((string) $t['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="f-type">OOP Etkinlik Türü</label>
            <select id="f-type" name="event_type">
                <option value="">Tümü (Workshop + Conference)</option>
                <option value="workshop" <?= $eventType === 'workshop' ? 'selected' : '' ?>>WorkshopEvent (Atölye)</option>
                <option value="conference" <?= $eventType === 'conference' ? 'selected' : '' ?>>ConferenceEvent (Konferans)</option>
            </select>
        </div>

        <div class="form-group">
            <label for="f-max-price">Maks. Bilet Ücreti (TL)</label>
            <input id="f-max-price" type="number" step="10" min="0" name="max_price"
                   value="<?= $maxPrice !== null ? e((string) $maxPrice) : '' ?>" placeholder="0 = Ücretsiz">
        </div>

        <div class="form-group">
            <label for="f-min-seats">Min. Boş Koltuk</label>
            <input id="f-min-seats" type="number" min="0" max="500" name="min_seats" value="<?= (int) $minSeats ?>">
        </div>

        <div class="form-group">
            <label for="f-sort">Sıralama (Allow-List)</label>
            <select id="f-sort" name="sort">
                <option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>Tarihe Göre (Yaklaşan)</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Ücret (Artan)</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Ücret (Azalan)</option>
                <option value="seats_desc" <?= $sort === 'seats_desc' ? 'selected' : '' ?>>Boş Kontenjan (Çoktan Aza)</option>
                <option value="popular_desc" <?= $sort === 'popular_desc' ? 'selected' : '' ?>>En Çok Kayıt Alan</option>
            </select>
        </div>

        <div class="form-group">
            <label for="f-limit">Kayıt Limiti (<code>PARAM_INT</code>)</label>
            <select id="f-limit" name="limit">
                <?php foreach ([5, 10, 20, 50] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $limit === $opt ? 'selected' : '' ?>><?= $opt ?> satır</option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="checkbox-pill" style="height: 38px;">
                <input type="checkbox" name="only_online" value="1" <?= $onlyOnline ? 'checked' : '' ?>>
                Sadece Online
            </label>
        </div>

        <div class="form-group">
            <button type="submit" class="btn btn-primary">Filtrele (GET)</button>
        </div>
    </form>
</section>

<?php if ($errorMessage !== null): ?>
    <div class="alert alert-danger"><?= e($errorMessage) ?></div>
<?php else: ?>
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Etkinlik Kataloğu (<?= count($events) ?> kayıt)</h2>
            <p class="card-subtitle">Her satır <code>EventFactory</code> ile <code>WorkshopEvent</code> veya <code>ConferenceEvent</code> nesnesine dönüştürülür.</p>
        </div>
        <?php if (isManager($currentUser)): ?>
        <!-- Bölüm 2.2: UPDATE ... CASE senkronizasyon butonu (POST + CSRF + PRG — Yalnızca Manager) -->
        <form method="post" action="sync_status.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="btn btn-secondary btn-sm" title="UPDATE events SET status = CASE ...">
                ↻ Durumları Güncelle (UPDATE CASE)
            </button>
        </form>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table>
            <caption>Etkinlikler, çoktan çoğa etiketler, doluluk ve PHP DateTime kalan süreleri</caption>
            <thead>
                <tr>
                    <th scope="col">Etkinlik &amp; OOP Özeti</th>
                    <th scope="col">Tür &amp; Mekan</th>
                    <th scope="col">Tarih &amp; Süre</th>
                    <th scope="col">Kontenjan</th>
                    <th scope="col" class="num">Ücret</th>
                    <th scope="col">Durum</th>
                    <th scope="col">İşlem</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($events === []): ?>
                <tr>
                    <td colspan="7" class="empty-state">
                        Arama kriterlerine uygun etkinlik bulunamadı. <a href="index.php">Tüm etkinlikleri göster</a>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($events as $row):
                    /** @var Event $model */
                    $model = $row['model'];
                    $occPct = $model->getOccupancyPercent();
                    $statusBadge = match ($model->getStatus()) {
                        'SOLD_OUT' => 'badge-soldout',
                        'ALMOST_FULL' => 'badge-warn',
                        default => 'badge-open',
                    };
                ?>
                <tr>
                    <td style="min-width: 280px;">
                        <a href="event_detail.php?id=<?= (int) $row['event_id'] ?>">
                            <strong><?= e($model->getTitle()) ?></strong>
                        </a>
                        <div class="small muted" style="margin-top: 0.2rem;">
                            <?= e($model->getSummary()) ?>
                        </div>
                        <div class="tag-list" style="margin-top: 0.45rem;">
                            <?php foreach ($row['tags'] as $t): ?>
                                <a href="index.php?search=1&amp;tag_id=<?= (int) $t['tag_id'] ?>" class="tag-chip">
                                    <span class="tag-dot" style="background: <?= e((string) $t['color_hex']) ?>;"></span>
                                    #<?= e((string) $t['name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </td>
                    <td>
                        <span class="badge <?= $model->getEventType() === 'conference' ? 'badge-conference' : 'badge-workshop' ?>">
                            <?= e($model->getTypeLabel()) ?>
                        </span>
                        <div class="small muted" style="margin-top: 0.25rem;">
                            <?= e((string) $row['venue_name']) ?> (<?= e((string) $row['venue_city']) ?>)
                        </div>
                    </td>
                    <td class="small">
                        <div class="mono"><?= e(formatDateTr((string) $row['starts_at'])) ?></div>
                        <div class="muted">
                            <?= (int) $row['duration_minutes'] ?> dk • <?= e(timeUntilEventTr((string) $row['starts_at'])) ?>
                        </div>
                    </td>
                    <td style="min-width: 140px;">
                        <div class="row-between small" style="margin-bottom: 0.25rem;">
                            <span class="mono"><strong><?= $model->getRemainingSeats() ?></strong> / <?= $model->getCapacity() ?> boş</span>
                            <span class="muted"><?= $occPct ?>%</span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill <?= $occPct >= 100 ? 'over' : ($occPct >= 75 ? 'warn' : '') ?>"
                                 style="width: <?= min(100, $occPct) ?>%;"></div>
                        </div>
                    </td>
                    <td class="num mono"><strong><?= e(formatTry($model->getTicketPrice())) ?></strong></td>
                    <td><span class="badge <?= $statusBadge ?>"><?= e($model->getStatus()) ?></span></td>
                    <td>
                        <a href="event_detail.php?id=<?= (int) $row['event_id'] ?>" class="btn btn-primary btn-sm">
                            <?= $model->isSoldOut() ? 'Detay' : 'Bilet Al →' ?>
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../views/layout/footer.php'; ?>
