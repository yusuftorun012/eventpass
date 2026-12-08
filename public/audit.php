<?php
declare(strict_types=1);

/**
 * InnoDB Transaction Denetim Kayıtları (Sticky GET filtreli).
 */
require_once __DIR__ . '/../src/bootstrap.php';
requireManager($currentUser);

$actionFilter = trim((string) ($_GET['action'] ?? ''));
$data = ['logs' => [], 'actions' => []];
$errorMessage = null;

try {
    $data = $reportRepo->listAuditLogs($actionFilter, 80);
} catch (PDOException $e) {
    error_log('Audit PDO error: ' . $e->getMessage());
    http_response_code(500);
    $errorMessage = 'Denetim kayıtları yüklenemedi.';
}

$pageTitle = 'Audit Logları (InnoDB COMMIT Geçmişi)';
$activeNav = 'audit';
require __DIR__ . '/../views/layout/header.php';
?>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Transaction Denetim Kayıtları</h2>
            <p class="card-subtitle">
                Yalnızca <code>$pdo-&gt;commit()</code> ile tamamlanan atomik işlemler burada görünür; <code>rollBack()</code> olan denemeler veritabanına iz bırakmaz.
            </p>
        </div>
        <?php if ($actionFilter !== ''): ?>
            <a href="audit.php" class="btn btn-secondary btn-sm">Filtreyi Temizle</a>
        <?php endif; ?>
    </div>

    <form method="get" action="audit.php" class="form-grid">
        <div class="form-group">
            <label for="a-action">İşlem Türü (Action)</label>
            <select id="a-action" name="action">
                <option value="">Tümü</option>
                <?php foreach ($data['actions'] as $act): ?>
                    <option value="<?= e($act) ?>" <?= $actionFilter === $act ? 'selected' : '' ?>><?= e($act) ?></option>
                <?php endforeach; ?>
            </select>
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
        <h2 class="card-title">Kayıtlar (<?= count($data['logs']) ?>)</h2>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Tarih</th>
                    <th scope="col">Kullanıcı</th>
                    <th scope="col">İşlem</th>
                    <th scope="col">Varlık</th>
                    <th scope="col">Detay</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($data['logs'] === []): ?>
                <tr><td colspan="6" class="empty-state">Kayıt bulunamadı.</td></tr>
            <?php else: ?>
                <?php foreach ($data['logs'] as $log):
                    $badgeClass = match ((string) $log['action']) {
                        'REGISTER_TICKET' => 'badge-open',
                        'CANCEL_TICKET' => 'badge-soldout',
                        'SYNC_STATUS_CASE' => 'badge-warn',
                        default => 'badge-workshop',
                    };
                ?>
                <tr>
                    <td class="mono muted">#<?= (int) $log['log_id'] ?></td>
                    <td class="small mono muted"><?= e(formatDateTr((string) $log['created_at'])) ?></td>
                    <td><strong><?= e((string) $log['actor_name']) ?></strong></td>
                    <td><span class="badge <?= $badgeClass ?> mono"><?= e((string) $log['action']) ?></span></td>
                    <td class="small mono"><?= e((string) $log['entity_type']) ?> #<?= (int) $log['entity_id'] ?></td>
                    <td class="small"><?= e((string) $log['details']) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../views/layout/footer.php'; ?>
