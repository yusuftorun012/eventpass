<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');

/**
 * Bölüm 3 & 8: HTML çıktı kaçışı (XSS koruması).
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Bölüm 4.6: Session başlatma (HTML çıktısından önce çağrılmalıdır).
 */
function startAppSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

/**
 * Bölüm 8.3: Durum değiştiren POST formları için CSRF token üretimi ve doğrulaması.
 */
function csrfToken(): string
{
    startAppSession();
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $submittedToken): bool
{
    startAppSession();
    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * PRG (Post/Redirect/Get) sonrası tek seferlik bildirim (flash) mesajları.
 */
function setFlash(string $type, string $message): void
{
    startAppSession();
    $_SESSION['flashes'][] = [
        'type' => $type,
        'message' => $message,
    ];
}

/**
 * @return array<int, array{type: string, message: string}>
 */
function consumeFlashes(): array
{
    startAppSession();
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * PRG yönlendirme yardımcısı (HTML çıktısından önce çağrılır).
 */
function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

/**
 * Bölüm 4.6: Cookie'den güvenli tema ve varsayılan limit okuma (allow-list ile).
 */
function getPreferredTheme(): string
{
    $raw = $_COOKIE['eventpass_theme'] ?? 'dark';
    return in_array($raw, ['dark', 'light'], true) ? $raw : 'dark';
}

function getPreferredLimit(): int
{
    $raw = filter_input(INPUT_COOKIE, 'eventpass_limit', FILTER_VALIDATE_INT, [
        'options' => [
            'default' => 20,
            'min_range' => 5,
            'max_range' => 50,
        ],
    ]);
    return is_int($raw) ? $raw : 20;
}

/**
 * Bölüm 4.6: PHP DateTime ile Türkçe tarih biçimlendirme ve diff() ile kalan süre.
 */
function formatDateTr(string $datetimeStr): string
{
    try {
        $dt = new DateTime($datetimeStr);
        return $dt->format('d.m.Y H:i');
    } catch (Exception) {
        return $datetimeStr;
    }
}

function timeUntilEventTr(string $startsAtStr): string
{
    try {
        $now = new DateTime('now');
        $start = new DateTime($startsAtStr);
        $diff = $now->diff($start);

        if ($diff->invert === 1) {
            return 'Başladı / Tamamlandı';
        }
        if ($diff->days >= 1) {
            return sprintf('%d gün %d saat kaldı', $diff->days, $diff->h);
        }
        if ($diff->h >= 1) {
            return sprintf('%d saat %d dk kaldı', $diff->h, $diff->i);
        }
        return sprintf('%d dk kaldı', max(1, $diff->i));
    } catch (Exception) {
        return '-';
    }
}

function formatTry(float|string $amount): string
{
    $val = (float) $amount;
    if ($val <= 0.0) {
        return 'Ücretsiz';
    }
    return number_format($val, 2, ',', '.') . ' TL';
}

/**
 * Bölüm 8.3: Authorization (Yetkilendirme) yardımcıları.
 * Sadece arayüzde butonu gizlemek yetmez; sunucu tarafında her kritik işlemde rol doğrulanır.
 *
 * @param array<string, mixed>|null $user
 */
function isManager(?array $user): bool
{
    if ($user === null) {
        return false;
    }
    return in_array((string) ($user['role'] ?? ''), ['admin', 'organizer'], true);
}

/**
 * @param array<string, mixed>|null $user
 */
function requireManager(?array $user, string $redirectTo = 'index.php'): void
{
    if (!isManager($user)) {
        setFlash('danger', 'Yetkisiz erişim (Authorization): Bu işlem için organizer veya admin rolü gereklidir.');
        redirect($redirectTo);
    }
}
