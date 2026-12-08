<?php
declare(strict_types=1);

/**
 * Bölüm 4.6 & 8.3: Session tabanlı Giriş / Kayıt / Demo Kullanıcı Değiştirme (POST + CSRF + PRG).
 */
require_once __DIR__ . '/../src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Geçersiz CSRF token.');
        redirect('auth.php');
    }

    $action = (string) ($_POST['action'] ?? 'login');

    try {
        if ($action === 'switch') {
            $attendeeId = filter_input(INPUT_POST, 'attendee_id', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            if (is_int($attendeeId)) {
                $user = $eventRepo->findAttendeeById($attendeeId);
                if ($user !== null) {
                    session_regenerate_id(true);
                    $_SESSION['attendee_id'] = (int) $user['attendee_id'];
                    setFlash('info', 'Aktif oturum değiştirildi: ' . (string) $user['full_name']);
                }
            }
            $back = (string) ($_POST['redirect_to'] ?? 'index.php');
            redirect($back !== '' && !str_contains($back, '://') ? $back : 'index.php');
        }

        if ($action === 'register') {
            $newId = $eventRepo->createAttendee(
                (string) ($_POST['full_name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['role'] ?? 'member')
            );
            session_regenerate_id(true);
            $_SESSION['attendee_id'] = $newId;
            setFlash('success', 'Yeni katılımcı hesabı oluşturuldu ve oturum açıldı.');
            redirect('index.php');
        }

        // Giriş işlemi
        $user = $eventRepo->authenticateAttendee(
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['password'] ?? '')
        );
        if ($user === null) {
            setFlash('danger', 'E-posta veya şifre hatalı. (Demo şifresi: demo1234)');
            redirect('auth.php');
        }

        session_regenerate_id(true);
        $_SESSION['attendee_id'] = (int) $user['attendee_id'];
        setFlash('success', 'Hoş geldiniz, ' . (string) $user['full_name'] . '!');
        redirect('index.php');
    } catch (InvalidArgumentException $e) {
        setFlash('danger', $e->getMessage());
        redirect('auth.php');
    } catch (PDOException $e) {
        error_log('Auth PDO error: ' . $e->getMessage());
        setFlash('danger', 'Bu e-posta zaten kayıtlı olabilir veya veritabanı hatası oluştu.');
        redirect('auth.php');
    }
}

$pageTitle = 'Oturum & Katılımcı Yönetimi (Session)';
$activeNav = 'auth';
require __DIR__ . '/../views/layout/header.php';
?>

<div class="alert alert-info">
    Hızlı sunum için sol alttaki menüden tek tıkla kullanıcı değiştirebilir veya aşağıdan gerçek
    <code>password_verify()</code> + <code>session_regenerate_id(true)</code> ile giriş yapabilirsiniz
    (Demo şifresi: <code>demo1234</code>).
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Giriş Yap</h2>
                <p class="card-subtitle">Örnek: <code>admin@eventpass.dev</code> veya <code>mert@eventpass.dev</code></p>
            </div>
        </div>
        <form method="post" action="auth.php" class="stack-md">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="login">
            <div class="form-group">
                <label for="login-email">E-posta</label>
                <input id="login-email" type="email" name="email" required value="admin@eventpass.dev">
            </div>
            <div class="form-group">
                <label for="login-password">Şifre</label>
                <input id="login-password" type="password" name="password" required placeholder="demo1234">
            </div>
            <button type="submit" class="btn btn-primary">Giriş Yap (POST + PRG)</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <div>
                <h2 class="card-title">Yeni Katılımcı Kaydı</h2>
                <p class="card-subtitle">Şifreler PHP <code>password_hash()</code> ile saklanır.</p>
            </div>
        </div>
        <form method="post" action="auth.php" class="stack-md">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="register">
            <div class="form-group">
                <label for="reg-name">Ad Soyad</label>
                <input id="reg-name" type="text" name="full_name" required maxlength="120" placeholder="Örn: Deniz Aydın">
            </div>
            <div class="form-group">
                <label for="reg-email">E-posta</label>
                <input id="reg-email" type="email" name="email" required maxlength="190" placeholder="deniz@eventpass.dev">
            </div>
            <div class="form-group">
                <label for="reg-role">Rol</label>
                <select id="reg-role" name="role">
                    <option value="member">Katılımcı (member)</option>
                    <option value="organizer">Organizatör (organizer)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="reg-pass">Şifre (min 6 karakter)</label>
                <input id="reg-pass" type="password" name="password" required minlength="6">
            </div>
            <button type="submit" class="btn btn-emerald">Kayıt Ol</button>
        </form>
    </section>
</div>

<?php require __DIR__ . '/../views/layout/footer.php'; ?>
