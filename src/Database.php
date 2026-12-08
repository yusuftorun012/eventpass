<?php
declare(strict_types=1);

/**
 * Bölüm 7: PDO Bağlantı Katmanı.
 * Hata kipi EXCEPTION, varsayılan fetch ASSOC, yerel prepared statements açık.
 */
final class Database
{
    public static function createPdo(): PDO
    {
        $config = require __DIR__ . '/../config/database.php';

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['dbname'],
            $config['charset']
        );

        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
