<?php
declare(strict_types=1);
/** @var string $pageTitle */
/** @var string $activeNav */
/** @var string $currentTheme */
/** @var int $preferredLimit */
/** @var array<string, mixed>|null $currentUser */
/** @var array<int, array<string, mixed>> $allAttendees */
$flashes = consumeFlashes();
$currentUri = (string) ($_SERVER['REQUEST_URI'] ?? 'index.php');
?>
<!doctype html>
<html lang="tr" data-theme="<?= e($currentTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — EventPass (PHP 8 + PDO)</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.6/dist/chart.umd.min.js"></script>
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a href="index.php" class="brand">
            <div class="brand-mark">EP</div>
            <div>
                <span class="brand-title">EventPass</span>
                <span class="brand-sub">Saf PHP 8 • PDO • InnoDB</span>
            </div>
        </a>

        <nav aria-label="Ana Menü">
            <div class="nav-section">Uygulama</div>
            <ul class="nav-list">
                <li>
                    <a href="index.php" class="nav-link <?= $activeNav === 'explorer' ? 'active' : '' ?>">
                        ❖ Etkinlik Gezgini (GET)
                    </a>
                </li>
                <?php if (isManager($currentUser)): ?>
                <li>
                    <a href="create_event.php" class="nav-link <?= $activeNav === 'create' ? 'active' : '' ?>">
                        + Yeni Etkinlik (OOP + POST)
                    </a>
                </li>
                <?php endif; ?>
                <li>
                    <a href="reports.php" class="nav-link <?= $activeNav === 'reports' ? 'active' : '' ?>">
                        ◫ SQL Raporları (GROUP BY / LEFT JOIN)
                    </a>
                </li>
                <?php if (isManager($currentUser)): ?>
                <li>
                    <a href="audit.php" class="nav-link <?= $activeNav === 'audit' ? 'active' : '' ?>">
                        ⌘ Audit Logları (Transaction)
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </nav>

        <div class="sidebar-footer">
            <!-- Session Kullanıcı Değiştirici (POST + CSRF + PRG) -->
            <form method="post" action="auth.php" class="panel-mini">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="switch">
                <input type="hidden" name="redirect_to" value="<?= e($currentUri) ?>">
                <label for="session-user-select">Aktif Oturum (Session)</label>
                <select id="session-user-select" name="attendee_id" onchange="this.form.submit()">
                    <?php foreach ($allAttendees as $u): ?>
                        <option value="<?= (int) $u['attendee_id'] ?>"
                            <?= ($currentUser && (int) $u['attendee_id'] === (int) $currentUser['attendee_id']) ? 'selected' : '' ?>>
                            <?= e((string) $u['full_name']) ?> (<?= e((string) $u['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <!-- Cookie Tercihi: Tema + Varsayılan Liste Limiti -->
            <form method="post" action="preferences.php" class="panel-mini stack-sm">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="redirect_to" value="<?= e($currentUri) ?>">
                <label for="cookie-limit">Cookie Tercihi (Limit &amp; Tema)</label>
                <div class="row-gap">
                    <select id="cookie-limit" name="preferred_limit" style="flex: 1;">
                        <?php foreach ([5, 10, 20, 50] as $opt): ?>
                            <option value="<?= $opt ?>" <?= $preferredLimit === $opt ? 'selected' : '' ?>>
                                Limit: <?= $opt ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="theme" value="<?= e($currentTheme) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">Kaydet</button>
                </div>
            </form>

            <a href="auth.php" class="btn btn-secondary btn-sm">Giriş / Kayıt (Session)</a>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="row-gap">
                <div class="topbar-title"><?= e($pageTitle) ?></div>
                <?php if ($currentUser !== null): ?>
                    <span class="badge <?= isManager($currentUser) ? 'badge-workshop' : 'badge-open' ?> mono">
                        Rol: <?= e((string) $currentUser['role']) ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="topbar-actions">
                <?php if (isManager($currentUser)): ?>
                    <a href="create_event.php" class="btn btn-primary btn-sm">+ Etkinlik Oluştur</a>
                <?php endif; ?>

                <!-- Cookie Tema Değiştirici (POST + CSRF + PRG) -->
                <form method="post" action="preferences.php" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="redirect_to" value="<?= e($currentUri) ?>">
                    <input type="hidden" name="preferred_limit" value="<?= (int) $preferredLimit ?>">
                    <input type="hidden" name="theme" value="<?= $currentTheme === 'dark' ? 'light' : 'dark' ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">
                        <?= $currentTheme === 'dark' ? '☀ Açık Tema (Cookie)' : '☾ Koyu Tema (Cookie)' ?>
                    </button>
                </form>
            </div>
        </header>

        <main class="content">
            <?php if ($flashes !== []): ?>
                <div class="flash-stack" role="status">
                    <?php foreach ($flashes as $flash): ?>
                        <div class="alert alert-<?= e((string) $flash['type']) ?>">
                            <?= e((string) $flash['message']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
