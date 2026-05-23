<?php
session_start();
require __DIR__ . '/members_db.php';

$event_id = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;
if ($event_id === 0 && isset($_POST['event_id'])) {
    $event_id = (int) $_POST['event_id'];
}

$message = '';
$messageType = 'info';
$marked = false;
$member_name_display = '';
$event_found = false;
$event_name = 'the event';
$attendance_allowed = false;
$attendance_denied_message = '';

/**
 * Resolve event timezone with a safe local fallback.
 */
function mark_attendance_timezone(): DateTimeZone
{
    $configured = (string) getenv('B4BC_EVENT_TZ');
    $configured = trim($configured);

    // Check-in windows are business-local times (IST) unless explicitly configured.
    if ($configured === '') {
        $configured = 'Asia/Kolkata';
    }

    try {
        return new DateTimeZone($configured);
    } catch (Exception $e) {
        return new DateTimeZone('Asia/Kolkata');
    }
}

/**
 * Whether "now" falls within the event check-in window (calendar day + optional times).
 */
function mark_attendance_window_allowed(?string $eventDate, ?string $startTime, ?string $endTime): array
{
    if ($eventDate === null || $eventDate === '') {
        return [false, 'This event is not available for check-in.'];
    }

    $tz = mark_attendance_timezone();
    $rawDate = trim((string) $eventDate);
    $datePart = substr(preg_replace('/\s.*$/', '', $rawDate), 0, 10);

    $st = ($startTime === null || trim((string) $startTime) === '') ? null : trim((string) $startTime);
    $et = ($endTime === null || trim((string) $endTime) === '') ? null : trim((string) $endTime);

    try {
        $eventDay = DateTimeImmutable::createFromFormat('Y-m-d', $datePart, $tz);
        if ($eventDay === false) {
            return [false, 'This event is not available for check-in.'];
        }

        $dayStart = $eventDay->setTime(0, 0, 0);
        $dayEnd = $eventDay->setTime(23, 59, 59);
    } catch (Exception $e) {
        return [false, 'This event is not available for check-in.'];
    }

    $parseTimeParts = static function (?string $timeRaw): ?array {
        if ($timeRaw === null || $timeRaw === '') {
            return null;
        }
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $timeRaw, $m)) {
            return null;
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        $s = isset($m[3]) ? (int) $m[3] : 0;
        if ($h < 0 || $h > 23 || $i < 0 || $i > 59 || $s < 0 || $s > 59) {
            return null;
        }

        return [$h, $i, $s];
    };

    $stParts = $parseTimeParts($st);
    $etParts = $parseTimeParts($et);
    if ($st !== null && $stParts === null) {
        return [false, 'This event start time is invalid. Please contact support.'];
    }
    if ($et !== null && $etParts === null) {
        return [false, 'This event end time is invalid. Please contact support.'];
    }

    if ($stParts !== null && $etParts !== null) {
        $winStart = $eventDay->setTime($stParts[0], $stParts[1], $stParts[2]);
        $winEnd = $eventDay->setTime($etParts[0], $etParts[1], $etParts[2]);
        if ($winEnd < $winStart) {
            $winEnd = $winEnd->modify('+1 day');
        }
    } elseif ($stParts !== null) {
        $winStart = $eventDay->setTime($stParts[0], $stParts[1], $stParts[2]);
        $winEnd = $dayEnd;
    } elseif ($etParts !== null) {
        $winStart = $dayStart;
        $winEnd = $eventDay->setTime($etParts[0], $etParts[1], $etParts[2]);
    } else {
        $winStart = $dayStart;
        $winEnd = $dayEnd;
    }

    $now = new DateTimeImmutable('now', $tz);

    if ($now < $winStart) {
        return [false, 'The event has not started yet. Check-in opens at the scheduled time.'];
    }
    if ($now > $winEnd) {
        return [false, 'This event has ended. Check-in is no longer available.'];
    }

    return [true, ''];
}

/** HH:MM for display from MySQL TIME or empty string */
function mark_attendance_format_time(?string $t): string
{
    if ($t === null || $t === '') {
        return '';
    }
    $t = trim($t);

    return strlen($t) >= 5 ? substr($t, 0, 5) : $t;
}

/** e.g. 04-May-2026 from event_date */
function mark_attendance_format_event_date(?string $d): string
{
    if ($d === null || $d === '') {
        return '';
    }
    $ts = strtotime(substr(trim($d), 0, 10));

    return $ts ? date('d-M-Y', $ts) : '';
}

