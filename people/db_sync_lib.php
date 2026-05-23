<?php
/**
 * Shared helpers for source → target MySQL table sync.
 */
mysqli_report(MYSQLI_REPORT_OFF);

const DB_SYNC_DEFAULT_CONFIG = __DIR__ . '/db_sync.properties';

function db_sync_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function db_sync_fail(string $message, int $code = 1): void
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "DB sync error: {$message}\n");
        exit($code);
    }
    http_response_code(500);
    echo '<!doctype html><html><head><meta charset="utf-8"><title>DB Sync Error</title></head><body>';
    echo '<h3>DB Sync Error</h3><p>' . db_sync_h($message) . '</p></body></html>';
    exit;
}

function db_sync_read_config(string $file = DB_SYNC_DEFAULT_CONFIG): array
{
    if (!is_file($file)) {
        db_sync_fail("Config file not found: {$file}");
    }
    $cfg = parse_ini_file($file, true, INI_SCANNER_RAW);
    if (!is_array($cfg)) {
        db_sync_fail("Could not parse config file: {$file}");
    }
    return $cfg;
}

function db_sync_cfg(array $cfg, string $section, string $key, string $default = ''): string
{
    if (!isset($cfg[$section]) || !is_array($cfg[$section])) {
        return $default;
    }
    if (!array_key_exists($key, $cfg[$section])) {
        return $default;
    }
    return trim((string) $cfg[$section][$key]);
}

function db_sync_cfg_int(array $cfg, string $section, string $key, int $default): int
{
    $value = db_sync_cfg($cfg, $section, $key, '');
    if ($value === '') {
        return $default;
    }
    return (int) $value;
}

function db_sync_cfg_bool(array $cfg, string $section, string $key, bool $default): bool
{
    $value = strtolower(db_sync_cfg($cfg, $section, $key, ''));
    if ($value === '') {
        return $default;
    }
    return in_array($value, ['1', 'true', 'yes', 'on'], true);
}

function db_sync_open_db(array $cfg, string $section): mysqli
{
    $host = db_sync_cfg($cfg, $section, $section . '.host');
    $port = db_sync_cfg_int($cfg, $section, $section . '.port', 3306);
    $user = db_sync_cfg($cfg, $section, $section . '.user');
    $pass = db_sync_cfg($cfg, $section, $section . '.pass');
    $name = db_sync_cfg($cfg, $section, $section . '.name');

    if ($host === '' || $user === '' || $name === '') {
        db_sync_fail("Missing DB settings under [{$section}] in db_sync.properties");
    }

    $db = @new mysqli($host, $user, $pass, $name, $port);
    if ($db->connect_errno) {
        db_sync_fail("{$section} DB connection failed: " . $db->connect_error);
    }
    $db->set_charset('utf8mb4');
    return $db;
}

