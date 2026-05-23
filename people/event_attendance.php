<?php
// event_attendance.php
session_start();
//require 'no_cache.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (empty($_SESSION['b4bc_user'])) {
    header('Location: ..\index.php');
    exit;
}
//$currentUser = $_SESSION['b4bc_user'];
$username = $_SESSION['b4bc_user'] ?? '';   // e.g. "b4bc_admin"
$parts    = explode('_', $username);
$zone     = $parts[1] ?? '';                // "admin", "chennai", ...
$zone = isset($parts[1]) ? strtoupper($parts[1]) : '';

if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}

require 'members_db.php'; // $mysqli
require_once __DIR__ . '/event_audit_db.php';

$message = '';
$selected_event_id = 0;
$member_key = '';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$b4bc_logged_in_user = $_SESSION['b4bc_user'] ?? 'unknown';
$audit_post_handled = false;

// Unmark attendance (POST + reason → audit table)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['audit_action'] ?? '') === 'unmark_attendance') {
    b4bc_ensure_event_audit_tables($mysqli);
    $eId = (int) ($_POST['event_id'] ?? 0);
    $mId = (int) ($_POST['audit_member_id'] ?? 0);
    $reason = trim((string) ($_POST['audit_reason'] ?? ''));
    $selected_event_id = $eId;
    $audit_post_handled = true;

    if ($eId <= 0 || $mId <= 0) {
        $message = 'Invalid event or member.';
    } elseif ($reason === '') {
        $message = 'A reason is required to unmark attendance.';
    } else {
        try {
            $mysqli->begin_transaction();
            $stmt = $mysqli->prepare('
                DELETE FROM b4b_event_attendance
                WHERE event_id = ? AND member_id = ?
            ');
            $stmt->bind_param('ii', $eId, $mId);
            $stmt->execute();
            $n = $stmt->affected_rows;
            $stmt->close();
            if ($n > 0) {
                $log = $mysqli->prepare('
                    INSERT INTO b4b_event_attendance_unmark_log
                        (event_id, member_id, unmarked_at, reason, done_by)
                    VALUES (?, ?, NOW(), ?, ?)
                ');
                $log->bind_param('iiss', $eId, $mId, $reason, $b4bc_logged_in_user);
                $log->execute();
                $log->close();
                $message = 'Attendance unmarked for the member.';
            } else {
                $message = 'No attendance row was removed (already removed or not found).';
            }
            $mysqli->commit();
        } catch (mysqli_sql_exception $e) {
            $mysqli->rollback();
            $message = 'Error: ' . htmlspecialchars($e->getMessage());
        }
    }
}

// Handle form submit (mark attendance)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$audit_post_handled) {
    $selected_event_id = isset($_POST['event_id']) ? (int)$_POST['event_id'] : 0;
    $member_key        = isset($_POST['member_id']) ? $_POST['member_id'] : 0;

    if ($selected_event_id > 0 && $member_key !== '') {
             $stmt = $mysqli->prepare("
            SELECT member_id FROM b4b_members WHERE member_status = 0
              AND (member_id = ? OR member_registered_id = ? OR phone_number = ?) LIMIT 1 ");
             // treat all as string; MySQL will cast for member_id
             $stmt->bind_param('sss', $member_key, $member_key, $member_key);
             $stmt->execute();
             $stmt->bind_result($member_id);

             if ($stmt->fetch()) {
                 $stmt->close();
                 try {
                     $stmt2 = $mysqli->prepare("
                INSERT INTO b4b_event_attendance (event_id, member_id, attended_at) VALUES (?, ?, NOW())");
                     //        ON DUPLICATE KEY UPDATE attended_at = VALUES(attended_at)
                     $stmt2->bind_param('ii', $selected_event_id, $member_id);
                     $stmt2->execute();
                     $message = 'Attendance recorded.'; // works for both insert and update
                     $stmt2->close();
                 } catch (mysqli_sql_exception $e) {
                     if ($e->getCode() == 1062) { // duplicate key
                         // If you are NOT using ON DUPLICATE KEY UPDATE, you can say already marked:
                         $message = 'Attendance has already been marked for this member for the selected event.';
                     } else {
                         $message = 'Database error: ' . htmlspecialchars($e->getMessage());
                     }
                 }
             }
    } else {
        $message = 'Please select an event and enter a valid Member ID.';
    }
} else {
    if (isset($_GET['event_id'])) {
        $selected_event_id = (int)$_GET['event_id'];
    }
}

// Load only active events
$events = [];
$res = $mysqli->query("
    SELECT event_id, event_name, event_date
    FROM b4b_events
    WHERE is_active = 1
    ORDER BY event_date ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $events[] = $row;
    }
    $res->free();
} else {
    die('Error loading events: ' . htmlspecialchars($mysqli->error));
}

// Load attendees for selected event
$attendees = [];
$total_registered = 0;
$attendance_marked_count = 0;
if ($selected_event_id > 0) {
    $stmt = $mysqli->prepare("
        SELECT COUNT(*)
        FROM b4b_event_registrations
        WHERE event_id = ? AND registration_status IN ('registered', 'attended')
    ");
    $stmt->bind_param('i', $selected_event_id);
    $stmt->execute();
    $stmt->bind_result($total_registered);
    $stmt->fetch();
    $stmt->close();

    $stmt = $mysqli->prepare("
        SELECT COUNT(*)
        FROM b4b_event_attendance
        WHERE event_id = ?
    ");
    $stmt->bind_param('i', $selected_event_id);
    $stmt->execute();
    $stmt->bind_result($attendance_marked_count);
    $stmt->fetch();
    $stmt->close();

    $stmt = $mysqli->prepare("
        SELECT
            ea.*,
            m.*,
            er.registration_status
        FROM b4b_event_attendance ea
        JOIN b4b_members m ON m.member_id = ea.member_id
        LEFT JOIN b4b_event_registrations er
            ON er.event_id = ea.event_id
            AND er.member_id = ea.member_id
            AND er.registration_status IN ('registered', 'attended')
        WHERE ea.event_id = ?
        ORDER BY ea.attended_at ASC
    ");
    $stmt->bind_param('i', $selected_event_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $attendees[] = $row;
    }
    $stmt->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Mark Event Attendance</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .nowrap {
            white-space: nowrap;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
    <div class="container-fluid">
        <a class="navbar-brand" href="#">B4Bc</a>
        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="members.php">Members</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" aria-current="page" href="event_attendance.php">Attendance</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="event_registrations.php">Registrations</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="event_audit_logs.php">Audit log</a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid">
    <h1 class="mb-4">Mark Event Attendance</h1>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header">
            Attendance Form
        </div>
        <div class="card-body">
            <form method="post" action="event_attendance.php" class="row g-3">
                <div class="col-md-6">
                    <label for="event_id" class="form-label">Select Event</label>
                    <select name="event_id" id="event_id" class="form-select" required onchange="this.form.submit()">
                        <option value="">-- Select Active Event --</option>
                        <?php foreach ($events as $event): ?>
                            <option value="<?php echo (int)$event['event_id']; ?>"
                                <?php echo ($selected_event_id == (int)$event['event_id']) ? 'selected' : ''; ?>>
                                <?php
                                echo htmlspecialchars(
                                    $event['event_id'] . ' - ' .
                                    $event['event_name'] . ' (' . $event['event_date'] . ')'
                                );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Only events where is_active = 1 are listed.</div>
                </div>


                <div class="col-md-4">
                    <label for="member_id" class="form-label">Member ID</label>
                    <input type="text" name="member_id" id="member_id" class="form-control" required min="1" placeholder="Enter Member ID / Reg. ID / Phone Number">
                </div>

                <div class="col-md-auto d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary">Mark Attendance</button>
                    <a href="event_registrations.php?event_id=<?php echo (int)$selected_event_id; ?>"
                       class="btn btn-outline-info <?php echo ($selected_event_id > 0) ? '' : 'disabled'; ?>"
                       id="btnViewRegistrations">
                        📋 View Registrations
                    </a>
                </div>
            </form>
        </div>
    </div>

    <?php if ($selected_event_id > 0): ?>
        <div class="card">
            <div class="card-header d-flex flex-wrap gap-3 align-items-center">
                <span>Members Attending This Event</span>
                <span>Total Registered: <strong><?php echo (int)$total_registered; ?></strong></span>
                <span>Attendance Marked: <strong><?php echo (int)$attendance_marked_count; ?></strong></span>
            </div>
            <div class="card-body">
                <?php if (count($attendees) === 0): ?>
                    <p class="mb-0">No attendance recorded yet for this event.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead class="table-light">
                            <tr>
                                <th class="nowrap text-end" scope="col">#</th>
                                <th class="nowrap" scope="col">Member ID</th>
                                <th scope="col">Name</th>
                                <th scope="col">Member Zone</th>
                                <th scope="col">Business Name</th>
                                <th scope="col">Business Area</th>
                                <th scope="col">Phone</th>
                                <th scope="col">Email</th>
<!--                                <th>Present</th>-->
                                <th scope="col">Registered?</th>
                                <th scope="col">Attended At</th>
                                <th>Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($attendees as $idx => $row): ?>
                                <tr>
                                    <td class="nowrap text-end text-muted"><?php echo $idx + 1; ?></td>
                                    <td class="nowrap" ><?php echo $row['member_registered_id']; ?></td>
                                    <td class="nowrap" ><?php echo htmlspecialchars($row['member_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['member_zone'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($row['company']); ?></td>
                                    <td><?php echo htmlspecialchars($row['business_area']); ?></td>
                                    <td><?php echo htmlspecialchars($row['phone_number']); ?></td>
                                    <td><?php echo htmlspecialchars($row['email_address']); ?></td>
<!--                                    <td>-->
<!--                                        <a href="slideshow.php?event_id=--><?php //echo (int)$selected_event_id; ?><!--&member_id=--><?php //echo (int)$row['member_id']; ?><!--"-->
<!--                                           class="btn btn-sm btn-success"-->
<!--                                           target="projector">-->
<!--                                            Present-->
<!--                                        </a>-->
<!--                                    </td>-->
                                    <td>
                                        <?php if (!empty($row['registration_status'])): ?>
                                            <span class="badge bg-success">Yes</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['attended_at']); ?></td>
                                    <td class="nowrap">
                                        <a href="slideshow.php?event_id=<?php echo (int)$selected_event_id; ?>&member_id=<?php echo (int)$row['member_id']; ?>"
                                           class="btn btn-sm btn-success"
                                           target="projector">
                                            🎥 View Card
                                        </a>
                                        <button type="button" class="btn btn-sm btn-outline-danger b4bc-unmark-open"
                                                data-member-id="<?php echo (int) $row['member_id']; ?>"
                                                data-bs-toggle="modal" data-bs-target="#b4bcUnmarkModal">
                                            Unmark
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="mt-4">
        <a href="members.php" class="btn btn-secondary">Back to Members</a>
    </div>
</div>

<?php if ($selected_event_id > 0): ?>
<div class="modal fade" id="b4bcUnmarkModal" tabindex="-1" aria-labelledby="b4bcUnmarkModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="event_attendance.php">
                <input type="hidden" name="event_id" value="<?php echo (int) $selected_event_id; ?>">
                <input type="hidden" name="audit_action" value="unmark_attendance">
                <input type="hidden" name="audit_member_id" id="b4bc_unmark_member_id" value="">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="b4bcUnmarkModalLabel">Unmark attendance</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2">This will be recorded with your username, date and time, and the reason below.</p>
                    <label class="form-label" for="b4bc_unmark_reason">Reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" name="audit_reason" id="b4bc_unmark_reason" rows="3" required maxlength="512"
                              placeholder="Why is attendance being unmarked?"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Unmark attendance</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.querySelectorAll('.b4bc-unmark-open').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('b4bc_unmark_member_id').value = btn.getAttribute('data-member-id') || '';
            document.getElementById('b4bc_unmark_reason').value = '';
        });
    });
</script>
<?php endif; ?>

<!-- Bootstrap 5 JS bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
