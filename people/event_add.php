<?php
// event_add.php
session_start();
require_once 'no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}
require 'members_db.php'; // must create $mysqli
require_once __DIR__ . '/chapter_schema.php';
b4b_chapter_ensure_schema($mysqli);

$username = $_SESSION['b4bc_user'] ?? '';
$parts = explode('_', $username);
$userZone = isset($parts[1]) ? strtoupper($parts[1]) : '';
$isAdmin = ($userZone === 'ADMIN');

$message = '';
$availableZones = [];
$chaptersList = [];
$chSql = 'SELECT chapter_id, chapter_name, zone FROM b4b_chapters WHERE 1=1';
if (!$isAdmin) {
    $chSql .= " AND UPPER(TRIM(zone)) = UPPER('" . $mysqli->real_escape_string($userZone) . "')";
}
$chSql .= ' ORDER BY zone ASC, chapter_name ASC';
$chRes = $mysqli->query($chSql);
if ($chRes) {
    while ($chRow = $chRes->fetch_assoc()) {
        $chaptersList[] = $chRow;
    }
    $chRes->free();
}
$venuesByZone = [];

$zRes = $mysqli->query("SELECT DISTINCT member_zone FROM b4b_members WHERE member_zone != '' ORDER BY member_zone ASC");
if ($zRes) {
    while ($zRow = $zRes->fetch_assoc()) {
        $availableZones[] = $zRow['member_zone'];
    }
    $zRes->free();
}

$vRes = $mysqli->query("
    SELECT DISTINCT zone, location
    FROM b4b_events
    WHERE zone != '' AND location != ''
    ORDER BY zone ASC, location ASC
");
if ($vRes) {
    while ($vRow = $vRes->fetch_assoc()) {
        $vZone = $vRow['zone'];
        if (!isset($venuesByZone[$vZone])) {
            $venuesByZone[$vZone] = [];
        }
        $venuesByZone[$vZone][] = $vRow['location'];
    }
    $vRes->free();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_name = trim($_POST['event_name'] ?? '');
    $event_date = $_POST['event_date'] ?? '';
    $start_time = $_POST['start_time'] ?? null;
    $end_time   = $_POST['end_time'] ?? null;
    $location   = trim($_POST['location'] ?? '');
    $zone       = trim($_POST['zone'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $is_active  = isset($_POST['is_active']) ? 1 : 0;
    $chapterIds = isset($_POST['chapter_ids']) && is_array($_POST['chapter_ids']) ? array_map('intval', $_POST['chapter_ids']) : [];
    $chapterIds = array_values(array_filter($chapterIds, fn ($id) => $id > 0));

    if (!empty($chapterIds)) {
        $idsSql = implode(',', $chapterIds);
        $zRes = $mysqli->query("SELECT zone FROM b4b_chapters WHERE chapter_id IN ($idsSql) ORDER BY chapter_id ASC LIMIT 1");
        if ($zRes && ($zRow = $zRes->fetch_assoc())) {
            $zone = trim($zRow['zone']);
        }
        if ($zRes) {
            $zRes->free();
        }
    }

    if ($event_name === '' || $event_date === '' || $zone === '') {
        $message = 'Event name, date, and zone are required. Select chapter(s) or choose a zone.';
    } else {
        $stmt = $mysqli->prepare("
            INSERT INTO b4b_events
                (event_name, event_date, start_time, end_time, location, zone, description, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            'sssssssi',
            $event_name,
            $event_date,
            $start_time,
            $end_time,
            $location,
            $zone,
            $description,
            $is_active
        );

        if ($stmt->execute()) {
            $newId = (int) $stmt->insert_id;
            b4b_save_event_chapter_links($mysqli, $newId, $chapterIds);
            $message = 'Event added successfully (ID: ' . $newId . ').';
        } else {
            $message = 'Database error: ' . htmlspecialchars($mysqli->error);
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Add Event</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="#">B4B</a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="members.php">Members</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="event_attendance.php">Attendance</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" aria-current="page" href="event_add.php">Add Event</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container">
    <h1 class="mb-4">Add New Event</h1>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            Event Details
        </div>
        <div class="card-body">
            <form method="post" action="event_add.php" class="row g-3">
                <div class="col-md-6">
                    <label for="event_name" class="form-label">Event Name</label>
                    <input type="text" name="event_name" id="event_name"
                           class="form-control" required>
                </div>

                <div class="col-md-3">
                    <label for="event_date" class="form-label">Event Date</label>
                    <input type="date" name="event_date" id="event_date"
                           class="form-control" required>
                </div>

                <div class="col-md-3">
                    <label for="is_active" class="form-label d-block">Status</label>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox"
                               id="is_active" name="is_active" checked>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>

                <div class="col-md-3">
                    <label for="start_time" class="form-label">Start Time</label>
                    <input type="time" name="start_time" id="start_time"
                           class="form-control">
                </div>

                <div class="col-md-3">
                    <label for="end_time" class="form-label">End Time</label>
                    <input type="time" name="end_time" id="end_time"
                           class="form-control">
                </div>

                <div class="col-md-6">
                    <label for="zone" class="form-label">Event Zone</label>
                    <select name="zone" id="zone" class="form-select" required>
                        <option value="">-- Select Event Zone --</option>
                        <?php foreach ($availableZones as $zoneOption): ?>
                            <option value="<?php echo htmlspecialchars($zoneOption); ?>">
                                <?php echo htmlspecialchars($zoneOption); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Selecting chapters below sets the zone from the first chapter.</div>
                </div>

                <?php if (!empty($chaptersList)): ?>
                <div class="col-12">
                    <label class="form-label">Chapters (optional, multiple allowed)</label>
                    <?php foreach ($chaptersList as $ch): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="chapter_ids[]"
                                   value="<?php echo (int) $ch['chapter_id']; ?>"
                                   id="ch_<?php echo (int) $ch['chapter_id']; ?>">
                            <label class="form-check-label" for="ch_<?php echo (int) $ch['chapter_id']; ?>">
                                <?php echo htmlspecialchars($ch['chapter_name']); ?>
                                <span class="text-muted small">(<?php echo htmlspecialchars($ch['zone']); ?>)</span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="col-12">
                    <label for="location" class="form-label">Venue</label>
                    <input type="text" name="location" id="location" class="form-control"
                           list="venue_suggestions" placeholder="Select zone first, then type venue">
                    <datalist id="venue_suggestions"></datalist>
                </div>

                <div class="col-12">
                    <label for="description" class="form-label">Description</label>
                    <textarea name="description" id="description" rows="3"
                              class="form-control"></textarea>
                </div>

                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Save Event</button>
                    <a href="members.php" class="btn btn-secondary">Back to Members</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS -->
<script>
const venuesByZone = <?php echo json_encode($venuesByZone, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const zoneSelect = document.getElementById('zone');
const venueInput = document.getElementById('location');
const venueSuggestions = document.getElementById('venue_suggestions');

function refreshVenueSuggestions() {
    const selectedZone = zoneSelect.value || '';
    const venues = venuesByZone[selectedZone] || [];
    venueSuggestions.innerHTML = '';

    for (const venue of venues) {
        const option = document.createElement('option');
        option.value = venue;
        venueSuggestions.appendChild(option);
    }

    if (venueInput.value && !venues.includes(venueInput.value)) {
        venueInput.value = '';
    }
}

zoneSelect.addEventListener('change', refreshVenueSuggestions);
refreshVenueSuggestions();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