// Check if already authenticated in session
$member_id = 0;
if (isset($_SESSION['mobile_member_id'])) {
    $member_id = (int) $_SESSION['mobile_member_id'];
    $member_name_display = $_SESSION['mobile_member_name'] ?? '';
}

// Fetch event info
$event_date = null;
$start_time = null;
$end_time = null;
$event_date_display = '';
$event_start_display = '';
$event_end_display = '';

if ($event_id > 0) {
    $ev_stmt = $mysqli->prepare(
        'SELECT event_name, event_date, start_time, end_time FROM b4b_events WHERE event_id = ?'
    );
    if ($ev_stmt) {
        $ev_stmt->bind_param('i', $event_id);
        $ev_stmt->execute();
        $ev_res = $ev_stmt->get_result();
        if ($er = $ev_res->fetch_assoc()) {
            $event_found = true;
            $event_name = $er['event_name'];
            $event_date = $er['event_date'] ?? null;
            $start_time = $er['start_time'] ?? null;
            $end_time = $er['end_time'] ?? null;
            [$attendance_allowed, $attendance_denied_message] = mark_attendance_window_allowed(
                $event_date !== null ? (string) $event_date : null,
                $start_time !== null ? (string) $start_time : null,
                $end_time !== null ? (string) $end_time : null
            );
            $event_date_display = mark_attendance_format_event_date($event_date !== null ? (string) $event_date : null);
            $event_start_display = mark_attendance_format_time($start_time !== null ? (string) $start_time : null);
            $event_end_display = mark_attendance_format_time($end_time !== null ? (string) $end_time : null);
        }
        $ev_stmt->close();
    }
}

// Handle form submission (if not logged in)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_present') {
    $phone = trim($_POST['phone_number'] ?? '');

    if (!$member_id && $phone) {
        $ph_stmt = $mysqli->prepare('SELECT member_id, member_name FROM b4b_members WHERE phone_number = ? LIMIT 1');
        if ($ph_stmt) {
            $ph_stmt->bind_param('s', $phone);
            $ph_stmt->execute();
            $ph_res = $ph_stmt->get_result();
            if ($mem = $ph_res->fetch_assoc()) {
                $member_id = (int) $mem['member_id'];
                $member_name_display = $mem['member_name'];

                $_SESSION['mobile_member_id'] = $member_id;
                $_SESSION['mobile_member_name'] = $member_name_display;
            } else {
                $message = 'Mobile number not found in our records. Please double check.';
                $messageType = 'danger';
            }
            $ph_stmt->close();
        }
    }
}

$already_marked = false;
if ($member_id > 0 && $event_id > 0) {
    $chk = $mysqli->prepare('SELECT id FROM b4b_event_attendance WHERE event_id = ? AND member_id = ?');
    if ($chk) {
        $chk->bind_param('ii', $event_id, $member_id);
        $chk->execute();
        $already_marked = $chk->get_result()->num_rows > 0;
        $chk->close();
    }
}

// Record attendance only inside the event window (or show prior success if already marked)
if ($member_id > 0 && $event_id > 0 && $event_found) {
    if ($already_marked) {
        $marked = true;
    } elseif ($attendance_allowed) {
        $ins = $mysqli->prepare(
            'INSERT INTO b4b_event_attendance (event_id, member_id, attended_at) VALUES (?, ?, NOW())'
        );
        if ($ins) {
            $ins->bind_param('ii', $event_id, $member_id);
            $ins->execute();
            $ins->close();
        }

        $upd = $mysqli->prepare(
            'UPDATE b4b_event_registrations SET registration_status = \'attended\', updated_at = NOW() WHERE event_id = ? AND member_id = ?'
        );
        if ($upd) {
            $upd->bind_param('ii', $event_id, $member_id);
            $upd->execute();
            $upd->close();
        }

        $marked = true;
    }
}

