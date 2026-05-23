<?php
mysqli_report(MYSQLI_REPORT_OFF);

const DB_SYNC_CONFIG_FILE = __DIR__ . '/db_sync.properties';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function fail_page(string $message): void
{
    http_response_code(500);
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Member Sync</title></head><body>';
    echo '<h3>Member Sync Error</h3>';
    echo '<p>' . h($message) . '</p>';
    echo '</body></html>';
    exit;
}

function read_config(string $file): array
{
    if (!is_file($file)) {
        fail_page("Config file not found: {$file}");
    }
    $cfg = parse_ini_file($file, true, INI_SCANNER_RAW);
    if (!is_array($cfg)) {
        fail_page("Could not parse config file: {$file}");
    }
    return $cfg;
}

function cfg(array $cfg, string $section, string $key, string $default = ''): string
{
    if (!isset($cfg[$section]) || !is_array($cfg[$section])) {
        return $default;
    }
    if (!array_key_exists($key, $cfg[$section])) {
        return $default;
    }
    return trim((string)$cfg[$section][$key]);
}

function cfg_int(array $cfg, string $section, string $key, int $default): int
{
    $value = cfg($cfg, $section, $key, '');
    if ($value === '') {
        return $default;
    }
    return (int)$value;
}

function open_db(array $cfg, string $section): mysqli
{
    $host = cfg($cfg, $section, $section . '.host');
    $port = cfg_int($cfg, $section, $section . '.port', 3306);
    $user = cfg($cfg, $section, $section . '.user');
    $pass = cfg($cfg, $section, $section . '.pass');
    $name = cfg($cfg, $section, $section . '.name');

    if ($host === '' || $user === '' || $name === '') {
        fail_page("Missing DB settings under [{$section}] in db_sync.properties");
    }

    $db = @new mysqli($host, $user, $pass, $name, $port);
    if ($db->connect_errno) {
        fail_page("{$section} DB connection failed: " . $db->connect_error);
    }
    $db->set_charset('utf8mb4');
    return $db;
}

