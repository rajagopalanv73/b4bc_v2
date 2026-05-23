<?php
session_start();
// Optionally disable caching
// require_once 'no_cache.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include database connection
require __DIR__ . '/members_db.php'; // Provides $mysqli

$message = '';
$messageType = 'info';
$member_id = 0;
$member_name = '';

// Check if already fully authenticated in session
if (isset($_SESSION['mobile_member_id']) && isset($_SESSION['mobile_member_name'])) {
    $member_id = (int) $_SESSION['mobile_member_id'];
    $member_name = $_SESSION['mobile_member_name'];
}

// Load Composer generated autoloader
$composerAutoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($composerAutoload)) {
    require_once $composerAutoload;
}

// Load .env variables
if (class_exists('Dotenv\Dotenv')) {
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->safeLoad();
}

// Twilio Credentials
$TWILIO_ACCOUNT_SID = $_ENV['TWILIO_ACCOUNT_SID'] ?? 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';
$TWILIO_AUTH_TOKEN = $_ENV['TWILIO_AUTH_TOKEN'] ?? 'your_auth_token_here';
$TWILIO_SMS_NUMBER = $_ENV['TWILIO_SMS_NUMBER'] ?? '+1234567890';
$TWILIO_WA_NUMBER = $_ENV['TWILIO_WA_NUMBER'] ?? 'whatsapp:+14155238886';

// Function for sending SMS and WhatsApp via Twilio
function send_sms($phone_number, $otp_code)
{
    global $TWILIO_ACCOUNT_SID, $TWILIO_AUTH_TOKEN, $TWILIO_SMS_NUMBER, $TWILIO_WA_NUMBER;

    // Ensure the phone number has a country code, assumes +91 for India if not present
    if (!str_starts_with($phone_number, '+')) {
        $phone_number = '+91' . $phone_number;
    }

    try {
        if ($TWILIO_ACCOUNT_SID === 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx') {
            // Still using placeholders, skip sending so OTP is shown on UI for testing
            return true;
        }

        // We only use the class if the SDK was loaded successfully
        if (!class_exists('Twilio\Rest\Client')) {
            error_log("Twilio SDK not installed.");
            return false;
        }

        $client = new \Twilio\Rest\Client($TWILIO_ACCOUNT_SID, $TWILIO_AUTH_TOKEN);
        $messageBody = "Your B4Bc Network OTP is: $otp_code. Please do not share this with anyone.";

        // 1. Send SMS
        $client->messages->create(
            $phone_number, // to
            [
                'from' => $TWILIO_SMS_NUMBER,
                'body' => $messageBody
            ]
        );

        // 2. Send WhatsApp (number must be prefixed with 'whatsapp:')
        $wa_to = 'whatsapp:' . $phone_number;
        $client->messages->create(
            $wa_to, // to
            [
                'from' => $TWILIO_WA_NUMBER,
                'body' => $messageBody
            ]
        );

        return true;
    } catch (\Exception $e) {
        error_log("Twilio Error: " . $e->getMessage());
        return false;
    }
}

// Handle Logout
if (isset($_GET['logout'])) {
    unset($_SESSION['mobile_member_id']);
    unset($_SESSION['mobile_member_name']);
    unset($_SESSION['pending_otp']);
    unset($_SESSION['pending_member_id']);
    unset($_SESSION['pending_member_name']);
    unset($_SESSION['pending_phone']);
    header("Location: mobile_event_registration.php");
    exit;
}

