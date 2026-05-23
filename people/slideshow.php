<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

//if (empty($_SESSION['b4bc_user'])) {
//    header('Location: ..\index.php');
//    exit;
//}
//$currentUser = $_SESSION['b4bc_user'];

if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'members_db.php';

// 1. Resolve member id from ?id= or ?member_id=
$id = 0;
$reg_id= '';
$phone_no= '';
if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $reg_id= $_GET['id'];
    $phone_no= $_GET['id'];
} elseif (isset($_GET['member_id'])) {
    $id = (int)$_GET['member_id'];
    $reg_id= $_GET['member_id'];
    $phone_no= $_GET['member_id'];
}

//if ($id <= 0) {
//    die('Missing or invalid member ID.');
//}

// 2. Optional: get event_id to display event name
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$event_name = '';

if ($event_id > 0) {
    $event_stmt = $mysqli->prepare("
        SELECT event_name
        FROM b4b_events
        WHERE event_id = ?
    ");
    $event_stmt->bind_param("i", $event_id);
    $event_stmt->execute();
    $event_res = $event_stmt->get_result();
    if ($ev = $event_res->fetch_assoc()) {
        $event_name = $ev['event_name'];
    }
    $event_stmt->close();
}

$stmt = $mysqli->prepare("SELECT *, (profile_photo IS NOT NULL AND LENGTH(profile_photo) > 0) AS has_photo_blob, (logo_image IS NOT NULL AND LENGTH(logo_image) > 0) AS has_logo_blob FROM b4b_members WHERE member_id = ? OR member_registered_id = ? OR phone_number = ?");
$stmt->bind_param("iss", $id, $reg_id, $phone_no);
$stmt->execute();
$result = $stmt->get_result();
$person = $result->fetch_assoc();


if (!$person) {
    die("No Member found for ID " . htmlspecialchars($id));
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($person['member_name']) ?> - Intro</title>
<!--    <link rel="stylesheet" href="css/b4bc.css">-->

        <style>
            body {
                margin: 0;
                min-height: 100vh;
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                display: flex;

                background: url('images/Card_Background.jpg') no-repeat center center fixed;
                background-size: cover;

                justify-content: center;
                align-items: center;
                padding: 20px;
                position: relative;
                overflow: hidden;
            }

            .card {
                background: rgba(30, 20, 60, 0.7);
                backdrop-filter: blur(10px);
                border-radius: 30px;
                padding: 50px;
                display: flex;
                align-items: center;

                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
                position: relative;

                max-width: 1100px;
                width: 90%;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }

            /* LEFT COLUMN: Company Logo */
            .card-left img {
                position: absolute;
                top: 30px;
                right: 30px;
                width: 80px;
                height: 80px;
                background: white;
                border-radius: 15px;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
                font-weight: bold;
                font-size: 32px;
                color: #2d1b69;
            }

            /* CENTER COLUMN: Text Info */
            .card-center {
                flex: 1;
                margin: 0 30px;
                text-align: left;
            }

            .name {
                font-size: 48px;
                font-weight: 700;
                margin-bottom: 10px;
                color: white;
            }

            .company {
                font-size: 22px;
                color: #d4a574;
                margin-bottom: 25px;
                font-weight: 500;
            }

            .business {
                font-size: 18px;
                font-style: italic;
                color: white;
                line-height: 1.6;
            }

            .service {
                font-size: 18px;
                font-style: italic;
                color: #d4a574;
                margin-bottom: 25px;
                line-height: 1.6;
            }

            .card-text {
                font-size: 28px;
                color: white;
                font-weight: 500;
            }

            /* RIGHT COLUMN: Member Photo */
            .card-right img {
                width: 250px;
                height: 300px;
                object-fit: cover;
                object-position: center top;
                background: linear-gradient(135deg, #e0e0e0 0%, #c0c0c0 100%);
                border-radius: 30px;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            }
    </style>

</head>
<body>
<div class="container py-4">
<?php if (!empty($event_name)): ?>
    <div class="row justify-content-center">
        <div class="col-md-10 col-lg-8">
            <h1 class="name text-center mb-0">
                <?php echo htmlspecialchars($event_name); ?>
            </h1>
        </div>
    </div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-md-10 col-lg-8">
<div class="card">
    <!-- LEFT COLUMN: COMPANY LOGO -->
    <div class="card-left">
        <?php
        $logo_src = $person['has_logo_blob']
            ? 'serve_image.php?id=' . (int)$person['member_id'] . '&col=logo_image'
            : htmlspecialchars($person['company_logo'] ?? 'default_logo.png');
        ?>
        <img src="<?= $logo_src ?>" alt="Company Logo">
    </div>

    <!-- CENTER COLUMN: MEMBER INFO -->
    <div class="card-center">
        <div class="name"><?= htmlspecialchars($person['member_name']) ?></div>
        <div class="company"><?= htmlspecialchars($person['company']) ?></div>
<!--        <div class="business"><strong>Business Area:</strong> --><?php //= htmlspecialchars($person['member_zone']) ?><!--</div>-->
        <div class="business"><strong>Sector:</strong> <?= htmlspecialchars($person['business_area']) ?></div>
<!--        <div class="service"><strong>Nature of Business:</strong> --><?php //= htmlspecialchars($person['service_provided']) ?><!--</div>-->
        <div class="card-text mb-1" >
            <strong>Email:</strong>
            <?php echo htmlspecialchars($person['email_address']); ?>
        </div>
        <div class="card-text mb-3" >
            <strong>Phone:</strong>
            <?php echo htmlspecialchars($person['phone_number']); ?>
        </div>
    </div>

    <!-- RIGHT COLUMN: PERSON PHOTO -->
    <div class="card-right">
        <?php
        $photo_src = $person['has_photo_blob']
            ? 'serve_image.php?id=' . (int)$person['member_id'] . '&col=profile_photo'
            : htmlspecialchars($person['photo_url'] ?? 'default_profile.jpg');
        ?>
        <img src="<?= $photo_src ?>" alt="Member Photo">
    </div>

</div>
    </div>
</div>
</div>
</body>
</html>

