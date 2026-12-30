<?php
/**
 * Crea las tablas que falten según database/schema.sql, agrega columnas e índices nuevos a
 * tablas ya existentes y completa los datos que hagan falta (no borra datos existentes).
 *
 *   C:\xampp\php\php.exe install\migrate.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (db_is_pgsql()) {
    db()->exec(file_get_contents(APP_ROOT . '/database/schema_pgsql.sql'));
    echo "Esquema actualizado.\n";
    exit;
}

$sql = file_get_contents(APP_ROOT . '/database/schema.sql');
$sql = preg_replace('/--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    db()->exec($statement);
}

// Columnas agregadas después de crear la tabla: [tabla => [columna => definición]]
$columns = [
    'futures_trades' => [
        'entry_price' => 'DECIMAL(20,8) NULL AFTER leverage',
        'stop_loss'   => 'DECIMAL(20,8) NULL AFTER entry_price',
        'account_id'  => 'INT UNSIGNED NULL AFTER user_id',
        'setup'       => 'VARCHAR(20) NULL AFTER broken_rules',
        'setups'      => 'JSON NULL AFTER setup',
        'charts'      => 'JSON NULL AFTER notes',
    ],
    'futures_plans' => [
        'account_id'  => 'INT UNSIGNED NULL AFTER user_id',
    ],
    'futures_setups' => [
        'sort_order'  => 'INT NOT NULL DEFAULT 0 AFTER active',
    ],
];
$check = db()->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
foreach ($columns as $table => $defs) {
    foreach ($defs as $col => $def) {
        $check->execute([$table, $col]);
        if (!$check->fetchColumn()) {
            db()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $def");
            echo "Columna agregada: $table.$col\n";
        }
    }
}

// Índices agregados después: [tabla => [índice => columnas]]
$indexes = [
    'futures_plans'  => ['idx_fp_account' => 'account_id, valid_from'],
    'futures_trades' => ['idx_ft_account_time' => 'account_id, traded_at'],
];
$checkIdx = db()->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
foreach ($indexes as $table => $defs) {
    foreach ($defs as $idx => $cols) {
        $checkIdx->execute([$table, $idx]);
        if (!$checkIdx->fetchColumn()) {
            db()->exec("ALTER TABLE `$table` ADD KEY `$idx` ($cols)");
            echo "Índice agregado: $table.$idx\n";
        }
    }
}

// Bitácoras: los planes y operaciones de antes de tener varias bitácoras pasan a una llamada "Mi cuenta".
$users = db()->query('SELECT DISTINCT user_id FROM futures_plans WHERE account_id IS NULL
                      UNION SELECT DISTINCT user_id FROM futures_trades WHERE account_id IS NULL')->fetchAll(PDO::FETCH_COLUMN);
foreach ($users as $uid) {
    db()->prepare('INSERT INTO futures_accounts (user_id, name) VALUES (?, ?)')->execute([$uid, 'Mi cuenta']);
    $acc = (int) db()->lastInsertId();
    db()->prepare('UPDATE futures_plans SET account_id = ? WHERE user_id = ? AND account_id IS NULL')->execute([$acc, $uid]);
    db()->prepare('UPDATE futures_trades SET account_id = ? WHERE user_id = ? AND account_id IS NULL')->execute([$acc, $uid]);
    echo "Bitácora \"Mi cuenta\" creada para el usuario $uid\n";
}

echo "Esquema actualizado.\n";