// ---------------------------------------------------------
// PHASE 1: Authentication / Registration Action Processing
// ---------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1A. User is trying to authenticate via phone number -> Generate OTP
    if (isset($_POST['action']) && $_POST['action'] === 'send_otp') {
        $input_phone = trim($_POST['phone_number'] ?? '');

        if ($input_phone === '') {
            $message = "Please enter your mobile number.";
            $messageType = 'danger';
        } else {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name 
                FROM b4b_members 
                WHERE phone_number = ? 
                LIMIT 1
            ");
            if ($lookup_stmt) {
                $lookup_stmt->bind_param("s", $input_phone);
                $lookup_stmt->execute();
                $lookup_res = $lookup_stmt->get_result();

                if ($member = $lookup_res->fetch_assoc()) {
                    // Generate a 4-digit OTP
                    $generated_otp = rand(1000, 9999);

                    // Store pending authentication details in session
                    $_SESSION['pending_otp'] = $generated_otp;
                    $_SESSION['pending_member_id'] = $member['member_id'];
                    $_SESSION['pending_member_name'] = $member['member_name'];
                    $_SESSION['pending_phone'] = $input_phone;

                    // Simulate sending SMS
                    send_sms($input_phone, $generated_otp);

                    $message = "OTP sent to your mobile number. Check below 👇";
                    $messageType = 'success';
                    // Store OTP for display on verify screen
                    $_SESSION['display_otp'] = $generated_otp;
                } else {
                    $message = "Mobile number not found in our records.";
                    $messageType = 'danger';
                }
                $lookup_stmt->close();
            } else {
                $message = "Database Error: " . $mysqli->error;
                $messageType = 'danger';
            }
        }
    }

    // 1B. User is verifying the OTP
    if (isset($_POST['action']) && $_POST['action'] === 'verify_otp') {
        $entered_otp = trim($_POST['otp'] ?? '');

        if (isset($_SESSION['pending_otp']) && $entered_otp == $_SESSION['pending_otp']) {
            // Success! Log them in fully
            $_SESSION['mobile_member_id'] = $_SESSION['pending_member_id'];
            $_SESSION['mobile_member_name'] = $_SESSION['pending_member_name'];

            // Clear pending session variables
            unset($_SESSION['pending_otp']);
            unset($_SESSION['pending_member_id']);
            unset($_SESSION['pending_member_name']);
            unset($_SESSION['pending_phone']);

            // Redirect to clear POST data
            header("Location: mobile_event_registration.php");
            exit;
        } else {
            $message = "Invalid OTP entered. Please try again.";
            $messageType = 'danger';
        }
    }

    // 1C. Logged-in user is trying to register for an event
    if (isset($_POST['action']) && $_POST['action'] === 'register' && $member_id > 0) {
        $event_to_register = (int) ($_POST['event_id'] ?? 0);

        if ($event_to_register > 0) {
            // First check if already registered
            $check_stmt = $mysqli->prepare("
                SELECT registration_id, registration_status 
                FROM b4b_event_registrations 
                WHERE event_id = ? AND member_id = ?
            ");
            if ($check_stmt) {
                $check_stmt->bind_param("ii", $event_to_register, $member_id);
                $check_stmt->execute();
                $check_res = $check_stmt->get_result();

                if ($existing = $check_res->fetch_assoc()) {
                    if ($existing['registration_status'] === 'registered') {
                        $message = "You are already registered for this event.";
                        $messageType = 'warning';
                    } elseif ($existing['registration_status'] === 'attended') {
                        $message = "You are registered and your attendance is already recorded.";
                        $messageType = 'info';
                    } else {
                        // e.g. cancelled — restore to registered
                        $upd_stmt = $mysqli->prepare("
                            UPDATE b4b_event_registrations 
                            SET registration_status = 'registered', updated_at = NOW() 
                            WHERE registration_id = ?
                        ");
                        $upd_stmt->bind_param("i", $existing['registration_id']);
                        if ($upd_stmt->execute()) {
                            $message = "Successfully registered for the event!";
                            $messageType = 'success';
                        }
                        $upd_stmt->close();
                    }
                } else {
                    // Insert new registration
                    $ins_stmt = $mysqli->prepare("
                        INSERT INTO b4b_event_registrations (event_id, member_id, registration_status, role) 
                        VALUES (?, ?, 'registered', 'member')
                    ");
                    if ($ins_stmt) {
                        $ins_stmt->bind_param("ii", $event_to_register, $member_id);
                        if ($ins_stmt->execute()) {
                            $message = "Successfully registered for the event!";
                            $messageType = 'success';
                        } else {
                            $message = "Error saving registration.";
                            $messageType = 'danger';
                        }
                        $ins_stmt->close();
                    }
                }
                $check_stmt->close();
            }
        }
    }

    // 1D. Logged-in user is trying to cancel registration
    if (isset($_POST['action']) && $_POST['action'] === 'cancel' && $member_id > 0) {
        $event_to_cancel = (int) ($_POST['event_id'] ?? 0);
        $cancellation_reason = trim($_POST['cancellation_reason'] ?? '');

        if ($event_to_cancel > 0 && !empty($cancellation_reason)) {
            $upd_stmt = $mysqli->prepare("
                UPDATE b4b_event_registrations 
                SET registration_status = 'cancelled', updated_at = NOW(), cancellation_reason = ? 
                WHERE event_id = ? AND member_id = ? AND registration_status = 'registered'
            ");
            if ($upd_stmt) {
                $upd_stmt->bind_param("sii", $cancellation_reason, $event_to_cancel, $member_id);
                if ($upd_stmt->execute()) {
                    if ($upd_stmt->affected_rows > 0) {
                        $message = "Registration successfully cancelled.";
                        $messageType = 'success';
                    }
                } else {
                    $message = "Error cancelling registration: " . $mysqli->error;
                    $messageType = 'danger';
                }
                $upd_stmt->close();
            }
        } elseif ($event_to_cancel > 0) {
            $message = "Please provide a valid reason for cancellation.";
            $messageType = 'danger';
        }
    }

    // 1E. Logged-in user is reporting non-attendance
    if (isset($_POST['action']) && $_POST['action'] === 'cannot_attend' && $member_id > 0) {
        $event_to_skip = (int) ($_POST['event_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');

        if ($event_to_skip > 0 && !empty($reason)) {
            $check_na_stmt = $mysqli->prepare("SELECT id FROM b4b_event_non_attendance WHERE event_id = ? AND member_id = ?");
            if ($check_na_stmt) {
                $check_na_stmt->bind_param("ii", $event_to_skip, $member_id);
                $check_na_stmt->execute();
                if ($check_na_stmt->get_result()->num_rows > 0) {
                    $message = "You have already submitted a reason for this event.";
                    $messageType = 'warning';
                } else {
                    $ins_na = $mysqli->prepare("INSERT INTO b4b_event_non_attendance (event_id, member_id, reason) VALUES (?, ?, ?)");
                    if ($ins_na) {
                        $ins_na->bind_param("iis", $event_to_skip, $member_id, $reason);
                        if ($ins_na->execute()) {
                            $message = "Thank you for letting us know.";
                            $messageType = 'success';
                        } else {
                            $message = "Error recording response: " . $mysqli->error;
                            $messageType = 'danger';
                        }
                        $ins_na->close();
                    }
                }
                $check_na_stmt->close();
            }
        } elseif ($event_to_skip > 0) {
            $message = "Please provide a valid reason.";
            $messageType = 'danger';
        }
    }
}

// ---------------------------------------------------------
// PHASE 2: Fetch Active Events & User Registration Status
// (Only if user is authenticated)
// ---------------------------------------------------------
$upcoming_events = [];
/** @var array<int, string> event_id => 'registered'|'attended' */
$event_registration_status = [];

if ($member_id > 0) {
    // 2A. Get future/active events
    // Assuming 'event_date' is stored as DATE or DATETIME. We use CURDATE() to only show today/future.
    $events_sql = "
        SELECT event_id, event_name, event_date, start_time, location, description 
        FROM b4b_events 
        WHERE is_active = 1 
          AND event_date >= CURDATE()
        ORDER BY event_date ASC, start_time ASC
    ";
    $events_res = $mysqli->query($events_sql);
    if ($events_res) {
        while ($row = $events_res->fetch_assoc()) {
            $upcoming_events[] = $row;
        }
    }

    // 2B. Registrations on file (includes attended after QR check-in)
    $reg_sql = "
        SELECT event_id, registration_status
        FROM b4b_event_registrations 
        WHERE member_id = ? AND registration_status IN ('registered', 'attended')
    ";
    $reg_stmt = $mysqli->prepare($reg_sql);
    if ($reg_stmt) {
        $reg_stmt->bind_param("i", $member_id);
        $reg_stmt->execute();
        $reg_res = $reg_stmt->get_result();
        while ($r = $reg_res->fetch_assoc()) {
            $event_registration_status[(int) $r['event_id']] = $r['registration_status'];
        }
        $reg_stmt->close();
    }

    // 2C. Get user's non-attendance for these events
    $user_non_attendance = [];
    $na_sql = "
        SELECT event_id 
        FROM b4b_event_non_attendance 
        WHERE member_id = ?
    ";
    $na_stmt = $mysqli->prepare($na_sql);
    if ($na_stmt) {
        $na_stmt->bind_param("i", $member_id);
        $na_stmt->execute();
        $na_res = $na_stmt->get_result();
        while ($r = $na_res->fetch_assoc()) {
            $user_non_attendance[] = (int) $r['event_id'];
        }
        $na_stmt->close();
    }

} else {
    // Attempt auto-fill of phone number via query string if URL is built from SMS
    $auto_phone = isset($_GET['phone']) ? htmlspecialchars($_GET['phone']) : '';
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <!-- Meta viewport specifically for mobile devices -->
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>B4B Event Registration</title>
    <!-- Use Bootstrap 5 for rapid mobile-first UI -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }

        .branding-header {
            background: #343a40;
            color: #fff;
            padding: 15px 0;
            text-align: center;
        }

        .branding-header h3 {
            margin: 0;
            font-weight: 600;
            font-size: 1.5rem;
        }

        .content-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            padding: 20px;
            margin-top: 20px;
        }

        .event-card {
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            background: #fff;
        }

        .event-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 8px;
            color: #212529;
        }

        .event-meta {
            font-size: 0.9rem;
            color: #6c757d;
            margin-bottom: 10px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .event-desc {
            font-size: 0.95rem;
            color: #495057;
            margin-bottom: 15px;
        }

        .letter-spacing-2 {
            letter-spacing: 2px;
        }

        /* OTP blinker */
        .otp-display {
            font-size: 3.5rem;
            font-weight: 900;
            letter-spacing: 14px;
            color: #fff;
            background: linear-gradient(135deg, #1a73e8, #0d47a1);
            border-radius: 16px;
            padding: 20px 30px;
            text-align: center;
            animation: blink-border 1s step-start infinite;
            box-shadow: 0 0 0 4px #1a73e8;
            margin-bottom: 8px;
        }

        .otp-label {
            font-size: 0.85rem;
            color: #6c757d;
            text-align: center;
            margin-bottom: 20px;
        }

        @keyframes blink-border {

            0%,
            100% {
                box-shadow: 0 0 0 4px #1a73e8;
            }

            50% {
                box-shadow: 0 0 0 4px transparent;
            }
        }
    </style>
</head>

<body>

    <div class="branding-header">
        <h3>B4Bc Network</h3>
    </div>

    <div class="container pb-5">

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> mt-3" role="alert">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($member_id === 0 && !isset($_SESSION['pending_otp'])): ?>
            <!-- ============================================== -->
            <!-- VIEW: ENTER MOBILE NUMBER                      -->
            <!-- ============================================== -->
            <div class="content-card mx-auto" style="max-width: 400px;">
                <h4 class="text-center mb-4">Event Registration</h4>
                <p class="text-muted text-center mb-4 text-sm">Please verify your membership by entering your registered
                    mobile number.</p>

                <form method="post" action="mobile_event_registration.php">
                    <input type="hidden" name="action" value="send_otp">

                    <div class="mb-3">
                        <label for="phone_number" class="form-label fw-bold">Mobile Number</label>
                        <input type="tel" name="phone_number" id="phone_number" class="form-control form-control-lg"
                            placeholder="e.g. 9876543210" required value="<?= htmlspecialchars($auto_phone) ?>"
                            autocomplete="tel">
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100 mt-2">Send OTP</button>
                </form>
            </div>

        <?php elseif ($member_id === 0 && isset($_SESSION['pending_otp'])): ?>
            <!-- ============================================== -->
            <!-- VIEW: VERIFY OTP                               -->
            <!-- ============================================== -->
            <div class="content-card mx-auto" style="max-width: 400px;">
                <h4 class="text-center mb-4">Confirm OTP</h4>
                <p class="text-muted text-center mb-4 text-sm">
                    We've sent a 4-digit code to <strong><?= htmlspecialchars($_SESSION['pending_phone'] ?? '') ?></strong>.
                </p>

                <?php if (isset($_SESSION['display_otp'])): ?>
                    <div class="otp-display"><?= htmlspecialchars($_SESSION['display_otp']) ?></div>
                    <div class="otp-label">⬆️ Your OTP — enter it below</div>
                <?php endif; ?>

                <form method="post" action="mobile_event_registration.php">
                    <input type="hidden" name="action" value="verify_otp">

                    <div class="mb-3">
                        <label for="otp" class="form-label fw-bold text-center w-100">Enter OTP</label>
                        <input type="text" name="otp" id="otp"
                            class="form-control form-control-lg text-center letter-spacing-2" placeholder="••••" required
                            minlength="4" maxlength="4" autocomplete="one-time-code">
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg w-100 mt-2">Verify &amp; Login</button>

                    <div class="text-center mt-3">
                        <a href="mobile_event_registration.php?logout=1" class="text-decoration-none text-muted"
                            style="font-size: 0.9rem;">Wrong number? Go back</a>
                    </div>
                </form>
            </div>

        <?php else: ?>
            <!-- ============================================== -->
            <!-- VIEW: UPCOMING EVENTS (Authenticated)          -->
            <!-- ============================================== -->

            <div class="d-flex justify-content-between align-items-center mt-4 mb-3">
                <div>
                    <h5 class="mb-0 text-dark">Welcome,
                        <?= htmlspecialchars($member_name) ?>!
                    </h5>
                    <small class="text-muted">Upcoming Events</small>
                </div>
                <div>
                    <a href="mobile_referral.php" class="btn btn-primary btn-sm me-2">Referral</a>
                    <a href="mobile_event_registration.php?logout=1" class="btn btn-danger btn-sm">Logout</a>
                </div>
            </div>

            <?php if (empty($upcoming_events)): ?>
                <div class="alert alert-light border text-center p-4">
                    <p class="mb-0 text-muted">There are currently no active future events to register for.</p>
                </div>
            <?php else: ?>

                <?php foreach ($upcoming_events as $event): ?>
                    <?php
                    $eid = (int) $event['event_id'];
                    $reg_st = $event_registration_status[$eid] ?? null;
                    ?>

                    <div class="event-card">
                        <div class="event-title">
                            <?= htmlspecialchars($event['event_name']) ?>
                        </div>

                        <div class="event-meta">
                            <span><strong>📅 Date:</strong>
                                <?= htmlspecialchars($event['event_date']) ?>
                            </span>
                            <?php if (!empty($event['start_time'])): ?>
                                <span><strong>⏰ Time:</strong>
                                    <?= htmlspecialchars(substr($event['start_time'], 0, 5)) ?>
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($event['location'])): ?>
                                <span><strong>📍 Location:</strong>
                                    <?= htmlspecialchars($event['location']) ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($event['description'])): ?>
                            <div class="event-desc">
                                <?= nl2br(htmlspecialchars($event['description'])) ?>
                            </div>
                        <?php endif; ?>

                        <div class="mt-3">
                            <?php if ($reg_st === 'attended'): ?>
                                <button type="button" class="btn btn-info disabled fw-bold w-100" style="cursor: default; opacity: 0.95;">✅
                                    Registered — attendance recorded</button>
                            <?php elseif ($reg_st === 'registered'): ?>
                                <div class="d-flex gap-2">
                                    <button class="btn btn-success disabled fw-bold w-50" style="cursor: not-allowed; opacity: 0.9;">✅
                                        You are Registered</button>
                                    <button type="button" class="btn btn-outline-danger w-50 fw-bold" data-bs-toggle="modal"
                                        data-bs-target="#cancelModal<?= (int) $event['event_id'] ?>">Cancel Registration</button>

                                    <!-- Cancel Modal -->
                                    <div class="modal fade" id="cancelModal<?= (int) $event['event_id'] ?>" tabindex="-1"
                                        aria-labelledby="cancelModalLabel<?= (int) $event['event_id'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header bg-danger text-white">
                                                    <h5 class="modal-title" id="cancelModalLabel<?= (int) $event['event_id'] ?>">Cancel
                                                        Event Registration</h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                                        aria-label="Close"></button>
                                                </div>
                                                <form method="post" action="mobile_event_registration.php">
                                                    <div class="modal-body text-start">
                                                        <p class="text-dark">Are you absolutely sure you want to cancel your
                                                            registration for
                                                            <strong><?= htmlspecialchars($event['event_name']) ?></strong>?</p>
                                                        <input type="hidden" name="action" value="cancel">
                                                        <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">

                                                        <div class="mb-3">
                                                            <label for="cancellation_reason_<?= (int) $event['event_id'] ?>"
                                                                class="form-label text-dark fw-bold">Please tell us why: <span
                                                                    class="text-danger">*</span></label>
                                                            <textarea class="form-control"
                                                                id="cancellation_reason_<?= (int) $event['event_id'] ?>"
                                                                name="cancellation_reason" rows="3" required
                                                                placeholder="e.g. Unexpected schedule conflict, feeling unwell..."></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Go
                                                            Back</button>
                                                        <button type="submit" class="btn btn-danger">Confirm Cancellation</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php $is_not_attending = in_array($eid, $user_non_attendance ?? []); ?>
                                <div class="d-flex gap-2">
                                    <form method="post" action="mobile_event_registration.php" class="w-50">
                                        <input type="hidden" name="action" value="register">
                                        <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">
                                        <button type="submit" class="btn btn-primary fw-bold w-100 h-100">Register Now</button>
                                    </form>

                                    <?php if ($is_not_attending): ?>
                                        <button type="button" class="btn btn-secondary disabled fw-bold w-50"
                                            style="cursor: not-allowed; opacity: 0.9;">❌ Not Attending</button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline-danger w-50 fw-bold" data-bs-toggle="modal"
                                            data-bs-target="#cannotAttendModal<?= (int) $event['event_id'] ?>">Cannot Attend</button>

                                        <!-- Cannot Attend Modal -->
                                        <div class="modal fade" id="cannotAttendModal<?= (int) $event['event_id'] ?>" tabindex="-1"
                                            aria-labelledby="cannotAttendModalLabel<?= (int) $event['event_id'] ?>" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header bg-danger text-white">
                                                        <h5 class="modal-title" id="cannotAttendModalLabel<?= (int) $event['event_id'] ?>">
                                                            Cannot Attend Event</h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                                            aria-label="Close"></button>
                                                    </div>
                                                    <form method="post" action="mobile_event_registration.php">
                                                        <div class="modal-body text-start">
                                                            <p class="text-dark">Please let us know why you cannot attend
                                                                <strong><?= htmlspecialchars($event['event_name']) ?></strong>.</p>
                                                            <input type="hidden" name="action" value="cannot_attend">
                                                            <input type="hidden" name="event_id" value="<?= (int) $event['event_id'] ?>">

                                                            <div class="mb-3">
                                                                <label for="reason_<?= (int) $event['event_id'] ?>"
                                                                    class="form-label text-dark fw-bold">Reason: <span
                                                                        class="text-danger">*</span></label>
                                                                <textarea class="form-control" id="reason_<?= (int) $event['event_id'] ?>"
                                                                    name="reason" rows="3" required
                                                                    placeholder="e.g. Out of station, prior commitments..."></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Go
                                                                Back</button>
                                                            <button type="submit" class="btn btn-danger">Confirm</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

            <?php endif; ?>
        <?php endif; ?>

    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-logout after 5 minutes of inactivity
        (function () {
            let timeout;
            const resetInactivityTimer = () => {
                clearTimeout(timeout);
                // 5 minutes = 5 * 60 * 1000 = 300000 ms
                timeout = setTimeout(() => {
                    window.location.href = 'mobile_event_registration.php?logout=1';
                }, 300000);
            };

            // Listen for activities
            window.onload = resetInactivityTimer;
            document.onmousemove = resetInactivityTimer;
            document.onkeypress = resetInactivityTimer;
            document.ontouchstart = resetInactivityTimer;
            document.onclick = resetInactivityTimer;
            document.onscroll = resetInactivityTimer;
        })();
    </script>
</body>

</html>