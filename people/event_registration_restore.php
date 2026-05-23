<?php
/**
 * One-time restore: create b4b_event_registrations rows from member_registered_id list (e.g. from screenshots).
 * Target event is fixed below; skips members who already have any registration row for that event.
 */
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}
require __DIR__ . '/members_db.php';

/** Event to restore registrations for */
const RESTORE_EVENT_ID = 22;

/** Member card IDs captured from the May 2026 screenshot (add more via the form). */
const SNAPSHOT_REGISTERED_IDS = [
    'B4BC-00631',
    'B4BC-00253',
    'B4BC-00221',
    'B4BC-00224',
    'B4BC-00473',
    'B4BC-00550',
    'B4BC-00388',
    'B4BC-00326',
    'B4BC-00401',
    'B4BC-00501',
    'B4BC-00298',
    'B4BC-00407',
];

function ensure_restore_log_table(mysqli $mysqli): void
{
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_event_registration_restore_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            event_id INT(11) NOT NULL,
            member_registered_id VARCHAR(32) NOT NULL,
            member_id INT(11) DEFAULT NULL,
            phone_number VARCHAR(64) DEFAULT NULL,
            member_name VARCHAR(255) DEFAULT NULL,
            action VARCHAR(32) NOT NULL,
            detail VARCHAR(512) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_event_created (event_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function normalize_registered_id(string $raw): ?string
{
    $s = strtoupper(trim($raw));
    if ($s === '') {
        return null;
    }
    if (preg_match('/^B4BC-(\d{1,5})$/', $s, $m)) {
        return 'B4BC-' . str_pad($m[1], 5, '0', STR_PAD_LEFT);
    }
    return null;
}

function parse_id_lines(string $blob): array
{
    $out = [];
    foreach (preg_split('/\R/', $blob) as $line) {
        $n = normalize_registered_id($line);
        if ($n !== null) {
            $out[$n] = true;
        }
    }
    return array_keys($out);
}

function log_restore_row(
    mysqli $mysqli,
    int $eventId,
    string $registeredId,
    ?int $memberId,
    ?string $phone,
    ?string $memberName,
    string $action,
    ?string $detail
): void {
    $st = $mysqli->prepare("
        INSERT INTO b4b_event_registration_restore_log
            (event_id, member_registered_id, member_id, phone_number, member_name, action, detail)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$st) {
        return;
    }
    $mid = $memberId;
    $ph = $phone;
    $nm = $memberName;
    $dt = $detail;
    $st->bind_param(
        'isissss',
        $eventId,
        $registeredId,
        $mid,
        $ph,
        $nm,
        $action,
        $dt
    );
    $st->execute();
    $st->close();
}

ensure_restore_log_table($mysqli);

$message = '';
$summary = null;

$event_name = '';
$ev_stmt = $mysqli->prepare('SELECT event_name FROM b4b_events WHERE event_id = ?');
if ($ev_stmt) {
    $eid = RESTORE_EVENT_ID;
    $ev_stmt->bind_param('i', $eid);
    $ev_stmt->execute();
    $ev_stmt->bind_result($event_name);
    $ev_stmt->fetch();
    $ev_stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_restore'])) {
    $extra = isset($_POST['extra_ids']) ? (string) $_POST['extra_ids'] : '';
    $ids = array_merge(SNAPSHOT_REGISTERED_IDS, parse_id_lines($extra));
    $ids = array_unique($ids);
    sort($ids);

    $inserted = 0;
    $skipped = 0;
    $not_found = 0;
    $errors = 0;

    $lookup = $mysqli->prepare('
        SELECT member_id, member_name, phone_number
        FROM b4b_members
        WHERE member_registered_id = ?
        LIMIT 1
    ');
    $check_reg = $mysqli->prepare('
        SELECT registration_id FROM b4b_event_registrations
        WHERE event_id = ? AND member_id = ?
        LIMIT 1
    ');
    $ins_reg = $mysqli->prepare('
        INSERT INTO b4b_event_registrations (event_id, member_id, registration_status, role)
        VALUES (?, ?, \'registered\', \'member\')
    ');

    $eventId = RESTORE_EVENT_ID;

    foreach ($ids as $regId) {
        if (!$lookup || !$check_reg || !$ins_reg) {
            log_restore_row($mysqli, $eventId, $regId, null, null, null, 'error', 'Statement prepare failed: ' . $mysqli->error);
            $errors++;
            continue;
        }

        $lookup->bind_param('s', $regId);
        $lookup->execute();
        $res = $lookup->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row) {
            log_restore_row($mysqli, $eventId, $regId, null, null, null, 'not_found', 'No member with this member_registered_id');
            $not_found++;
            continue;
        }

        $memberId = (int) $row['member_id'];
        $phone = $row['phone_number'] ?? null;
        $mname = $row['member_name'] ?? null;

        $check_reg->bind_param('ii', $eventId, $memberId);
        $check_reg->execute();
        $cr = $check_reg->get_result();
        $existing = $cr ? $cr->fetch_assoc() : null;
        if ($existing) {
            log_restore_row($mysqli, $eventId, $regId, $memberId, $phone, $mname, 'skipped_exists', null);
            $skipped++;
            continue;
        }

        $ins_reg->bind_param('ii', $eventId, $memberId);
        if ($ins_reg->execute()) {
            log_restore_row($mysqli, $eventId, $regId, $memberId, $phone, $mname, 'inserted', null);
            $inserted++;
        } else {
            log_restore_row($mysqli, $eventId, $regId, $memberId, $phone, $mname, 'error', $ins_reg->error);
            $errors++;
        }
    }

    if ($lookup) {
        $lookup->close();
    }
    if ($check_reg) {
        $check_reg->close();
    }
    if ($ins_reg) {
        $ins_reg->close();
    }

    $summary = compact('inserted', 'skipped', 'not_found', 'errors');
    $message = 'Restore run finished.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Restore event registrations</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="events_list.php">Events</a>
            <a class="nav-link text-white-50" href="event_registration_restore_log.php">Restore log</a>
        </div>
    </div>
</nav>

<div class="container px-3 pb-5" style="max-width: 52rem;">
    <h1 class="fs-4 fw-semibold mb-2">Restore event registrations</h1>
    <p class="text-muted small mb-4">
        Creates registrations for <strong>event_id <?= (int) RESTORE_EVENT_ID ?></strong>
        <?php if ($event_name !== ''): ?>
            (<span class="text-body"><?= htmlspecialchars($event_name) ?></span>)
        <?php endif; ?>
        using member card IDs (<code>B4BC-#####</code>). Existing rows for the same event and member are left unchanged.
    </p>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($summary !== null): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header">Last run</div>
            <div class="card-body">
                <ul class="mb-0">
                    <li><strong><?= (int) $summary['inserted'] ?></strong> inserted</li>
                    <li><strong><?= (int) $summary['skipped'] ?></strong> skipped (already registered)</li>
                    <li><strong><?= (int) $summary['not_found'] ?></strong> card ID not in members table</li>
                    <li><strong><?= (int) $summary['errors'] ?></strong> errors</li>
                </ul>
                <p class="small text-muted mt-3 mb-0">
                    See <a href="event_registration_restore_log.php">restore log</a> for member_id and phone per row.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header">Run restore</div>
        <div class="card-body">
            <p class="small text-muted">
                The following <?= count(SNAPSHOT_REGISTERED_IDS) ?> IDs from your screenshot are included automatically on the server.
                Upload images and click <strong>Extract B4BC IDs from images</strong>, or type one <code>B4BC-#####</code> per line.
                Then click <strong>Register missing members</strong>.
            </p>
            <form method="post" action="" id="restore_form">
                <input type="hidden" name="run_restore" value="1">
                <div class="mb-3">
                    <label class="form-label" for="restore_images">Upload screenshots (optional)</label>
                    <input type="file" id="restore_images" class="form-control" accept="image/*" multiple>
                    <div class="form-text">
                        Images are read in your browser (first run may download a small OCR library). Supported: JPG, PNG, WebP, GIF, etc.
                        If you choose images and click <strong>Register missing members</strong>, IDs are extracted first, then the form is submitted.
                    </div>
                    <button type="button" id="btn_extract_ocr" class="btn btn-outline-primary btn-sm mt-2">
                        Extract B4BC IDs from images
                    </button>
                    <div id="ocr_status" class="small mt-2" aria-live="polite"></div>
                    <div id="ocr_preview" class="small font-monospace mt-2 text-success d-none"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="extra_ids">Additional member card IDs</label>
                    <textarea name="extra_ids" id="extra_ids" class="form-control font-monospace" rows="6" placeholder="B4BC-00123&#10;B4BC-00456"></textarea>
                    <div class="form-text">Merged with IDs read from images above, plus the bundled snapshot list on the server.</div>
                </div>
                <button type="submit" id="btn_run_restore" class="btn btn-primary"
                    onclick="return confirm('Create missing registrations for event <?= (int) RESTORE_EVENT_ID ?>?');">
                    Register missing members
                </button>
                <a href="event_registrations.php?event_id=<?= (int) RESTORE_EVENT_ID ?>" class="btn btn-outline-secondary ms-2">Open event registrations</a>
            </form>
        </div>
    </div>

    <details class="mt-4">
        <summary class="text-muted small">Bundled snapshot IDs</summary>
        <pre class="small bg-white border rounded p-3 mt-2 mb-0"><?= htmlspecialchars(implode("\n", SNAPSHOT_REGISTERED_IDS)) ?></pre>
    </details>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@4.1.1/dist/tesseract.min.js"></script>
<script>
(function () {
    var fileInput = document.getElementById('restore_images');
    var btnExtract = document.getElementById('btn_extract_ocr');
    var statusEl = document.getElementById('ocr_status');
    var previewEl = document.getElementById('ocr_preview');
    var extraTa = document.getElementById('extra_ids');
    var btnRun = document.getElementById('btn_run_restore');
    var form = document.getElementById('restore_form');

    function normalizeId(str) {
        var s = String(str).trim().toUpperCase().replace(/\s+/g, '');
        var m = s.match(/^B4BC-(\d{1,5})$/);
        if (!m) return null;
        return 'B4BC-' + m[1].padStart(5, '0');
    }

    function extractIdsFromText(text) {
        var found = {};
        var re = /B4BC[\s\-]*(\d{1,5})/gi;
        var match;
        while ((match = re.exec(text)) !== null) {
            var n = normalizeId('B4BC-' + match[1]);
            if (n) found[n] = true;
        }
        return Object.keys(found).sort();
    }

    function mergeIntoTextarea(ids) {
        var existing = extraTa.value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
        var set = {};
        existing.forEach(function (x) { set[x.toUpperCase()] = true; });
        ids.forEach(function (id) { set[id] = true; });
        var merged = Object.keys(set).sort();
        extraTa.value = merged.join('\n');
        previewEl.textContent = 'Merged ' + ids.length + ' ID(s) from images: ' + ids.join(', ') + '.';
        previewEl.classList.remove('d-none');
    }

    function setBusy(busy) {
        btnExtract.disabled = busy;
        btnRun.disabled = busy;
        fileInput.disabled = busy;
    }

    function recognizeOne(file, index, total, intoMap, onTick) {
        var num = index + 1;
        statusEl.innerHTML = 'Reading image ' + num + ' of ' + total + '…';
        return Tesseract.recognize(file, 'eng', {
            logger: function (m) {
                if (m.status === 'recognizing text' && m.progress != null && onTick) {
                    var pct = Math.round(m.progress * 100);
                    onTick('Reading image ' + num + ' of ' + total + '… ' + pct + '%');
                }
            }
        }).then(function (result) {
            var text = result && result.data ? result.data.text : '';
            extractIdsFromText(text).forEach(function (id) { intoMap[id] = true; });
        });
    }

    function runOcrOnFiles(files, onTick) {
        var allFromImages = {};
        var i = 0;
        var total = files.length;

        function next() {
            if (i >= total) {
                return Promise.resolve(Object.keys(allFromImages).sort());
            }
            var file = files[i];
            return recognizeOne(file, i, total, allFromImages, onTick).then(function () {
                i++;
                return next();
            });
        }
        return next();
    }

    btnExtract.addEventListener('click', function () {
        var files = fileInput.files;
        if (!files || !files.length) {
            statusEl.innerHTML = '<span class="text-warning">Choose one or more images first.</span>';
            return;
        }
        if (typeof Tesseract === 'undefined') {
            statusEl.innerHTML = '<span class="text-danger">OCR library failed to load. Check your network and refresh.</span>';
            return;
        }
        previewEl.classList.add('d-none');
        statusEl.innerHTML = '';
        setBusy(true);

        runOcrOnFiles(files, function (msg) { statusEl.innerHTML = msg; }).then(function (list) {
            setBusy(false);
            if (!list.length) {
                statusEl.innerHTML = '<span class="text-warning">No B4BC-##### patterns found. Try clearer photos or paste IDs manually.</span>';
                return;
            }
            mergeIntoTextarea(list);
            statusEl.innerHTML = '<span class="text-success">Done. Found ' + list.length + ' unique card ID(s) across ' + files.length + ' image(s). Review the list below, then click <strong>Register missing members</strong>.</span>';
        }).catch(function (err) {
            setBusy(false);
            statusEl.innerHTML = '<span class="text-danger">OCR error: ' + (err && err.message ? err.message : String(err)) + '</span>';
        });
    });

    form.addEventListener('submit', function (e) {
        var files = fileInput.files;
        if (!files || !files.length) return;
        if (typeof Tesseract === 'undefined') {
            statusEl.innerHTML = '<span class="text-danger">OCR library failed to load. Remove images or paste IDs manually.</span>';
            e.preventDefault();
            return;
        }
        e.preventDefault();
        previewEl.classList.add('d-none');
        statusEl.innerHTML = '<span class="text-muted">Reading images, then submitting…</span>';
        setBusy(true);

        runOcrOnFiles(files, function (msg) { statusEl.innerHTML = msg; }).then(function (list) {
            if (list.length) {
                mergeIntoTextarea(list);
            }
            fileInput.value = '';
            setBusy(false);
            statusEl.innerHTML = '';
            form.submit();
        }).catch(function (err) {
            setBusy(false);
            statusEl.innerHTML = '<span class="text-danger">OCR error: ' + (err && err.message ? err.message : String(err)) + '</span>';
        });
    });
})();
</script>
</body>
</html>
