<?php
declare(strict_types=1);

/**
 * Bölüm 2.5, 2.6, 2.7 & 8: Sticky GET SQL Raporları:
 * - GROUP BY / HAVING (Gelir, katılımcı ve doluluk eşiği)
 * - LEFT JOIN ... WHERE ... IS NULL (0 kayıtlı etkinlikler & boş mekanlar)
 * - 4 Tabloluk INNER JOIN (attendees -> registrations -> payments -> events)
 */
require_once __DIR__ . '/../src/bootstrap.php';

$minRevenueRaw = trim((string) ($_GET['min_revenue'] ?? '0'));
$minRevenue = is_numeric($minRevenueRaw) && (float) $minRevenueRaw >= 0 ? (float) $minRevenueRaw : 0.0;

$minAttendees = filter_input(INPUT_GET, 'min_attendees', FILTER_VALIDATE_INT, [
    'options' => ['default' => 1, 'min_range' => 1, 'max_range' => 500],
]);
$minAttendees = is_int($minAttendees) ? $minAttendees : 1;

$minOccupancyRaw = trim((string) ($_GET['min_occupancy'] ?? '0'));
$minOccupancy = is_numeric($minOccupancyRaw) && (float) $minOccupancyRaw >= 0 ? min(100.0, (float) $minOccupancyRaw) : 0.0;

$revenueRows = [];
$tagRows = [];
$zeroRegEvents = [];
$unusedVenues = [];
$fourTableRows = [];
$errorMessage = null;

try {
    $revenueRows = $reportRepo->getEventRevenueReport($minRevenue, $minAttendees, $minOccupancy);
    $tagRows = $reportRepo->getTagPerformanceReport(1);
    $zeroRegEvents = $reportRepo->getZeroRegistrationEvents();
    $unusedVenues = $reportRepo->getUnusedVenues();
    $fourTableRows = $reportRepo->getFourTableRegistrationHistory(15);
} catch (PDOException $e) {
    error_log('Reports PDO error: ' . $e->getMessage());
    http_response_code(500);
    $errorMessage = 'Raporlar oluşturulurken veritabanı hatası oluştu.';
}

$chartLabels = array_map(static fn (array $r): string => mb_strimwidth((string) $r['title'], 0, 26, '…'), $revenueRows);
$chartRevenue = array_map(static fn (array $r): float => (float) $r['total_revenue'], $revenueRows);
$chartOccupancy = array_map(static fn (array $r): float => (float) $r['occupancy_pct'], $revenueRows);

$pageTitle = 'SQL Analitik Raporları (GROUP BY / HAVING & LEFT JOIN IS NULL)';
$activeNav = 'reports';
require __DIR__ . '/../views/layout/header.php';
?>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Sticky <code>GET</code> Rapor Eşikleri (<code>GROUP BY ... HAVING</code>)</h2>
            <p class="card-subtitle">
                <code>WHERE</code> gruplamadan önce tekil satırları, <code>HAVING</code> ise <code>GROUP BY</code> sonrası oluşan grupları filtreler.
            </p>
        </div>
        <a href="reports.php" class="btn btn-secondary btn-sm">Varsayılana Dön</a>
    </div>

    <form method="get" action="reports.php" class="form-grid">
        <div class="form-group">
            <label for="r-min-rev">Min. Toplam Gelir (HAVING ≥ TL)</label>
            <input id="r-min-rev" type="number" step="50" min="0" name="min_revenue" value="<?= e((string) $minRevenue) ?>">
        </div>
        <div class="form-group">
            <label for="r-min-att">Min. Onaylı Katılımcı (HAVING ≥)</label>
            <input id="r-min-att" type="number" min="1" max="500" name="min_attendees" value="<?= (int) $minAttendees ?>">
        </div>
        <div class="form-group">
            <label for="r-min-occ">Min. Doluluk Oranı (HAVING ≥ %)</label>
            <input id="r-min-occ" type="number" step="5" min="0" max="100" name="min_occupancy" value="<?= e((string) $minOccupancy) ?>">
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary">Raporu Güncelle (GET)</button>
        </div>
    </form>
</section>

<?php if ($errorMessage !== null): ?>
    <div class="alert alert-danger"><?= e($errorMessage) ?></div>
<?php else: ?>

