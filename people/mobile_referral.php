<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/members_db.php'; // Provides $mysqli

$message = '';
$messageType = 'info';

// Check if authenticated
if (!isset($_SESSION['mobile_member_id']) || !isset($_SESSION['mobile_member_name'])) {
    header("Location: mobile_event_registration.php");
    exit;
}

$member_id = (int) $_SESSION['mobile_member_id'];

// Fetch referrer details
$referrer_name = '';
$referrer_mobile = '';
$referrer_registered_id = '';
if ($member_id > 0) {
    $stmt = $mysqli->prepare("SELECT member_name, phone_number, member_registered_id FROM b4b_members WHERE member_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $member_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $referrer_name = $row['member_name'];
            $referrer_mobile = $row['phone_number'];
            $referrer_registered_id = $row['member_registered_id'];
        }
        $stmt->close();
    }
}

// Ensure the table exists
$mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_member_referrals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `referrer_member_id` int(11) NOT NULL,
  `referrer_name` varchar(255) DEFAULT NULL,
  `referrer_mobile` varchar(50) DEFAULT NULL,
  `referrer_registered_id` varchar(50) DEFAULT NULL,
  `referred_first_name` varchar(100) DEFAULT NULL,
  `referred_last_name` varchar(100) DEFAULT NULL,
  `referred_mobile` varchar(50) DEFAULT NULL,
  `referred_email` varchar(100) DEFAULT NULL,
  `member_type` ENUM('Business', 'Non-Business') DEFAULT 'Business',
  `address_1` varchar(255) DEFAULT NULL,
  `address_2` varchar(255) DEFAULT NULL,
  `address_3` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Insert new referral
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $mobile = trim($_POST['mobile_number'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $member_type = trim($_POST['member_type'] ?? 'Business');
    $address_1 = trim($_POST['address_1'] ?? '');
    $address_2 = trim($_POST['address_2'] ?? '');
    $address_3 = trim($_POST['address_3'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $country = trim($_POST['country'] ?? '');
    
    if (empty($first_name) || empty($last_name) || empty($mobile)) {
        $message = "Please fill out the required fields (First Name, Last Name, Mobile).";
        $messageType = "danger";
    } else {
        // Check if member already exists
        $already_exists = false;
        if (!empty($email)) {
            $exist_stmt = $mysqli->prepare("SELECT member_id FROM b4b_members WHERE phone_number = ? OR email_address = ?");
            if ($exist_stmt) {
                $exist_stmt->bind_param("ss", $mobile, $email);
                $exist_stmt->execute();
                $exist_res = $exist_stmt->get_result();
                if ($exist_res->num_rows > 0) {
                    $already_exists = true;
                }
                $exist_stmt->close();
            }
        } else {
            $exist_stmt = $mysqli->prepare("SELECT member_id FROM b4b_members WHERE phone_number = ?");
            if ($exist_stmt) {
                $exist_stmt->bind_param("s", $mobile);
                $exist_stmt->execute();
                $exist_res = $exist_stmt->get_result();
                if ($exist_res->num_rows > 0) {
                    $already_exists = true;
                }
                $exist_stmt->close();
            }
        }

        if ($already_exists) {
            $message = "A member with this mobile number or email address is already registered.";
            $messageType = "danger";
        } else {
            $stmt = $mysqli->prepare("
                INSERT INTO b4b_member_referrals 
                (referrer_member_id, referrer_name, referrer_mobile, referrer_registered_id, 
                referred_first_name, referred_last_name, referred_mobile, referred_email, 
                member_type, address_1, address_2, address_3, city, state, country) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
        if ($stmt) {
            $stmt->bind_param("issssssssssssss", 
                $member_id, $referrer_name, $referrer_mobile, $referrer_registered_id,
                $first_name, $last_name, $mobile, $email, 
                $member_type, $address_1, $address_2, $address_3, $city, $state, $country
            );
            if ($stmt->execute()) {
                $message = "Referral submitted successfully! Thank you.";
                $messageType = "success";
                
                // Send email to referred member
                if (!empty($email)) {
                    $to = $email;
                    $subject = "You have been referred to B4BC Membership!";
                    
                    $headers = "MIME-Version: 1.0\r\n";
                    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
                    $headers .= "From: no-reply@b4bc.in\r\n";
                    
                    $body = "
                    <html>
                    <head>
                        <title>B4BC Membership Referral</title>
                    </head>
                    <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                        <h2>Hello " . htmlspecialchars($first_name) . " " . htmlspecialchars($last_name) . ",</h2>
                        <p>You have been referred to join the B4BC network by <strong>" . htmlspecialchars($referrer_name) . "</strong> (Mobile: " . htmlspecialchars($referrer_mobile) . ")!</p>
                        <p>We would love to have you on board as a <strong>" . htmlspecialchars($member_type) . "</strong> member.</p>
                        <p>Please visit our website at <a href='https://www.b4bc.in'>www.b4bc.in</a> and register yourself for the membership.</p>
                        <br>
                        <p>Best Regards,<br><strong>B4BC Team</strong></p>
                    </body>
                    </html>
                    ";
                    
                    @mail($to, $subject, $body, $headers);
                }
            } else {
                $message = "Failed to submit referral. Error: " . $stmt->error;
                $messageType = "danger";
            }
            $stmt->close();
        } else {
            $message = "Database error: " . $mysqli->error;
            $messageType = "danger";
        }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>Member Referral</title>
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
            margin-bottom: 30px;
        }
        .form-label {
            font-weight: 600;
            color: #495057;
            font-size: 0.9rem;
        }
        .form-control:read-only {
            background-color: #e9ecef;
        }
    </style>
</head>
<body>

    <div class="branding-header">
        <h3>B4B Network</h3>
    </div>

    <div class="container">
        <div class="mt-3">
            <a href="mobile_event_registration.php" class="btn btn-outline-secondary btn-sm">⬅ Back to Events</a>
        </div>
        
        <div class="content-card mx-auto" style="max-width: 600px;">
            <h4 class="text-center mb-4">Refer a New Member</h4>
            
            <?php if ($message): ?>
                <div class="alert alert-<?= $messageType ?>" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($messageType !== 'success'): ?>
            <form method="post" action="mobile_referral.php">
                <hr>
                <h6 class="text-primary mb-3">Referrer Details (Auto-populated)</h6>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referred by name</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($referrer_name) ?>" readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Referred by Member Mobile number</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($referrer_mobile) ?>" readonly>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Member Registered ID</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($referrer_registered_id) ?>" readonly>
                    </div>
                </div>

                <hr>
                <h6 class="text-success mb-3">New Member Details</h6>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="first_name" class="form-label">First Name *</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="last_name" class="form-label">Last Name *</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" required>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="mobile_number" class="form-label">Mobile Number *</label>
                        <input type="tel" class="form-control" id="mobile_number" name="mobile_number" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="email" class="form-label">Email ID</label>
                        <input type="email" class="form-control" id="email" name="email">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="member_type" class="form-label">Type of Member *</label>
                    <select class="form-select" id="member_type" name="member_type" required>
                        <option value="Business">Business</option>
                        <option value="Non-Business">Non-Business</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label for="address_1" class="form-label">Address 1</label>
                    <input type="text" class="form-control" id="address_1" name="address_1">
                </div>
                <div class="mb-3">
                    <label for="address_2" class="form-label">Address 2</label>
                    <input type="text" class="form-control" id="address_2" name="address_2">
                </div>
                <div class="mb-3">
                    <label for="address_3" class="form-label">Address 3</label>
                    <input type="text" class="form-control" id="address_3" name="address_3">
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="city" class="form-label">City</label>
                        <input type="text" class="form-control" id="city" name="city">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="state" class="form-label">State</label>
                        <input type="text" class="form-control" id="state" name="state">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="country" class="form-label">Country</label>
                        <input type="text" class="form-control" id="country" name="country">
                    </div>
                </div>

                <div class="d-grid mt-4">
                    <button type="submit" class="btn btn-success btn-lg">Submit Referral</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