function qid(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function meta_key_to_column(string $metaKey): string
{
    $safe = strtolower($metaKey);
    $safe = preg_replace('/[^a-z0-9_]+/', '_', $safe) ?? '';
    $safe = trim($safe, '_');
    if ($safe === '') {
        $safe = 'meta_' . substr(sha1($metaKey), 0, 12);
    } else {
        $safe = 'meta_' . $safe;
    }
    if (strlen($safe) > 58) {
        $safe = substr($safe, 0, 45) . '_' . substr(sha1($metaKey), 0, 12);
    }
    return $safe;
}

function fetch_user_meta_table(mysqli $sourceDb): array
{
    $metaKeys = [];
    $users = [];

    $sql = "
        SELECT
            u.ID AS user_id,
            u.user_login,
            u.user_email,
            u.user_registered,
            um.meta_key,
            um.meta_value
        FROM wp_users u
        LEFT JOIN wp_usermeta um ON um.user_id = u.ID
        ORDER BY u.ID ASC, um.meta_key ASC
    ";
    $st = $sourceDb->prepare($sql);
    if (!$st) {
        fail_page('Failed to prepare wp_users/wp_usermeta query: ' . $sourceDb->error);
    }
    if (!$st->execute()) {
        $st->close();
        fail_page('Failed executing wp_users/wp_usermeta query: ' . $st->error);
    }
    $res = $st->get_result();

    while ($row = $res->fetch_assoc()) {
        $uid = (int)$row['user_id'];
        if (!isset($users[$uid])) {
            $users[$uid] = [
                'user_id' => $uid,
                'user_login' => (string)$row['user_login'],
                'user_email' => (string)$row['user_email'],
                'user_registered' => (string)$row['user_registered'],
                'meta' => [],
            ];
        }

        $metaKey = trim((string)($row['meta_key'] ?? ''));
        if ($metaKey !== '') {
            $metaValue = (string)($row['meta_value'] ?? '');
            $users[$uid]['meta'][$metaKey] = $metaValue;
            $metaKeys[$metaKey] = true;
        }
    }

    $st->close();

    $metaKeyList = array_keys($metaKeys);
    sort($metaKeyList);
    ksort($users);

    return [$metaKeyList, array_values($users)];
}

function ensure_sync_table(mysqli $targetDb, string $tableName, array $metaColumns): array
{
    $columnMap = [];
    $seenColumns = [];
    foreach ($metaColumns as $metaKey) {
        $candidate = meta_key_to_column($metaKey);
        $final = $candidate;
        $i = 2;
        while (isset($seenColumns[$final])) {
            $suffix = '_' . $i;
            $base = $candidate;
            if (strlen($base) + strlen($suffix) > 64) {
                $base = substr($base, 0, 64 - strlen($suffix));
            }
            $final = $base . $suffix;
            $i++;
        }
        $seenColumns[$final] = true;
        $columnMap[$metaKey] = $final;
    }

    $createSql = "
        CREATE TABLE IF NOT EXISTS " . qid($tableName) . " (
            user_id BIGINT NOT NULL,
            user_login VARCHAR(191) DEFAULT NULL,
            user_email VARCHAR(191) DEFAULT NULL,
            user_registered DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ";
    if (!$targetDb->query($createSql)) {
        fail_page('Failed creating wp_sync_table: ' . $targetDb->error);
    }

    $existingCols = [];
    $res = $targetDb->query("SHOW COLUMNS FROM " . qid($tableName));
    if (!$res) {
        fail_page('Failed reading wp_sync_table columns: ' . $targetDb->error);
    }
    while ($row = $res->fetch_assoc()) {
        $existingCols[(string)$row['Field']] = true;
    }
    $res->free();

    if (!isset($existingCols['user_id'])) {
        fail_page('wp_sync_table must contain user_id column.');
    }

    $baseColumns = ['user_id'];
    foreach (['user_login', 'user_email', 'user_registered'] as $baseCol) {
        if (isset($existingCols[$baseCol])) {
            $baseColumns[] = $baseCol;
        }
    }

    $filteredMap = [];
    foreach ($columnMap as $metaKey => $columnName) {
        if (isset($existingCols[$columnName])) {
            $filteredMap[$metaKey] = $columnName;
        }
    }

    return [$filteredMap, $baseColumns];
}

function build_sync_row(array $user, array $columnMap, array $baseColumns): array
{
    $row = ['user_id' => (int)$user['user_id']];
    if (in_array('user_login', $baseColumns, true)) {
        $row['user_login'] = (string)$user['user_login'];
    }
    if (in_array('user_email', $baseColumns, true)) {
        $row['user_email'] = (string)$user['user_email'];
    }
    if (in_array('user_registered', $baseColumns, true)) {
        $row['user_registered'] = (string)$user['user_registered'];
    }
    foreach ($columnMap as $metaKey => $columnName) {
        $row[$columnName] = (string)($user['meta'][$metaKey] ?? '');
    }
    return $row;
}

function fetch_existing_sync_row(mysqli $targetDb, string $tableName, int $userId, array $columns): ?array
{
    $selectCols = implode(', ', array_map(static fn($c) => qid($c), $columns));
    $sql = "SELECT {$selectCols} FROM " . qid($tableName) . " WHERE user_id = ? LIMIT 1";
    $st = $targetDb->prepare($sql);
    if (!$st) {
        fail_page('Failed preparing fetch existing row: ' . $targetDb->error);
    }
    $st->bind_param('i', $userId);
    if (!$st->execute()) {
        $st->close();
        fail_page('Failed executing fetch existing row: ' . $st->error);
    }
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    return $row ?: null;
}

function rows_equal(array $a, array $b, array $columns): bool
{
    foreach ($columns as $col) {
        $av = isset($a[$col]) ? (string)$a[$col] : '';
        $bv = isset($b[$col]) ? (string)$b[$col] : '';
        if ($av !== $bv) {
            return false;
        }
    }
    return true;
}

function insert_sync_row(mysqli $targetDb, string $tableName, array $row): void
{
    $columns = array_keys($row);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $sql = "INSERT INTO " . qid($tableName) . " (" . implode(', ', array_map(static fn($c) => qid($c), $columns)) . ") VALUES ({$placeholders})";
    $st = $targetDb->prepare($sql);
    if (!$st) {
        fail_page('Failed preparing insert into wp_sync_table: ' . $targetDb->error);
    }
    $types = 'i' . str_repeat('s', count($columns) - 1);
    $values = array_values($row);
    $params = [$types];
    foreach ($values as $idx => $val) {
        $params[] = &$values[$idx];
    }
    call_user_func_array([$st, 'bind_param'], $params);
    if (!$st->execute()) {
        $err = $st->error;
        $st->close();
        fail_page('Failed inserting wp_sync_table row: ' . $err);
    }
    $st->close();
}

function update_sync_row(mysqli $targetDb, string $tableName, array $row): void
{
    $columns = array_keys($row);
    $setCols = [];
    foreach ($columns as $col) {
        if ($col === 'user_id') {
            continue;
        }
        $setCols[] = qid($col) . ' = ?';
    }
    if (empty($setCols)) {
        return;
    }
    $sql = "UPDATE " . qid($tableName) . " SET " . implode(', ', $setCols) . ", updated_at = NOW() WHERE user_id = ?";
    $st = $targetDb->prepare($sql);
    if (!$st) {
        fail_page('Failed preparing update wp_sync_table row: ' . $targetDb->error);
    }

    $values = [];
    foreach ($columns as $col) {
        if ($col === 'user_id') {
            continue;
        }
        $values[] = (string)$row[$col];
    }
    $userId = (int)$row['user_id'];
    $values[] = $userId;

    $types = str_repeat('s', count($values) - 1) . 'i';
    $params = [$types];
    foreach ($values as $idx => $val) {
        $params[] = &$values[$idx];
    }
    call_user_func_array([$st, 'bind_param'], $params);
    if (!$st->execute()) {
        $err = $st->error;
        $st->close();
        fail_page('Failed updating wp_sync_table row: ' . $err);
    }
    $st->close();
}

$cfg = read_config(DB_SYNC_CONFIG_FILE);
$sourceDb = open_db($cfg, 'source');
$targetDb = open_db($cfg, 'target');
$syncTableName = 'wp_sync_table';
[$metaColumns, $users] = fetch_user_meta_table($sourceDb);
[$columnMap, $baseColumns] = ensure_sync_table($targetDb, $syncTableName, $metaColumns);

$insertedCount = 0;
$updatedCount = 0;
$unchangedCount = 0;
$syncColumns = array_values(array_unique(array_merge($baseColumns, array_values($columnMap))));
$displayMetaKeys = array_keys($columnMap);

foreach ($users as $user) {
    $syncRow = build_sync_row($user, $columnMap, $baseColumns);
    $existing = fetch_existing_sync_row($targetDb, $syncTableName, (int)$syncRow['user_id'], $syncColumns);

    if ($existing === null) {
        insert_sync_row($targetDb, $syncTableName, $syncRow);
        $insertedCount++;
        continue;
    }

    if (rows_equal($syncRow, $existing, $syncColumns)) {
        $unchangedCount++;
        continue;
    }

    update_sync_row($targetDb, $syncTableName, $syncRow);
    $updatedCount++;
}

$sourceDb->close();
$targetDb->close();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WordPress Users + Meta Viewer</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f3f4f6; margin: 0; padding: 20px; }
        h1 { margin: 0 0 8px; }
        .card { background: #fff; border-radius: 8px; padding: 14px; margin-bottom: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .small { color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; background: #fff; font-size: 12px; }
        th, td { border: 1px solid #ddd; padding: 6px; text-align: left; vertical-align: top; }
        th { background: #f9fafb; position: sticky; top: 0; }
        .wrap { overflow-x: auto; max-height: 75vh; overflow-y: auto; }
    </style>
</head>
<body>
    <div class="card">
        <h1>WordPress Users + Usermeta</h1>
        <div class="small">
            Using config: <code><?php echo h(DB_SYNC_CONFIG_FILE); ?></code><br>
            Joined by: <code>wp_users.ID = wp_usermeta.user_id</code><br>
            Target table: <code><?php echo h($syncTableName); ?></code><br>
            Sync result: inserted=<?php echo (int)$insertedCount; ?>, updated=<?php echo (int)$updatedCount; ?>, unchanged=<?php echo (int)$unchangedCount; ?><br>
            Showing all users, grouped by user_id.
        </div>
    </div>

    <div class="wrap card">
        <table>
            <thead>
                <tr>
                    <?php foreach ($baseColumns as $baseCol): ?>
                        <th><?php echo h($baseCol); ?></th>
                    <?php endforeach; ?>
                    <?php foreach ($displayMetaKeys as $metaKey): ?>
                        <th><?php echo h($metaKey); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="<?php echo count($baseColumns) + count($displayMetaKeys); ?>">No users found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <?php $syncRow = build_sync_row($user, $columnMap, $baseColumns); ?>
                        <tr>
                            <?php foreach ($baseColumns as $baseCol): ?>
                                <td><?php echo h((string)($syncRow[$baseCol] ?? '')); ?></td>
                            <?php endforeach; ?>
                            <?php foreach ($displayMetaKeys as $metaKey): ?>
                                <td><?php echo h((string)($syncRow[$columnMap[$metaKey]] ?? '')); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