<!-- Chart + Report 1: GROUP BY + HAVING -->
<section class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Etkinlik Geliri &amp; Doluluk Grafiği</h2>
                <p class="card-subtitle"><code>GROUP BY / HAVING</code> sonucuna göre dinamik Chart.js görselleştirmesi</p>
            </div>
        </div>
        <div class="chart-box">
            <canvas id="revenueChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Etiket Bazlı Performans (M:N <code>GROUP BY</code>)</h2>
                <p class="card-subtitle"><code>tags → event_tags → registrations → payments</code></p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Etiket</th>
                        <th scope="col" class="num">Etkinlik</th>
                        <th scope="col" class="num">Kayıt</th>
                        <th scope="col" class="num">Toplam Gelir</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tagRows as $t): ?>
                    <tr>
                        <td>
                            <a href="index.php?search=1&amp;tag_id=<?= (int) $t['tag_id'] ?>" class="tag-chip">
                                <span class="tag-dot" style="background: <?= e((string) $t['color_hex']) ?>;"></span>
                                #<?= e((string) $t['name']) ?>
                            </a>
                        </td>
                        <td class="num mono"><?= (int) $t['event_count'] ?></td>
                        <td class="num mono"><?= (int) $t['total_registrations'] ?></td>
                        <td class="num mono"><strong><?= e(formatTry($t['total_revenue'])) ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">1. Gelir &amp; Doluluk Raporu (<code>GROUP BY ... HAVING</code>)</h2>
            <p class="card-subtitle">
                <code>HAVING total_revenue &gt;= <?= e((string) $minRevenue) ?> AND confirmed_count &gt;= <?= (int) $minAttendees ?> AND occupancy_pct &gt;= <?= e((string) $minOccupancy) ?></code>
            </p>
        </div>
        <span class="badge badge-workshop"><?= count($revenueRows) ?> etkinlik</span>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Etkinlik</th>
                    <th scope="col">Tür &amp; Şehir</th>
                    <th scope="col" class="num">Onaylı Kayıt</th>
                    <th scope="col" style="min-width: 150px;">Doluluk</th>
                    <th scope="col" class="num">Bilet Ücreti</th>
                    <th scope="col" class="num">Toplam Gelir</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($revenueRows === []): ?>
                <tr><td colspan="6" class="empty-state">Belirtilen <code>HAVING</code> eşiğine uyan etkinlik yok.</td></tr>
            <?php else: ?>
                <?php foreach ($revenueRows as $r):
                    $occ = (float) $r['occupancy_pct'];
                ?>
                <tr>
                    <td>
                        <a href="event_detail.php?id=<?= (int) $r['event_id'] ?>"><strong><?= e((string) $r['title']) ?></strong></a>
                    </td>
                    <td class="small muted"><?= e((string) $r['event_type']) ?> • <?= e((string) $r['venue_city']) ?></td>
                    <td class="num mono"><?= (int) $r['confirmed_count'] ?> / <?= (int) $r['capacity'] ?></td>
                    <td>
                        <div class="row-between small" style="margin-bottom:0.2rem;">
                            <span class="mono"><?= $occ ?>%</span>
                            <span class="muted"><?= e((string) $r['status']) ?></span>
                        </div>
                        <div class="progress-track">
                            <div class="progress-fill <?= $occ >= 100 ? 'over' : ($occ >= 75 ? 'warn' : '') ?>" style="width: <?= min(100, $occ) ?>%;"></div>
                        </div>
                    </td>
                    <td class="num mono"><?= e(formatTry($r['ticket_price'])) ?></td>
                    <td class="num mono"><strong><?= e(formatTry($r['total_revenue'])) ?></strong></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Report 2: LEFT JOIN ... WHERE ... IS NULL (Bölüm 2.6!) -->
