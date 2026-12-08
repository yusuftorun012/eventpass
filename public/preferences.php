<?php
declare(strict_types=1);

/**
 * Bölüm 4.6 & 8.3: Cookie Tercihleri (Tema + Liste Limiti) — HTML çıktısından önce setcookie() + PRG!
 */
require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Güvenlik doğrulaması (CSRF) başarısız oldu.');
    redirect('index.php');
}

$theme = (string) ($_POST['theme'] ?? 'dark');
if (!in_array($theme, ['dark', 'light'], true)) {
    $theme = 'dark';
}

$limit = filter_input(INPUT_POST, 'preferred_limit', FILTER_VALIDATE_INT, [
    'options' => [
        'default' => 20,
        'min_range' => 5,
        'max_range' => 50,
    ],
]);
$limit = is_int($limit) ? $limit : 20;

$cookieOptions = [
    'expires' => time() + (60 * 60 * 24 * 30),
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
];

setcookie('eventpass_theme', $theme, $cookieOptions);
setcookie('eventpass_limit', (string) $limit, $cookieOptions);

setFlash('info', sprintf('Tercihleriniz Cookie olarak kaydedildi (Tema: %s, Limit: %d).', $theme, $limit));

$redirectTo = (string) ($_POST['redirect_to'] ?? 'index.php');
if ($redirectTo === '' || str_contains($redirectTo, '://')) {
    $redirectTo = 'index.php';
}
redirect($redirectTo);
