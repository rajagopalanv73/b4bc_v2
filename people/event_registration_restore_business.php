<?php
/**
 * One-time restore: create b4b_event_registrations rows by matching business names.
 * Target event is fixed below. Existing rows for the same event/member are skipped.
 */
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}
require __DIR__ . '/members_db.php';

const DEFAULT_RESTORE_EVENT_ID = 23;

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function ensure_restore_business_log_table(mysqli $mysqli): void
{
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_event_registration_restore_business_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            event_id INT(11) NOT NULL,
            search_business_name VARCHAR(255) NOT NULL,
            member_id INT(11) DEFAULT NULL,
            phone_number VARCHAR(64) DEFAULT NULL,
            member_name VARCHAR(255) DEFAULT NULL,
            member_company VARCHAR(255) DEFAULT NULL,
            action VARCHAR(32) NOT NULL,
            detail VARCHAR(512) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_event_created (event_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function normalize_business_name(string $raw): ?string
{
    $s = trim($raw);
    if ($s === '') {
        return null;
    }
    $s = preg_replace('/\s+/u', ' ', $s);
    if ($s === null) {
        return null;
    }
    return trim($s);
}

function parse_business_lines(string $blob): array
{
    $out = [];
    foreach (preg_split('/\R/', $blob) as $line) {
        $n = normalize_business_name($line);
        if ($n === null) {
            continue;
        }
        $key = mb_strtolower($n);
        if (
            str_contains($key, 's.no') ||
            ($key === 'name') ||
            ($key === 'business name') ||
            ($key === 's.no name business name')
        ) {
            continue;
        }
        // Strip leading serial number if present (e.g. "12 Some Text").
        $n = preg_replace('/^\d+\s+/u', '', $n) ?? $n;
        $n = trim($n);
        if ($n === '') {
            continue;
        }
        $key = mb_strtolower($n);
        $out[$key] = $n;
    }
    return array_values($out);
}

function log_restore_business_row(
    mysqli $mysqli,
    int $eventId,
    string $searchBusinessName,
    ?int $memberId,
    ?string $phone,
    ?string $memberName,
    ?string $memberCompany,
    string $action,
    ?string $detail
): void {
    $st = $mysqli->prepare("
        INSERT INTO b4b_event_registration_restore_business_log
            (event_id, search_business_name, member_id, phone_number, member_name, member_company, action, detail)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$st) {
        return;
    }
    $mid = $memberId;
    $ph = $phone;
    $nm = $memberName;
    $mc = $memberCompany;
    $dt = $detail;
    $st->bind_param(
        'isisssss',
        $eventId,
        $searchBusinessName,
        $mid,
        $ph,
        $nm,
        $mc,
        $action,
        $dt
    );
    $st->execute();
    $st->close();
}

ensure_restore_business_log_table($mysqli);

$message = '';
$summary = null;
$event_name = '';
$restore_event_id = isset($_REQUEST['event_id']) ? (int)$_REQUEST['event_id'] : DEFAULT_RESTORE_EVENT_ID;
if ($restore_event_id <= 0) {
    $restore_event_id = DEFAULT_RESTORE_EVENT_ID;
}

$ev_stmt = $mysqli->prepare('SELECT event_name FROM b4b_events WHERE event_id = ?');
if ($ev_stmt) {
    $ev_stmt->bind_param('i', $restore_event_id);
    $ev_stmt->execute();
    $ev_stmt->bind_result($event_name);
    $ev_stmt->fetch();
    $ev_stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_restore'])) {
    $extra = isset($_POST['business_names']) ? (string)$_POST['business_names'] : '';
    $names = parse_business_lines($extra);
    sort($names);

    $inserted = 0;
    $skipped = 0;
    $not_found = 0;
    $errors = 0;
    $duplicate_input = 0;

    $eventId = $restore_event_id;
    $processedMembers = [];

    $lookupExact = $mysqli->prepare("
        SELECT member_id, member_name, phone_number, company
        FROM b4b_members
        WHERE LOWER(TRIM(company)) = LOWER(TRIM(?))
    ");
    $lookupLike = $mysqli->prepare("
        SELECT member_id, member_name, phone_number, company
        FROM b4b_members
        WHERE LOWER(company) LIKE CONCAT('%', LOWER(?), '%')
        ORDER BY member_id ASC
        LIMIT 5
    ");
    $lookupContained = $mysqli->prepare("
        SELECT member_id, member_name, phone_number, company
        FROM b4b_members
        WHERE ? LIKE CONCAT('%', LOWER(company), '%')
        ORDER BY CHAR_LENGTH(company) DESC, member_id ASC
        LIMIT 5
    ");
    $check_reg = $mysqli->prepare('
        SELECT registration_id FROM b4b_event_registrations
        WHERE event_id = ? AND member_id = ?
        LIMIT 1
    ');
    $ins_reg = $mysqli->prepare("
        INSERT INTO b4b_event_registrations (event_id, member_id, registration_status, role)
        VALUES (?, ?, 'registered', 'member')
    ");

    if (!$lookupExact || !$lookupLike || !$lookupContained || !$check_reg || !$ins_reg) {
        $errors++;
        $message = 'Restore setup failed: ' . h($mysqli->error);
    } else {
        foreach ($names as $businessName) {
            $lookupExact->bind_param('s', $businessName);
            $lookupExact->execute();
            $res = $lookupExact->get_result();

            $matches = [];
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $matches[] = $row;
                }
            }

            if (empty($matches)) {
                $lookupLike->bind_param('s', $businessName);
                $lookupLike->execute();
                $resLike = $lookupLike->get_result();
                if ($resLike) {
                    while ($row = $resLike->fetch_assoc()) {
                        $matches[] = $row;
                    }
                }
            }

            if (empty($matches)) {
                $lineLower = mb_strtolower($businessName);
                $lookupContained->bind_param('s', $lineLower);
                $lookupContained->execute();
                $resContained = $lookupContained->get_result();
                if ($resContained) {
                    while ($row = $resContained->fetch_assoc()) {
                        $matches[] = $row;
                    }
                }
            }

            if (empty($matches)) {
                log_restore_business_row($mysqli, $eventId, $businessName, null, null, null, null, 'not_found', 'No member company match');
                $not_found++;
                continue;
            }

            foreach ($matches as $row) {
                $memberId = (int)$row['member_id'];
                $phone = (string)($row['phone_number'] ?? '');
                $mname = (string)($row['member_name'] ?? '');
                $company = (string)($row['company'] ?? '');

                $memberKey = (string)$memberId;
                if (isset($processedMembers[$memberKey])) {
                    $duplicate_input++;
                    log_restore_business_row(
                        $mysqli,
                        $eventId,
                        $businessName,
                        $memberId,
                        $phone,
                        $mname,
                        $company,
                        'skipped_duplicate_input',
                        'Member matched by multiple input business names in this run'
                    );
                    continue;
                }
                $processedMembers[$memberKey] = true;

                $check_reg->bind_param('ii', $eventId, $memberId);
                $check_reg->execute();
                $cr = $check_reg->get_result();
                $existing = $cr ? $cr->fetch_assoc() : null;
                if ($existing) {
                    log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $mname, $company, 'skipped_exists', null);
                    $skipped++;
                    continue;
                }

                $ins_reg->bind_param('ii', $eventId, $memberId);
                if ($ins_reg->execute()) {
                    log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $mname, $company, 'inserted', null);
                    $inserted++;
                } else {
                    log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $mname, $company, 'error', $ins_reg->error);
                    $errors++;
                }
            }
        }

        $summary = compact('inserted', 'skipped', 'not_found', 'errors', 'duplicate_input');
        $message = 'Business-name restore run finished.';
    }

    if ($lookupExact) {
        $lookupExact->close();
    }
    if ($lookupLike) {
        $lookupLike->close();
    }
    if ($lookupContained) {
        $lookupContained->close();
    }
    if ($check_reg) {
        $check_reg->close();
    }
    if ($ins_reg) {
        $ins_reg->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Restore registrations by business name</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="events_list.php">Events</a>
            <a class="nav-link text-white-50" href="event_registration_restore_log.php">ID restore log</a>
            <a class="nav-link text-white-50" href="event_registration_restore_business_log.php">Business restore log</a>
        </div>
    </div>
</nav>

<div class="container px-3 pb-5" style="max-width: 56rem;">
    <h1 class="fs-4 fw-semibold mb-2">Restore registrations by business name</h1>
    <p class="text-muted small mb-4">
        Creates registrations for <strong>event_id <?= (int)$restore_event_id ?></strong>
        <?php if ($event_name !== ''): ?>
            (<span class="text-body"><?= h($event_name) ?></span>)
        <?php endif; ?>.
        Uses business names (company) from OCR, CSV, or paste input. It trims/de-duplicates lines and registers matching members.
    </p>

    <?php if ($message): ?>
        <div class="alert alert-success"><?= h($message) ?></div>
    <?php endif; ?>

    <?php if ($summary !== null): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-header">Last run</div>
            <div class="card-body">
                <ul class="mb-0">
                    <li><strong><?= (int)$summary['inserted'] ?></strong> inserted</li>
                    <li><strong><?= (int)$summary['skipped'] ?></strong> skipped (already registered)</li>
                    <li><strong><?= (int)$summary['not_found'] ?></strong> business names with no match</li>
                    <li><strong><?= (int)$summary['duplicate_input'] ?></strong> skipped duplicate member matches in same run</li>
                    <li><strong><?= (int)$summary['errors'] ?></strong> errors</li>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header">Run restore</div>
        <div class="card-body">
            <p class="small text-muted">
                Upload the table image that has columns <code>S.NO</code>, <code>Name</code>, <code>Business Name</code>.
                You can also upload a CSV and extract the <code>Business Name</code> column into the textarea.
            </p>
            <form method="post" action="" id="restore_form">
                <input type="hidden" name="run_restore" value="1">
                <input type="hidden" name="event_id" value="<?= (int)$restore_event_id ?>">
                <div class="mb-3">
                    <label class="form-label" for="restore_images">Upload image(s)</label>
                    <input type="file" id="restore_images" class="form-control" accept="image/*" multiple>
                    <button type="button" id="btn_extract_ocr" class="btn btn-outline-primary btn-sm mt-2">
                        Extract Business Names from images
                    </button>
                    <div id="ocr_status" class="small mt-2" aria-live="polite"></div>
                    <div id="ocr_preview" class="small font-monospace mt-2 text-success d-none"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="restore_csv">Upload CSV</label>
                    <input type="file" id="restore_csv" class="form-control" accept=".csv,text/csv">
                    <button type="button" id="btn_extract_csv" class="btn btn-outline-primary btn-sm mt-2">
                        Extract Business Names from CSV
                    </button>
                    <div id="csv_status" class="small mt-2" aria-live="polite"></div>
                    <div id="csv_preview" class="small font-monospace mt-2 text-success d-none"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="business_names">Business names (one per line)</label>
                    <textarea name="business_names" id="business_names" class="form-control" rows="10" placeholder="NS Technology&#10;Ttj nextgen jewels&#10;Marketing & Advertising Agency"></textarea>
                    <div class="form-text">This list is trimmed and de-duplicated before search.</div>
                </div>
                <button type="submit" id="btn_run_restore" class="btn btn-primary"
                    onclick="return confirm('Create missing registrations for event <?= (int)$restore_event_id ?>?');">
                    Register matching members
                </button>
                <a href="event_registrations.php?event_id=<?= (int)$restore_event_id ?>" class="btn btn-outline-secondary ms-2">Open event registrations</a>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tesseract.js@4.1.1/dist/tesseract.min.js"></script>
<script>
(function () {
    var fileInput = document.getElementById('restore_images');
    var btnExtract = document.getElementById('btn_extract_ocr');
    var csvInput = document.getElementById('restore_csv');
    var btnExtractCsv = document.getElementById('btn_extract_csv');
    var statusEl = document.getElementById('ocr_status');
    var previewEl = document.getElementById('ocr_preview');
    var csvStatusEl = document.getElementById('csv_status');
    var csvPreviewEl = document.getElementById('csv_preview');
    var ta = document.getElementById('business_names');
    var btnRun = document.getElementById('btn_run_restore');
    var form = document.getElementById('restore_form');

    function cleanLine(line) {
        return String(line || '').replace(/\s+/g, ' ').trim();
    }

    function extractBusinessNamesFromText(text) {
        var lines = String(text || '').split(/\r?\n/).map(cleanLine).filter(Boolean);
        var outMap = {};

        lines.forEach(function (line) {
            var lower = line.toLowerCase();
            if (lower.includes('s.no') && lower.includes('name') && lower.includes('business')) return;
            if (lower === 'name' || lower === 'business name') return;

            // Remove leading serial no if present.
            var trimmed = line.replace(/^\d+\s+/, '');

            // Prefer splitting table columns by tabs or 2+ spaces.
            var parts = trimmed.split(/\t+|\s{2,}/).map(cleanLine).filter(Boolean);
            var business = '';
            if (parts.length >= 2) {
                business = parts[parts.length - 1];
            } else {
                // Fallback: keep full row text (minus serial number). Server now does contained-company matching.
                business = trimmed;
            }

            business = cleanLine(business);
            if (!business) return;
            if (business.toLowerCase() === 'business name') return;
            outMap[business.toLowerCase()] = business;
        });

        return Object.keys(outMap).sort().map(function (k) { return outMap[k]; });
    }

    function mergeIntoTextarea(items) {
        var existing = ta.value.split(/\r?\n/).map(cleanLine).filter(Boolean);
        var map = {};
        existing.forEach(function (x) { map[x.toLowerCase()] = x; });
        items.forEach(function (x) { map[x.toLowerCase()] = x; });
        var merged = Object.keys(map).sort().map(function (k) { return map[k]; });
        ta.value = merged.join('\n');
        previewEl.textContent = 'Merged ' + items.length + ' business name(s) from OCR.';
        previewEl.classList.remove('d-none');
    }

    function parseCsvLine(line) {
        var out = [];
        var cur = '';
        var inQuotes = false;
        for (var i = 0; i < line.length; i++) {
            var ch = line[i];
            if (ch === '"') {
                if (inQuotes && line[i + 1] === '"') {
                    cur += '"';
                    i++;
                } else {
                    inQuotes = !inQuotes;
                }
            } else if (ch === ',' && !inQuotes) {
                out.push(cur);
                cur = '';
            } else {
                cur += ch;
            }
        }
        out.push(cur);
        return out.map(cleanLine);
    }

    function extractBusinessNamesFromCsv(text) {
        var rows = String(text || '').split(/\r?\n/).filter(function (x) { return x.trim() !== ''; });
        if (!rows.length) return [];

        var header = parseCsvLine(rows[0]).map(function (x) { return x.toLowerCase(); });
        var idx = header.indexOf('business name');
        if (idx < 0) idx = header.indexOf('business_name');
        if (idx < 0) return [];

        var map = {};
        for (var i = 1; i < rows.length; i++) {
            var cols = parseCsvLine(rows[i]);
            var val = cols[idx] || '';
            var name = cleanLine(val);
            if (!name || name.toLowerCase() === 'business name') continue;
            map[name.toLowerCase()] = name;
        }
        return Object.keys(map).sort().map(function (k) { return map[k]; });
    }

    function setBusy(busy) {
        btnExtract.disabled = busy;
        btnExtractCsv.disabled = busy;
        btnRun.disabled = busy;
        fileInput.disabled = busy;
        csvInput.disabled = busy;
    }

    function recognizeOne(file, index, total, intoMap, onTick) {
        var num = index + 1;
        statusEl.innerHTML = 'Reading image ' + num + ' of ' + total + '...';
        return Tesseract.recognize(file, 'eng', {
            logger: function (m) {
                if (m.status === 'recognizing text' && m.progress != null && onTick) {
                    onTick('Reading image ' + num + ' of ' + total + '... ' + Math.round(m.progress * 100) + '%');
                }
            }
        }).then(function (result) {
            var text = result && result.data ? result.data.text : '';
            extractBusinessNamesFromText(text).forEach(function (name) { intoMap[name.toLowerCase()] = name; });
        });
    }

    function runOcrOnFiles(files, onTick) {
        var allFromImages = {};
        var i = 0;
        var total = files.length;

        function next() {
            if (i >= total) {
                return Promise.resolve(Object.keys(allFromImages).sort().map(function (k) { return allFromImages[k]; }));
            }
            return recognizeOne(files[i], i, total, allFromImages, onTick).then(function () {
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
            statusEl.innerHTML = '<span class="text-danger">OCR library failed to load. Refresh and retry.</span>';
            return;
        }
        previewEl.classList.add('d-none');
        setBusy(true);
        runOcrOnFiles(files, function (msg) { statusEl.innerHTML = msg; }).then(function (list) {
            setBusy(false);
            if (!list.length) {
                statusEl.innerHTML = '<span class="text-warning">No business names were extracted. Try clearer image or type manually.</span>';
                return;
            }
            mergeIntoTextarea(list);
            statusEl.innerHTML = '<span class="text-success">Done. Found ' + list.length + ' business name(s). Review and click Register matching members.</span>';
        }).catch(function (err) {
            setBusy(false);
            statusEl.innerHTML = '<span class="text-danger">OCR error: ' + (err && err.message ? err.message : String(err)) + '</span>';
        });
    });

    btnExtractCsv.addEventListener('click', function () {
        var file = csvInput.files && csvInput.files[0];
        if (!file) {
            csvStatusEl.innerHTML = '<span class="text-warning">Choose a CSV file first.</span>';
            return;
        }
        csvPreviewEl.classList.add('d-none');
        csvStatusEl.innerHTML = '<span class="text-muted">Reading CSV...</span>';
        var reader = new FileReader();
        reader.onload = function () {
            var text = String(reader.result || '');
            var list = extractBusinessNamesFromCsv(text);
            if (!list.length) {
                csvStatusEl.innerHTML = '<span class="text-warning">Could not find a Business Name column or rows.</span>';
                return;
            }
            mergeIntoTextarea(list);
            csvPreviewEl.textContent = 'Merged ' + list.length + ' business name(s) from CSV.';
            csvPreviewEl.classList.remove('d-none');
            csvStatusEl.innerHTML = '<span class="text-success">CSV extracted successfully.</span>';
        };
        reader.onerror = function () {
            csvStatusEl.innerHTML = '<span class="text-danger">Failed to read CSV file.</span>';
        };
        reader.readAsText(file);
    });

    form.addEventListener('submit', function (e) {
        var files = fileInput.files;
        if (!files || !files.length) return;
        if (typeof Tesseract === 'undefined') return;
        e.preventDefault();
        previewEl.classList.add('d-none');
        setBusy(true);
        statusEl.innerHTML = '<span class="text-muted">Reading images, then submitting...</span>';
        runOcrOnFiles(files, function (msg) { statusEl.innerHTML = msg; }).then(function (list) {
            if (list.length) mergeIntoTextarea(list);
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
