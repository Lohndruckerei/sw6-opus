<?php

declare(strict_types=1);

// Für wttest.sh: lädt die Klassen von Opus aus dem Worktree statt aus dem Hauptordner (OPUS_PLUGIN_DIR).
(function (): void {
    $loader = require '/var/www/html/vendor/autoload.php';
    $src = getenv('OPUS_PLUGIN_DIR') . '/src';
    (function () use ($src): void {
        $this->classMap = array_filter($this->classMap, static fn (string $class) => !str_starts_with($class, 'Lohndruckerei\\Opus\\'), \ARRAY_FILTER_USE_KEY);
        $this->setPsr4('Lohndruckerei\\Opus\\', [$src]);
    })->call($loader);
})();

/** Migrationen des Worktrees, die in der Testdatenbank noch fehlen (nur update, nie updateDestructive) */
function opus_wt_migrate(): void
{
    $conn = Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['mysql' => 'pdo_mysql']))->parse((string) getenv('DATABASE_URL')));
    if (!str_ends_with((string) $conn->fetchOne('SELECT DATABASE()'), '_test')) {
        exit(9);
    }
    foreach (glob(getenv('OPUS_PLUGIN_DIR') . '/src/Migration/Migration*.php') ?: [] as $file) {
        $class = 'Lohndruckerei\\Opus\\Migration\\' . basename($file, '.php');
        if ($conn->fetchOne('SELECT 1 FROM migration WHERE class = ? AND `update` IS NOT NULL', [$class]) === false) {
            echo 'Migration ' . basename($file, '.php') . PHP_EOL;
            (new $class())->update($conn);
        }
    }
}

/** Alle Aufträge und Sammelformen der Testdatenbank löschen, jede Bestellposition viermal (genug Positionen ohne Auftrag) */
function opus_wt_empty(): void
{
    $conn = Doctrine\DBAL\DriverManager::getConnection((new Doctrine\DBAL\Tools\DsnParser(['mysql' => 'pdo_mysql']))->parse((string) getenv('DATABASE_URL')));
    if (!str_ends_with((string) $conn->fetchOne('SELECT DATABASE()'), '_test')) {
        exit(9);
    }
    foreach (['ld_opus_gang_job', 'ld_opus_gang', 'ld_opus_job'] as $table) {
        $conn->executeStatement('DELETE FROM ' . $table);
    }
    $columns = $conn->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_line_item'
        AND EXTRA NOT LIKE '%GENERATED%' AND EXTRA NOT LIKE '%auto_increment%'");
    $ids = $conn->fetchAllAssociative("SELECT id, version_id FROM order_line_item WHERE type = 'product' AND parent_id IS NULL AND version_id = order_version_id");
    foreach ([100, 200, 300] as $offset) {
        $select = implode(', ', array_map(static fn (string $c) => match ($c) { 'id' => ':new', 'position' => '`position` + ' . $offset, default => '`' . $c . '`' }, $columns));
        foreach ($ids as $row) {
            $conn->executeStatement('INSERT INTO order_line_item (`' . implode('`, `', $columns) . '`) SELECT ' . $select . ' FROM order_line_item WHERE id = :id AND version_id = :version',
                ['new' => random_bytes(16), 'id' => $row['id'], 'version' => $row['version_id']]);
        }
    }
}