function db_sync_qid(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function db_sync_parse_table_list(string $raw): array
{
    $tables = [];
    foreach (preg_split('/\s*,\s*/', $raw) ?: [] as $table) {
        $table = trim($table);
        if ($table === '') {
            continue;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            db_sync_fail('Invalid table name in sync.tables: ' . $table);
        }
        $tables[] = $table;
    }
    return array_values(array_unique($tables));
}

function db_sync_table_exists(mysqli $db, string $table): bool
{
    $stmt = $db->prepare(
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

function db_sync_get_columns(mysqli $db, string $table): array
{
    $sql = 'SHOW COLUMNS FROM ' . db_sync_qid($table);
    $res = $db->query($sql);
    if (!$res) {
        db_sync_fail('Failed reading columns for "' . $table . '": ' . $db->error);
    }
    $columns = [];
    while ($row = $res->fetch_assoc()) {
        $columns[] = (string) $row['Field'];
    }
    $res->free();
    return $columns;
}

function db_sync_get_primary_key(mysqli $db, string $table): array
{
    $sql = 'SHOW KEYS FROM ' . db_sync_qid($table) . " WHERE Key_name = 'PRIMARY'";
    $res = $db->query($sql);
    if (!$res) {
        db_sync_fail('Failed reading primary key for "' . $table . '": ' . $db->error);
    }
    $pk = [];
    while ($row = $res->fetch_assoc()) {
        $pk[(int) $row['Seq_in_index']] = (string) $row['Column_name'];
    }
    $res->free();
    ksort($pk);
    return array_values($pk);
}

/**
 * @return array{rows_read:int,rows_affected:int,errors:array<int,string>}
 */
function db_sync_table(mysqli $sourceDb, mysqli $targetDb, string $table, int $batchSize, bool $dryRun): array
{
    $stats = [
        'rows_read' => 0,
        'rows_affected' => 0,
        'errors' => [],
    ];

    if (!db_sync_table_exists($sourceDb, $table)) {
        $stats['errors'][] = "Source table \"{$table}\" does not exist.";
        return $stats;
    }
    if (!db_sync_table_exists($targetDb, $table)) {
        $stats['errors'][] = "Target table \"{$table}\" does not exist.";
        return $stats;
    }

    $sourceColumns = db_sync_get_columns($sourceDb, $table);
    $targetColumns = db_sync_get_columns($targetDb, $table);
    $pkColumns = db_sync_get_primary_key($sourceDb, $table);
    $targetPkColumns = db_sync_get_primary_key($targetDb, $table);

    if ($pkColumns === []) {
        $stats['errors'][] = "Table \"{$table}\" has no primary key on source.";
        return $stats;
    }
    if ($targetPkColumns !== $pkColumns) {
        $stats['errors'][] = "Primary key mismatch for \"{$table}\" (source: "
            . implode(',', $pkColumns) . ', target: ' . implode(',', $targetPkColumns) . ').';
        return $stats;
    }

    $syncColumns = array_values(array_intersect($sourceColumns, $targetColumns));
    if ($syncColumns === []) {
        $stats['errors'][] = "No shared columns between source and target for \"{$table}\".";
        return $stats;
    }

    foreach ($pkColumns as $pkCol) {
        if (!in_array($pkCol, $syncColumns, true)) {
            $stats['errors'][] = "Primary key column \"{$pkCol}\" missing on target for \"{$table}\".";
            return $stats;
        }
    }

    $updateColumns = array_values(array_filter(
        $syncColumns,
        static fn(string $col): bool => !in_array($col, $pkColumns, true)
    ));

    $columnSql = implode(', ', array_map(static fn(string $c): string => db_sync_qid($c), $syncColumns));
    $selectSql = 'SELECT ' . $columnSql . ' FROM ' . db_sync_qid($table);
    $res = $sourceDb->query($selectSql, MYSQLI_USE_RESULT);
    if (!$res) {
        $stats['errors'][] = 'Failed reading source table "' . $table . '": ' . $sourceDb->error;
        return $stats;
    }

    $batch = [];
    $flushBatch = static function () use (
        &$batch,
        &$stats,
        $targetDb,
        $table,
        $syncColumns,
        $updateColumns,
        $columnSql,
        $dryRun
    ): void {
        if ($batch === []) {
            return;
        }

        if ($dryRun) {
            $stats['rows_read'] += count($batch);
            $batch = [];
            return;
        }

        $placeholders = '(' . implode(', ', array_fill(0, count($syncColumns), '?')) . ')';
        $allPlaceholders = implode(', ', array_fill(0, count($batch), $placeholders));
        $sql = 'INSERT INTO ' . db_sync_qid($table) . " ({$columnSql}) VALUES {$allPlaceholders}";

        if ($updateColumns !== []) {
            $updates = [];
            foreach ($updateColumns as $col) {
                $updates[] = db_sync_qid($col) . ' = VALUES(' . db_sync_qid($col) . ')';
            }
            $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
        }

        $stmt = $targetDb->prepare($sql);
        if (!$stmt) {
            $stats['errors'][] = 'Failed preparing upsert for "' . $table . '": ' . $targetDb->error;
            $batch = [];
            return;
        }

        $types = '';
        $values = [];
        foreach ($batch as $row) {
            foreach ($syncColumns as $col) {
                $values[] = $row[$col];
                $types .= db_sync_bind_type($row[$col]);
            }
        }

        $params = [$types];
        foreach ($values as $idx => $val) {
            $params[] = &$values[$idx];
        }
        call_user_func_array([$stmt, 'bind_param'], $params);

        if (!$stmt->execute()) {
            $stats['errors'][] = 'Upsert failed for "' . $table . '": ' . $stmt->error;
            $stmt->close();
            $batch = [];
            return;
        }

        $stats['rows_affected'] += max(0, $stmt->affected_rows);
        $stmt->close();
        $stats['rows_read'] += count($batch);
        $batch = [];
    };

    while ($row = $res->fetch_assoc()) {
        $batch[] = $row;
        if (count($batch) >= $batchSize) {
            $flushBatch();
            if ($stats['errors'] !== []) {
                break;
            }
        }
    }
    $res->free();

    if ($stats['errors'] === []) {
        $flushBatch();
    }

    return $stats;
}

function db_sync_bind_type($value): string
{
    if (is_int($value)) {
        return 'i';
    }
    if (is_float($value)) {
        return 'd';
    }
    return 's';
}

function db_sync_log(string $logFile, string $message): void
{
    if ($logFile === '') {
        return;
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

/**
 * @param array<string,mixed> $overrides CLI flags: tables, dry_run, batch_size
 * @return array{config_file:string,tables:array<int,string>,batch_size:int,dry_run:bool,log_file:string,results:array<string,array>}
 */
function db_sync_run(array $overrides = []): array
{
    $configFile = (string) ($overrides['config_file'] ?? DB_SYNC_DEFAULT_CONFIG);
    $cfg = db_sync_read_config($configFile);

    $tablesRaw = (string) ($overrides['tables'] ?? db_sync_cfg($cfg, 'sync', 'sync.tables', ''));
    $tables = db_sync_parse_table_list($tablesRaw);
    if ($tables === []) {
        db_sync_fail('No tables configured. Set sync.tables in [sync] section of db_sync.properties.');
    }

    $batchSize = (int) ($overrides['batch_size'] ?? db_sync_cfg_int($cfg, 'sync', 'sync.batch_size', 200));
    if ($batchSize < 1) {
        $batchSize = 200;
    }
    if ($batchSize > 2000) {
        $batchSize = 2000;
    }

    $dryRun = array_key_exists('dry_run', $overrides)
        ? (bool) $overrides['dry_run']
        : db_sync_cfg_bool($cfg, 'sync', 'sync.dry_run', false);

    $logFile = (string) ($overrides['log_file'] ?? db_sync_cfg($cfg, 'sync', 'sync.log_file', __DIR__ . '/db_sync.log'));
    if ($logFile !== '' && !preg_match('#[/\\\\]#', $logFile)) {
        $logFile = __DIR__ . '/' . $logFile;
    }

    $sourceDb = db_sync_open_db($cfg, 'source');
    $targetDb = db_sync_open_db($cfg, 'target');

    $results = [];
    $started = microtime(true);
    db_sync_log($logFile, 'Sync started. tables=' . implode(',', $tables) . ($dryRun ? ' (dry-run)' : ''));

    foreach ($tables as $table) {
        $tableStats = db_sync_table($sourceDb, $targetDb, $table, $batchSize, $dryRun);
        $results[$table] = $tableStats;

        if ($tableStats['errors'] !== []) {
            db_sync_log($logFile, "Table {$table} failed: " . implode(' | ', $tableStats['errors']));
        } else {
            db_sync_log(
                $logFile,
                sprintf(
                    'Table %s: read=%d affected=%d%s',
                    $table,
                    $tableStats['rows_read'],
                    $tableStats['rows_affected'],
                    $dryRun ? ' (dry-run)' : ''
                )
            );
        }
    }

    $sourceDb->close();
    $targetDb->close();

    $elapsed = round(microtime(true) - $started, 2);
    db_sync_log($logFile, "Sync finished in {$elapsed}s");

    return [
        'config_file' => $configFile,
        'tables' => $tables,
        'batch_size' => $batchSize,
        'dry_run' => $dryRun,
        'log_file' => $logFile,
        'elapsed_seconds' => $elapsed,
        'results' => $results,
    ];
}
