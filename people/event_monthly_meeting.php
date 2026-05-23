<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/chapter_schema.php';
b4b_chapter_ensure_schema($mysqli);

$username = $_SESSION['b4bc_user'] ?? '';
$parts = explode('_', $username);
$userZone = isset($parts[1]) ? strtoupper($parts[1]) : '';
$isAdmin = ($userZone === 'ADMIN');

$message = '';

// Build month options (current month + next 11)
$monthOptions = [];
$cursor = new DateTimeImmutable('first day of this month');
for ($i = 0; $i < 12; $i++) {
    $y = (int) $cursor->format('Y');
    $m = (int) $cursor->format('n');
    $key = sprintf('%04d-%02d', $y, $m);
    $label = $cursor->format('F Y');
    $monthOptions[$key] = $label;
    $cursor = $cursor->modify('+1 month');
}

$defaultKey = (new DateTimeImmutable('first day of next month'))->format('Y-m');

$selMonth = $_POST['year_month'] ?? $_GET['year_month'] ?? $defaultKey;
if (!isset($monthOptions[$selMonth])) {
    $selMonth = $defaultKey;
}

$mp = explode('-', $selMonth, 3);
$sy = (int) ($mp[0] ?? 0);
$sm = (int) ($mp[1] ?? 0);
$secondSun = b4b_second_sunday_of_month($sy, $sm);
$defaultDate = $secondSun->format('Y-m-d');
$defaultEventName = 'Monthly meeting — ' . $secondSun->format('F Y');

// Chapters for multiselect
$chapterSql = 'SELECT chapter_id, chapter_name, zone FROM b4b_chapters WHERE 1=1';
if (!$isAdmin) {
    $ez = $mysqli->real_escape_string($userZone);
    $chapterSql .= " AND UPPER(TRIM(zone)) = UPPER('$ez')";
}
$chapterSql .= ' ORDER BY zone ASC, chapter_name ASC';
$chapters = [];
$cr = $mysqli->query($chapterSql);
if ($cr) {
    while ($row = $cr->fetch_assoc()) {
        $chapters[] = $row;
    }
    $cr->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    $chapterIds = isset($_POST['chapter_ids']) && is_array($_POST['chapter_ids']) ? array_map('intval', $_POST['chapter_ids']) : [];
    $chapterIds = array_values(array_filter($chapterIds, fn ($id) => $id > 0));
    $event_name = trim($_POST['event_name'] ?? '');
    $event_date = trim($_POST['event_date'] ?? '');
    $start_time = trim($_POST['start_time'] ?? '') ?: null;
    $end_time = trim($_POST['end_time'] ?? '') ?: null;
    $location = trim($_POST['location'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $description = trim($_POST['description'] ?? '');

    if ($event_name === '' || $event_date === '') {
        $message = 'Event name and date are required.';
    } elseif (empty($chapterIds)) {
        $message = 'Select at least one chapter.';
    } else {
        // Load chapters to validate access and get zone
        $ids = implode(',', array_map('intval', $chapterIds));
        $q = "SELECT chapter_id, zone FROM b4b_chapters WHERE chapter_id IN ($ids)";
        $chk = $mysqli->query($q);
        $zonesFound = [];
        if ($chk) {
            while ($row = $chk->fetch_assoc()) {
                if (!$isAdmin && !b4b_zone_matches($row['zone'], $userZone)) {
                    $message = 'Invalid chapter selection for your zone.';
                    break;
                }
                $zonesFound[] = $row['zone'];
            }
            $chk->free();
        }
        if ($message === '') {
            $zoneVal = $zonesFound[0] ?? '';
            $stmt = $mysqli->prepare('
                INSERT INTO b4b_events
                    (event_name, event_date, start_time, end_time, location, zone, description, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->bind_param(
                'sssssssi',
                $event_name,
                $event_date,
                $start_time,
                $end_time,
                $location,
                $zoneVal,
                $description,
                $is_active
            );
            if ($stmt->execute()) {
                $eid = (int) $stmt->insert_id;
                $stmt->close();
                b4b_save_event_chapter_links($mysqli, $eid, $chapterIds);
                header('Location: events_list.php?msg=' . rawurlencode('Monthly meeting created (event #' . $eid . ').'));
                exit;
            }
            $message = 'Database error: ' . htmlspecialchars($mysqli->error);
            $stmt->close();
        }
    }
}

// Defaults for form when not POST success
$formName = $defaultEventName;
$formDate = $defaultDate;
$formStart = '09:30';
$formEnd = '13:00';
$formDesc = 'Chapter monthly meeting — open for member registration when active.';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Schedule monthly meeting</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <a class="nav-link text-white-50" href="events_list.php">← Events</a>
    </div>
</nav>

<div class="container pb-5">
    <h1 class="fs-3 fw-semibold mb-2">Initiate monthly meeting</h1>
    <p class="text-muted">Defaults to the <strong>2nd Sunday</strong> of the selected month. Adjust date, time, and venue, then save. Set <strong>Active</strong> to open registration.</p>

    <?php if ($message): ?>
        <div class="alert alert-warning"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if (empty($chapters)): ?>
        <div class="alert alert-secondary">No chapters available. <a href="chapter_edit.php">Create a chapter</a> first.</div>
    <?php else: ?>

    <div class="card shadow-sm">
        <div class="card-body">
            <form method="post" id="monthly_form" class="row g-3">
                <input type="hidden" name="action" value="create">

                <div class="col-md-6">
                    <label class="form-label" for="year_month">Month</label>
                    <select class="form-select" id="year_month" name="year_month"
                            onchange="this.form.method='get';this.form.action='event_monthly_meeting.php';this.form.submit();">
                        <?php foreach ($monthOptions as $k => $lab): ?>
                            <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $k === $selMonth ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($lab); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Changing month reloads the suggested date (2nd Sunday).</div>
                </div>

                <div class="col-12">
                    <label class="form-label">Chapters</label>
                    <?php foreach ($chapters as $ch): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="chapter_ids[]"
                                   value="<?php echo (int) $ch['chapter_id']; ?>"
                                   id="ch_<?php echo (int) $ch['chapter_id']; ?>">
                            <label class="form-check-label" for="ch_<?php echo (int) $ch['chapter_id']; ?>">
                                <?php echo htmlspecialchars($ch['chapter_name']); ?>
                                <span class="text-muted small">(<?php echo htmlspecialchars(ucwords(strtolower($ch['zone']))); ?>)</span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="event_name">Event name</label>
                    <input type="text" class="form-control" id="event_name" name="event_name" required
                           value="<?php echo htmlspecialchars($formName); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="event_date">Date</label>
                    <input type="date" class="form-control" id="event_date" name="event_date" required
                           value="<?php echo htmlspecialchars($formDate); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label d-block">Registration</label>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" checked>
                        <label class="form-check-label" for="is_active">Open for registration (active)</label>
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="start_time">Start time</label>
                    <input type="time" class="form-control" id="start_time" name="start_time" value="<?php echo htmlspecialchars($formStart); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="end_time">End time</label>
                    <input type="time" class="form-control" id="end_time" name="end_time" value="<?php echo htmlspecialchars($formEnd); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="location">Venue</label>
                    <input type="text" class="form-control" id="location" name="location" placeholder="Address or hall name">
                </div>

                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="2"><?php echo htmlspecialchars($formDesc); ?></textarea>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Create event</button>
                    <a href="events_list.php" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
