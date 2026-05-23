<?php
// event_register.php
session_start();
require_once 'no_cache.php';
require 'members_db.php'; // must create $mysqli

// Get event_id from query string
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
if ($event_id <= 0) {
    die('Invalid event.');
}

// Load event details (only active)
$event_stmt = $mysqli->prepare("
    SELECT event_name, event_date, start_time, end_time, location, description
    FROM b4b_events
    WHERE event_id = ? AND is_active = 1
");
$event_stmt->bind_param("i", $event_id);
$event_stmt->execute();
$event_res = $event_stmt->get_result();
$event = $event_res->fetch_assoc();
$event_stmt->close();

if (!$event) {
    die("Event not found or not active.");
}

$message = '';

// Handle registration
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input_member_id = trim($_POST['member_id'] ?? '');
    $input_phone     = trim($_POST['phone_number'] ?? '');

    if ($input_member_id === '' && $input_phone === '') {
        $message = "Please enter either Member ID or Phone Number.";
    } else {
        // Resolve member by ID or phone
        if ($input_member_id !== '') {
            $member_id_int = (int)$input_member_id;
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name
                FROM b4b_members
                WHERE member_id = ?
                LIMIT 1
            ");
            $lookup_stmt->bind_param("i", $member_id_int);
        } else {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name
                FROM b4b_members
                WHERE phone_number = ?
                LIMIT 1
            ");
            $lookup_stmt->bind_param("s", $input_phone);
        }

        $lookup_stmt->execute();
        $lookup_res = $lookup_stmt->get_result();
        $member = $lookup_res->fetch_assoc();
        $lookup_stmt->close();

        if (!$member) {
            $message = "No member found with the given details.";
        } else {
            $member_id = (int)$member['member_id'];

            // Check existing registration
            $check_stmt = $mysqli->prepare("
                SELECT registration_id, registration_status
                FROM b4b_event_registrations
                WHERE event_id = ? AND member_id = ?
            ");
            $check_stmt->bind_param("ii", $event_id, $member_id);
            $check_stmt->execute();
            $check_res = $check_stmt->get_result();

            if ($existing = $check_res->fetch_assoc()) {
                if ($existing['registration_status'] === 'registered') {
                    $message = "You are already registered for this event.";
                } else {
                    // Re-activate registration if needed
                    $upd_stmt = $mysqli->prepare("
                        UPDATE b4b_event_registrations
                        SET registration_status = 'registered',
                            updated_at = NOW()
                        WHERE registration_id = ?
                    ");
                    $upd_stmt->bind_param("i", $existing['registration_id']);
                    if ($upd_stmt->execute()) {
                        $message = "Your registration status has been updated to 'registered'.";
                    } else {
                        $message = "Error updating registration: " . $upd_stmt->error;
                    }
                    $upd_stmt->close();
                }
            } else {
                // New registration
                $ins_stmt = $mysqli->prepare("
                    INSERT INTO b4b_event_registrations
                        (event_id, member_id, registration_status, role)
                    VALUES (?, ?, 'registered', 'member')
                ");
                $ins_stmt->bind_param("ii", $event_id, $member_id);
                if ($ins_stmt->execute()) {
                    $message = "Thank you! You have been registered for this event.";
                } else {
                    $message = "Error saving registration: " . $ins_stmt->error;
                }
                $ins_stmt->close();
            }

            $check_stmt->close();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Register for Event</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Optional: Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="mb-3">
    <a href="events_public.php" class="btn btn-secondary">&laquo; Back to Events</a>
</div>

<div class="container py-4">
    <h1 class="mb-3">Register for Event</h1>

    <div class="card mb-4">
        <div class="card-header">
            Event Details
        </div>
        <div class="card-body">
            <h5 class="card-title"><?php echo htmlspecialchars($event['event_name']); ?></h5>
            <p class="card-text mb-1">
                <strong>Date:</strong>
                <?php echo htmlspecialchars($event['event_date']); ?>
            </p>
            <p class="card-text mb-1">
                <strong>Time:</strong>
                <?php
                $time = [];
                if (!empty($event['start_time'])) $time[] = $event['start_time'];
                if (!empty($event['end_time']))   $time[] = $event['end_time'];
                echo htmlspecialchars(implode(' - ', $time));
                ?>
            </p>
            <p class="card-text mb-1">
                <strong>Location:</strong>
                <?php echo htmlspecialchars($event['location']); ?>
            </p>
            <p class="card-text">
                <?php echo nl2br(htmlspecialchars($event['description'])); ?>
            </p>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            Your Details
        </div>
        <div class="card-body">
            <form method="post" action="">
                <div class="mb-3">
                    <label for="member_id" class="form-label">Member ID</label>
                    <input type="number" name="member_id" id="member_id"
                           class="form-control"
                           placeholder="Enter your Member ID (optional)">
                    <div class="form-text">
                        You may leave this empty if you prefer to use your phone number.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="phone_number" class="form-label">Phone Number</label>
                    <input type="text" name="phone_number" id="phone_number"
                           class="form-control"
                           placeholder="Enter your registered phone number (optional)">
                    <div class="form-text">
                        Enter either Member ID or Phone Number. If both are filled, Member ID is used.
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Register for Event</button>
            </form>
        </div>
    </div>
</div>

<!-- Optional Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