<section id="zero-reg" class="grid-2">
    <div class="card" style="border-color: rgba(245, 158, 11, 0.35);">
        <div class="card-header">
            <div>
                <h2 class="card-title" style="color: var(--amber);">2. Hiç Kayıt Almayan Etkinlikler (<code>LEFT JOIN ... IS NULL</code>)</h2>
                <p class="card-subtitle">Bölüm 2.6 deseni: <code>LEFT JOIN registrations r ... WHERE r.registration_id IS NULL</code></p>
            </div>
            <span class="badge badge-warn"><?= count($zeroRegEvents) ?> etkinlik</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Etkinlik</th>
                        <th scope="col">Mekan</th>
                        <th scope="col">Tarih</th>
                        <th scope="col">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($zeroRegEvents === []): ?>
                    <tr><td colspan="4" class="empty-state">Tüm etkinlikler en az 1 kayıt almış!</td></tr>
                <?php else: ?>
                    <?php foreach ($zeroRegEvents as $z): ?>
                    <tr>
                        <td><strong><?= e((string) $z['title']) ?></strong></td>
                        <td class="small muted"><?= e((string) $z['venue_name']) ?> (<?= e((string) $z['venue_city']) ?>)</td>
                        <td class="small mono"><?= e(formatDateTr((string) $z['starts_at'])) ?></td>
                        <td><a href="event_detail.php?id=<?= (int) $z['event_id'] ?>" class="btn btn-primary btn-sm">İlk Bileti Kes</a></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">3. Henüz Etkinlik Planlanmayan Mekanlar (<code>LEFT JOIN ... IS NULL</code>)</h2>
                <p class="card-subtitle"><code>venues v LEFT JOIN events e ON e.venue_id = v.venue_id WHERE e.event_id IS NULL</code></p>
            </div>
            <span class="badge badge-muted"><?= count($unusedVenues) ?> mekan</span>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Mekan</th>
                        <th scope="col">Şehir</th>
                        <th scope="col" class="num">Maks. Kapasite</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($unusedVenues === []): ?>
                    <tr><td colspan="3" class="empty-state">Tüm mekanlarda en az 1 etkinlik planlı.</td></tr>
                <?php else: ?>
                    <?php foreach ($unusedVenues as $uv): ?>
                    <tr>
                        <td><strong><?= e((string) $uv['name']) ?></strong></td>
                        <td><?= e((string) $uv['city']) ?></td>
                        <td class="num mono"><?= (int) $uv['max_capacity'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- Report 3: 4-Table INNER JOIN (Bölüm 2.5!) -->
<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">4. Son Bilet &amp; Ödeme Hareketleri (4 Tabloluk <code>INNER JOIN</code>)</h2>
            <p class="card-subtitle"><code>attendees → registrations → payments → events</code> (<code>LIMIT :limit</code> + <code>PDO::PARAM_INT</code>)</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Bilet Kodu</th>
                    <th scope="col">Katılımcı</th>
                    <th scope="col">Etkinlik</th>
                    <th scope="col">Ödeme</th>
                    <th scope="col">Durum</th>
                    <th scope="col">Kayıt Tarihi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fourTableRows as $row): ?>
                <tr>
                    <td class="mono"><strong><?= e((string) $row['ticket_code']) ?></strong></td>
                    <td><?= e((string) $row['attendee_name']) ?></td>
                    <td><a href="event_detail.php?id=<?= (int) $row['event_id'] ?>"><?= e((string) $row['event_title']) ?></a></td>
                    <td class="mono"><?= e(formatTry($row['amount'])) ?> <span class="small muted">(<?= e((string) $row['payment_method']) ?>)</span></td>
                    <td>
                        <span class="badge <?= $row['reg_status'] === 'CONFIRMED' ? 'badge-open' : 'badge-muted' ?>">
                            <?= e((string) $row['reg_status']) ?> / <?= e((string) $row['payment_status']) ?>
                        </span>
                    </td>
                    <td class="small mono muted"><?= e(formatDateTr((string) $row['registered_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Sunum İçin Ham SQL Önizlemesi</h2>
            <p class="card-subtitle">Bu sayfada çalışan gerçek <code>GROUP BY / HAVING</code> ve <code>LEFT JOIN IS NULL</code> sorguları</p>
        </div>
    </div>
    <div class="grid-2">
        <div class="code-block">-- 1) GROUP BY + HAVING (Gelir ve Doluluk)
SELECT e.event_id, e.title,
       COUNT(r.registration_id) AS confirmed_count,
       ROUND((COUNT(r.registration_id) / e.capacity) * 100, 1) AS occupancy_pct,
       COALESCE(SUM(p.amount), 0) AS total_revenue
FROM events AS e
INNER JOIN venues AS v ON v.venue_id = e.venue_id
INNER JOIN registrations AS r ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
INNER JOIN payments AS p ON p.registration_id = r.registration_id AND p.payment_status = 'PAID'
GROUP BY e.event_id, e.title, e.capacity
HAVING total_revenue &gt;= :min_revenue
   AND confirmed_count &gt;= :min_attendees
   AND occupancy_pct &gt;= :min_occupancy
ORDER BY total_revenue DESC, e.event_id ASC;</div>
        <div class="code-block">-- 2) LEFT JOIN ... IS NULL (Hiç Kayıt Almayan Etkinlikler)
SELECT e.event_id, e.title, v.name AS venue_name, e.starts_at
FROM events AS e
INNER JOIN venues AS v ON v.venue_id = e.venue_id
LEFT JOIN registrations AS r
    ON r.event_id = e.event_id AND r.status = 'CONFIRMED'
WHERE r.registration_id IS NULL
ORDER BY e.starts_at ASC, e.event_id ASC;</div>
    </div>
</section>

<script>
(function () {
    const ctx = document.getElementById('revenueChart');
    if (!ctx || typeof Chart === 'undefined') return;
    const labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
    const revenue = <?= json_encode($chartRevenue) ?>;
    const occupancy = <?= json_encode($chartOccupancy) ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    type: 'bar',
                    label: 'Toplam Gelir (TL)',
                    data: revenue,
                    backgroundColor: 'rgba(99, 102, 241, 0.78)',
                    borderRadius: 6,
                    yAxisID: 'y'
                },
                {
                    type: 'line',
                    label: 'Doluluk (%)',
                    data: occupancy,
                    borderColor: '#10b981',
                    backgroundColor: 'rgba(16, 185, 129, 0.2)',
                    tension: 0.3,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: '#94a3b8' } } },
            scales: {
                x: { ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.08)' } },
                y: { position: 'left', ticks: { color: '#94a3b8' }, grid: { color: 'rgba(148,163,184,0.08)' } },
                y1: { position: 'right', min: 0, max: 100, ticks: { color: '#10b981' }, grid: { drawOnChartArea: false } }
            }
        }
    });
})();
</script>

<?php endif; ?>
<?php require __DIR__ . '/../views/layout/footer.php'; ?>