// Outside the allowed window: block check-in UI unless they already checked in (success handled via $marked)
$deny_checkin_ui = $event_found && !$attendance_allowed && !($member_id > 0 && $already_marked);
if ($deny_checkin_ui && $message === '') {
    $message = $attendance_denied_message;
    $messageType = 'warning';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Mark Attendance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .branding-header { background: #343a40; color: #fff; padding: 15px 0; text-align: center; }
        .content-card { background: #fff; border-radius: 12px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05); padding: 30px 20px; margin-top: 30px; text-align: center; }
        .success-icon { font-size: 4rem; margin-bottom: 15px; }
        .success-text { font-size: 1.25rem; font-weight: 500; color: #212529; }
    </style>
</head>
<body>
    <div class="branding-header">
        <h3 class="m-0 fs-5">B4Bc Network</h3>
    </div>
    <div class="container pb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType) ?> mt-3"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="content-card mx-auto" style="max-width: 400px;">
            <?php if ($marked): ?>
                <div class="success-icon">✅</div>
                <h4 class="mb-3 text-success fw-bold">Welcome to the event!</h4>
                <p class="text-primary fw-bold fs-5 mb-1"><?= htmlspecialchars($member_name_display) ?></p>
                <p class="text-dark mt-3 success-text mb-2">Thank you for attending</p>
                <p class="mb-3"><strong class="fs-4 text-dark"><?= htmlspecialchars($event_name) ?></strong></p>
                <?php if ($event_date_display !== '' || $event_start_display !== '' || $event_end_display !== ''): ?>
                    <div class="text-start small text-secondary border rounded px-3 py-2 mb-3 bg-light">
                        <?php if ($event_date_display !== ''): ?>
                            <div><span class="text-muted">Date</span> · <?= htmlspecialchars($event_date_display) ?></div>
                        <?php endif; ?>
                        <?php if ($event_start_display !== ''): ?>
                            <div><span class="text-muted">Start</span> · <?= htmlspecialchars($event_start_display) ?></div>
                        <?php endif; ?>
                        <?php if ($event_end_display !== ''): ?>
                            <div><span class="text-muted">End</span> · <?= htmlspecialchars($event_end_display) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="alert alert-light border mt-4 text-center">
                    <p class="text-secondary m-0 fw-bold">Please go inside the hall and find your seat...</p>
                </div>

                <a href="register.php" class="btn btn-outline-primary mt-4 w-100 fw-bold">Go to Dashboard</a>
            <?php elseif ($event_id === 0 || !$event_found): ?>
                <h4 class="mb-4 text-primary">Mark Your Attendance</h4>
                <div class="alert alert-danger">Invalid event. Please scan the QR code again.</div>
            <?php elseif ($deny_checkin_ui): ?>
                <h4 class="mb-4 text-secondary">Check-in closed</h4>
                <p class="text-muted mb-3"><?= htmlspecialchars($attendance_denied_message ?: 'Check-in is not available at this time.') ?></p>
                <p class="fw-bold text-dark mb-2"><?= htmlspecialchars($event_name) ?></p>
                <?php if ($event_date_display !== '' || $event_start_display !== '' || $event_end_display !== ''): ?>
                    <div class="text-start small text-secondary mx-auto" style="max-width: 280px;">
                        <?php if ($event_date_display !== ''): ?>
                            <div>Date: <?= htmlspecialchars($event_date_display) ?></div>
                        <?php endif; ?>
                        <?php if ($event_start_display !== ''): ?>
                            <div>Start: <?= htmlspecialchars($event_start_display) ?></div>
                        <?php endif; ?>
                        <?php if ($event_end_display !== ''): ?>
                            <div>End: <?= htmlspecialchars($event_end_display) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <a href="register.php" class="btn btn-outline-secondary mt-4 w-100">Go to Dashboard</a>
            <?php else: ?>
                <h4 class="mb-4 text-primary">Mark Your Attendance</h4>
                <div class="text-muted mb-4 fs-6 text-start">
                    <div class="fw-semibold text-dark mb-2"><?= htmlspecialchars($event_name) ?></div>
                    <?php if ($event_date_display !== ''): ?>
                        <div><span class="text-muted">Date</span> <?= htmlspecialchars($event_date_display) ?></div>
                    <?php endif; ?>
                    <?php if ($event_start_display !== ''): ?>
                        <div><span class="text-muted">Start</span> <?= htmlspecialchars($event_start_display) ?></div>
                    <?php endif; ?>
                    <?php if ($event_end_display !== ''): ?>
                        <div><span class="text-muted">End</span> <?= htmlspecialchars($event_end_display) ?></div>
                    <?php endif; ?>
                </div>

                <form method="post" action="mark_attendance.php">
                    <input type="hidden" name="action" value="mark_present">
                    <input type="hidden" name="event_id" value="<?= htmlspecialchars((string) $event_id) ?>">

                    <div class="mb-4 text-start">
                        <label for="phone_number" class="form-label fw-bold">Enter Mobile Number</label>
                        <input type="tel" name="phone_number" id="phone_number" class="form-control form-control-lg" placeholder="e.g. 9876543210" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold">Mark Attendance</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
