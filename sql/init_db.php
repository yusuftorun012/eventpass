<?php
declare(strict_types=1);

/**
 * CLI Veritabanı Kurulum Betiği (schema.sql + seed.sql + password_hash).
 * Kullanım: C:\xampp\php\php.exe C:\xampp\htdocs\eventpass\sql\init_db.php
 */

$config = require __DIR__ . '/../config/database.php';

$dsn = sprintf(
    'mysql:host=%s;port=%d;charset=%s',
    $config['host'],
    $config['port'],
    $config['charset']
);

$pdo = new PDO($dsn, $config['username'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

if (!function_exists('splitSqlStatements')) {
function splitSqlStatements(string $sql): array
{
    $lines = preg_split("/\r\n|\n|\r/", $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $clean[] = $line;
    }
    $script = implode("\n", $clean);
    $statements = [];
    $buffer = '';
    $inSingle = false;
    $escape = false;
    $len = strlen($script);

    for ($i = 0; $i < $len; $i++) {
        $ch = $script[$i];
        if ($escape) {
            $buffer .= $ch;
            $escape = false;
            continue;
        }
        if ($ch === '\\' && $inSingle) {
            $buffer .= $ch;
            $escape = true;
            continue;
        }
        if ($ch === "'") {
            $inSingle = !$inSingle;
            $buffer .= $ch;
            continue;
        }
        if ($ch === ';' && !$inSingle) {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
            continue;
        }
        $buffer .= $ch;
    }

    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }

    return $statements;
}
}

$schemaSql = file_get_contents(__DIR__ . '/schema.sql');
$seedSql = file_get_contents(__DIR__ . '/seed.sql');

if ($schemaSql === false || $seedSql === false) {
    fwrite(STDERR, "[HATA] schema.sql veya seed.sql okunamadı.\n");
    exit(1);
}

foreach (splitSqlStatements($schemaSql) as $stmt) {
    $pdo->exec($stmt);
}

foreach (splitSqlStatements($seedSql) as $stmt) {
    $pdo->exec($stmt);
}

// Demo hesapları için gerçek bcrypt/default hash (şifre: demo1234)
$hash = password_hash('demo1234', PASSWORD_DEFAULT);
$updateStmt = $pdo->prepare('UPDATE eventpass.attendees SET password_hash = :hash WHERE email LIKE :domain');
$updateStmt->execute([
    ':hash' => $hash,
    ':domain' => '%@eventpass.dev',
]);

echo "[OK] 'eventpass' veritabanı (8 InnoDB tablosu + örnek veriler) başarıyla kuruldu.\n";
