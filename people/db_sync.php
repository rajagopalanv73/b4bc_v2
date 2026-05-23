<?php
/**
 * Sync tables from source DB to target DB (upsert by primary key).
 *
 * Config: people/db_sync.properties
 * CLI:    php db_sync.php
 *         php db_sync.php --tables=b4b_members,b4b_events --dry-run
 * Web:    open db_sync.php while logged in
 */
require __DIR__ . '/db_sync_lib.php';

$isCli = PHP_SAPI === 'cli';
$overrides = [];

if ($isCli) {
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--dry-run' || $arg === '-n') {
            $overrides['dry_run'] = true;
            continue;
        }
        if (str_starts_with($arg, '--tables=')) {
            $overrides['tables'] = substr($arg, 9);
            continue;
        }
        if (str_starts_with($arg, '--batch-size=')) {
            $overrides['batch_size'] = (int) substr($arg, 13);
            continue;
        }
        if (str_starts_with($arg, '--config=')) {
            $overrides['config_file'] = substr($arg, 9);
            continue;
        }
        if ($arg === '--help' || $arg === '-h') {
            echo "Usage: php db_sync.php [--tables=a,b] [--batch-size=200] [--dry-run] [--config=path]\n";
            exit(0);
        }
    }

    $run = db_sync_run($overrides);
    echo "DB sync complete ({$run['elapsed_seconds']}s)\n";
    echo "Config: {$run['config_file']}\n";
    echo 'Dry run: ' . ($run['dry_run'] ? 'yes' : 'no') . "\n";
    if ($run['log_file'] !== '') {
        echo "Log: {$run['log_file']}\n";
    }
    foreach ($run['results'] as $table => $stats) {
        if ($stats['errors'] !== []) {
            echo "[{$table}] ERROR: " . implode(' ', $stats['errors']) . "\n";
            continue;
        }
        echo "[{$table}] read={$stats['rows_read']} affected={$stats['rows_affected']}\n";
    }
    exit(0);
}

session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

$runOnPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if ($runOnPost) {
    $tables = trim((string) ($_POST['tables'] ?? ''));
    if ($tables !== '') {
        $overrides['tables'] = $tables;
    }
    $overrides['dry_run'] = !empty($_POST['dry_run']);
    $batchSize = (int) ($_POST['batch_size'] ?? 0);
    if ($batchSize > 0) {
        $overrides['batch_size'] = $batchSize;
    }
    $run = db_sync_run($overrides);
} else {
    $cfg = db_sync_read_config();
    $run = null;
    $defaultTables = db_sync_cfg($cfg, 'sync', 'sync.tables', '');
    $defaultBatch = db_sync_cfg_int($cfg, 'sync', 'sync.batch_size', 200);
    $defaultDryRun = db_sync_cfg_bool($cfg, 'sync', 'sync.dry_run', false);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Database Sync</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="dashboard.php">B4BC</a>
        <a href="dashboard.php" class="btn btn-outline-light btn-sm">← Dashboard</a>
    </div>
</nav>

<div class="container pb-5">
    <h1 class="h3 mb-3">Database Sync</h1>
    <p class="text-muted">
        Copies rows from the <strong>source</strong> database into the <strong>target</strong> database.
        Existing rows are updated when the primary key matches (<code>INSERT ... ON DUPLICATE KEY UPDATE</code>).
    </p>

    <div class="card mb-4">
        <div class="card-body">
            <form method="post" class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="tables">Tables (comma-separated)</label>
                    <input type="text" class="form-control" id="tables" name="tables" required
                           value="<?= db_sync_h($runOnPost ? (string) ($_POST['tables'] ?? '') : ($defaultTables ?? '')) ?>"
                           placeholder="b4b_members,b4b_events">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="batch_size">Batch size</label>
                    <input type="number" class="form-control" id="batch_size" name="batch_size" min="1" max="2000"
                           value="<?= (int) ($runOnPost ? ($_POST['batch_size'] ?? 200) : ($defaultBatch ?? 200)) ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="dry_run" name="dry_run" value="1"
                            <?= ($runOnPost ? !empty($_POST['dry_run']) : ($defaultDryRun ?? false)) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="dry_run">Dry run (count only, no writes)</label>
                    </div>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Run Sync</button>
                </div>
            </form>
            <p class="small text-muted mt-3 mb-0">
                Connection settings: <code><?= db_sync_h(DB_SYNC_DEFAULT_CONFIG) ?></code>
            </p>
        </div>
    </div>

    <?php if ($runOnPost && $run !== null): ?>
        <div class="alert alert-info">
            Finished in <?= db_sync_h((string) $run['elapsed_seconds']) ?>s.
            <?php if ($run['log_file'] !== ''): ?>
                Log: <code><?= db_sync_h($run['log_file']) ?></code>
            <?php endif; ?>
            <?= $run['dry_run'] ? '<br><strong>Dry run</strong> — no data was written.' : '' ?>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-striped bg-white">
                <thead>
                <tr>
                    <th>Table</th>
                    <th>Rows read</th>
                    <th>Rows affected</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($run['results'] as $table => $stats): ?>
                    <tr>
                        <td><code><?= db_sync_h($table) ?></code></td>
                        <td><?= (int) $stats['rows_read'] ?></td>
                        <td><?= (int) $stats['rows_affected'] ?></td>
                        <td>
                            <?php if ($stats['errors'] !== []): ?>
                                <span class="text-danger"><?= db_sync_h(implode(' ', $stats['errors'])) ?></span>
                            <?php else: ?>
                                <span class="text-success">OK</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="card mt-4">
        <div class="card-header">Cron / CLI</div>
        <div class="card-body small font-monospace">
            php <?= db_sync_h(__DIR__ . DIRECTORY_SEPARATOR . 'db_sync.php') ?><br>
            php db_sync.php --tables=b4b_members --dry-run
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
