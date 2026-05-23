<?php
session_start();
//require_once 'no_cache.php';

if (empty($_SESSION['b4bc_user'])) {
    header('Location: ..\index.php');
    exit;
}
//$currentUser = $_SESSION['b4bc_user'];

$username = $_SESSION['b4bc_user'] ?? '';   // e.g. "b4bc_admin"
$parts = explode('_', $username);
$zone = $parts[1] ?? '';                // "admin", "chennai", ...
$zone = isset($parts[1]) ? strtoupper($parts[1]) : '';

if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/members_db.php';  // adjust path if needed
require_once __DIR__ . '/chapter_schema.php';
require_once __DIR__ . '/member_chapter_audit_db.php';
require_once __DIR__ . '/industry_segment_schema.php';

function b4bc_ensure_member_name_split_schema(mysqli $mysqli): void
{
    $hasFirst = false;
    $hasLast = false;
    $res = $mysqli->query("SHOW COLUMNS FROM b4b_members");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $field = strtolower((string)($row['Field'] ?? ''));
            if ($field === 'first_name') {
                $hasFirst = true;
            } elseif ($field === 'last_name') {
                $hasLast = true;
            }
        }
        $res->free();
    }
    if (!$hasFirst) {
        $mysqli->query("ALTER TABLE b4b_members ADD COLUMN first_name VARCHAR(100) DEFAULT NULL AFTER member_registered_id");
    }
    if (!$hasLast) {
        $mysqli->query("ALTER TABLE b4b_members ADD COLUMN last_name VARCHAR(100) DEFAULT NULL AFTER first_name");
    }
}

b4b_chapter_ensure_schema($mysqli);
b4b_industry_segment_ensure_schema($mysqli);
$industrySegments = b4b_industry_segment_active_list($mysqli);
b4bc_ensure_member_chapter_audit_tables($mysqli);
b4bc_ensure_member_name_split_schema($mysqli);

error_reporting(E_ALL);
ini_set('display_errors', 1);

$message = "";
$is_edit = false;
$member_id = 0;

// Default empty values for form
$first_name = "";
$last_name = "";
$member_name = "";
$company = "";
$business_area = "";
$service_provided = "";
$phone_number = "";
$email_address = "";
$photo_url = "";
$company_logo = "";
$member_registered_id = "";
$date_of_joining = "";
$date_of_exit = "";
$member_status = 0;
$industryId = null;
$member_zone = "";
$chapter_id = 0;

// 1️⃣ If id is in query string → load existing member for EDIT
if (isset($_GET['id']) && (int) $_GET['id'] > 0) {
    $member_id = (int) $_GET['id'];
    $is_edit = true;

    $stmt = $mysqli->prepare("SELECT * FROM b4b_members WHERE member_id = ?");
    $stmt->bind_param("i", $member_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $first_name = trim((string)($row['first_name'] ?? ''));
        $last_name = trim((string)($row['last_name'] ?? ''));
        $member_name = $row['member_name'];
        if ($first_name === '' && $member_name !== '') {
            $parts = preg_split('/\s+/', trim((string)$member_name), 2);
            $first_name = $parts[0] ?? '';
            $last_name = $parts[1] ?? '';
        }
        $company = $row['company'];
        $business_area = $row['business_area'];
        $service_provided = $row['service_provided'];
        $phone_number = $row['phone_number'];
        $email_address = $row['email_address'];
        $photo_url = $row['photo_url'];
        $company_logo = $row['company_logo'];
        $member_registered_id = $row['member_registered_id'];
        $date_of_joining = $row['date_of_joining'] ?? '';
        $date_of_exit = $row['date_of_exit'] ?? '';
        $member_status = $row['member_status'] ?? 0;
        $industryId = isset($row['industry']) && $row['industry'] !== null && $row['industry'] !== ''
            ? (int) $row['industry']
            : null;
        $member_zone = $row['member_zone'] ?? '';
        $chapter_id = isset($row['chapter_id']) ? (int) $row['chapter_id'] : 0;
    } else {
        $message = "Member not found for ID: $member_id";
        $is_edit = false;
        $member_id = 0;
    }
}

// 2️⃣ Handle form submit (Add or Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $member_id = isset($_POST['member_id']) ? (int) $_POST['member_id'] : 0;
    $first_name = trim((string)($_POST['first_name'] ?? ''));
    $last_name = trim((string)($_POST['last_name'] ?? ''));
    $member_name = trim((string)($_POST['member_name'] ?? ''));
    $fullFromSplit = trim($first_name . ' ' . $last_name);
    if ($fullFromSplit !== '') {
        $member_name = $fullFromSplit;
    }
    $company = trim($_POST['company']);
    $business_area = trim($_POST['business_area']);
    $service_provided = trim($_POST['service_provided']);
    $phone_number = trim($_POST['phone_number']);
    $email_address = trim($_POST['email_address']);
    $photo_url = trim($_POST['photo_url']);
    $company_logo = trim($_POST['company_logo']);
    $date_of_joining = trim($_POST['date_of_joining'] ?? '');
    $date_of_exit = trim($_POST['date_of_exit'] ?? '');
    $member_status = isset($_POST['member_status']) ? (int) $_POST['member_status'] : 0;
    $industryId = b4b_industry_normalize_segment_id($mysqli, $_POST['industry'] ?? '');
    $chapter_id_post = isset($_POST['chapter_id']) ? (int) $_POST['chapter_id'] : 0;
    if (empty($member_registered_id)) {
        $member_registered_id = 'B4BC-' . str_pad((string) $member_id, 5, '0', STR_PAD_LEFT);
    }

    // echo "Adding member name " . $member_name . "<br>";

    // ----- Handle File Uploads (similar to member_upload_media.php) -----
    $upload_dir = __DIR__ . '/uploads';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];

    $process_image = function ($field, $existing_url) use ($upload_dir, $allowed_ext) {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            return $existing_url; // Keep existing if no new file uploaded
        }
        if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
            return $existing_url;
        }

        $name = $_FILES[$field]['name'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed_ext, true)) {
            return $existing_url;
        }

        // Generate unique name
        $new_name = time() . '_' . rand(1000, 9999) . '_' . $field . '.' . $ext;
        $dest_path = $upload_dir . '/' . $new_name;
        $dest_url = 'uploads/' . $new_name;

        if (move_uploaded_file($_FILES[$field]['tmp_name'], $dest_path)) {
            return $dest_url;
        }
        return $existing_url;
    };

    $photo_url = $process_image('profile_photo', $photo_url);
    $company_logo = $process_image('company_logo_file', $company_logo);

    if (empty($company_logo)) {
        $company_logo = "uploads/10_company_logo_1766063582.png";
    }
    if (empty($photo_url)) {
        $photo_url = "uploads/10_profile_photo_1766063605.jpg";
    }
    // --------------------------------------------------------------------

    $zoneForChapter = $zone;
    if ($member_id > 0) {
        $zq = $mysqli->prepare('SELECT member_zone FROM b4b_members WHERE member_id = ? LIMIT 1');
        if ($zq) {
            $zq->bind_param('i', $member_id);
            $zq->execute();
            $zr = $zq->get_result()->fetch_assoc();
            $zq->close();
            if ($zr && ($zr['member_zone'] ?? '') !== '') {
                $zoneForChapter = $zr['member_zone'];
            }
        }
    }

    $chapter_id_sql = null;
    $chapterOk = true;
    if ($chapter_id_post > 0) {
        $cst = $mysqli->prepare('SELECT zone FROM b4b_chapters WHERE chapter_id = ? LIMIT 1');
        if ($cst) {
            $cst->bind_param('i', $chapter_id_post);
            $cst->execute();
            $cr = $cst->get_result()->fetch_assoc();
            $cst->close();
            if ($cr && b4b_zone_matches((string) $cr['zone'], (string) $zoneForChapter)) {
                $chapter_id_sql = $chapter_id_post;
            } elseif ($cr) {
                $chapterOk = false;
                $message = 'Selected chapter does not match this member\'s zone.';
                $msg_class = 'error';
            } else {
                $chapterOk = false;
                $message = 'Invalid chapter selected.';
                $msg_class = 'error';
            }
        }
    }

    if ($member_id > 0 && $chapterOk) {
        // 🔁 UPDATE existing
        $is_edit = true;
        $stmt = $mysqli->prepare("
            UPDATE b4b_members
            SET member_registered_id = ?, first_name = ?, last_name = ?, member_name = ?, company = ?, business_area = ?, service_provided = ?,
                phone_number = ?, email_address = ?, photo_url = ?, company_logo = ?,
                date_of_joining = ?, date_of_exit = ?, member_status = ?, industry = ?, chapter_id = ?
            WHERE member_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param(
                str_repeat('s', 13) . 'iiii',
                $member_registered_id,
                $first_name,
                $last_name,
                $member_name,
                $company,
                $business_area,
                $service_provided,
                $phone_number,
                $email_address,
                $photo_url,
                $company_logo,
                $date_of_joining,
                $date_of_exit,
                $member_status,
                $industryId,
                $chapter_id_sql,
                $member_id
            );
            try {
                if ($stmt->execute()) {
                    if ($chapter_id_sql !== null) {
                        $sync = $mysqli->prepare('
                            UPDATE b4b_members m
                            INNER JOIN b4b_chapters c ON c.chapter_id = m.chapter_id
                            SET m.member_zone = c.zone
                            WHERE m.member_id = ?
                        ');
                        if ($sync) {
                            $sync->bind_param('i', $member_id);
                            $sync->execute();
                            $sync->close();
                        }
                    }
                    $message = "✅ Member updated successfully (ID: $member_id)";
                    $msg_class = "success";
                } else {
                    $message = "❌ Error updating: " . $stmt->error;
                    $msg_class = "error";
                }
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) { // Duplicate entry
                    $message = "❌ Error: This phone number is already registered.";
                } else {
                    $message = "❌ Database Error: " . $e->getMessage();
                }
                $msg_class = "error";
            }
        } else {
            $message = "❌ SQL Error (update): " . $mysqli->error;
            $msg_class = "error";
        }
    } elseif ($member_id === 0 && $chapterOk) {
        // ➕ INSERT new
        $is_edit = false;

        $insertZone = $zone;
        if ($chapter_id_sql !== null) {
            $iz = $mysqli->prepare('SELECT zone FROM b4b_chapters WHERE chapter_id = ? LIMIT 1');
            if ($iz) {
                $iz->bind_param('i', $chapter_id_sql);
                $iz->execute();
                $ir = $iz->get_result()->fetch_assoc();
                $iz->close();
                if ($ir) {
                    $insertZone = $ir['zone'];
                }
            }
        }

        // Generate member_registered_id: B4BC-00001 style based on max(member_id)+1
        $sqlMax = "SELECT IFNULL(MAX(member_id), 0) + 1 AS next_id FROM b4b_members";
        $resMax = $mysqli->query($sqlMax);
        if (!$resMax) {
            throw new Exception('Failed to get next member_id: ' . $mysqli->error);
        }
        $rowMax = $resMax->fetch_assoc();
        $next = (int) $rowMax['next_id'];
        $member_registered_id = 'B4BC-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        //            $company_logo = "uploads/10_company_logo_1766063582.png";
//            $photo_url= "uploads/10_profile_photo_1766063605.jpg";
        $message = "Generated member_registered_id: $member_registered_id<br>";

        $checkStmt = $mysqli->prepare("SELECT member_id FROM b4b_members WHERE phone_number = ?");
        $checkStmt->bind_param("s", $phone_number);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {
            $existing = $checkResult->fetch_assoc();
            $message = "❌ Error: Phone number $phone_number is already registered (Member ID: " . $existing['member_id'] . ").";
            $msg_class = "error";
        } else {
            $stmt = $mysqli->prepare("
                INSERT INTO b4b_members
                    (member_registered_id, first_name, last_name, member_name, company, business_area, service_provided,
                     phone_number, email_address, photo_url, company_logo, member_status, member_zone,
                     date_of_joining, date_of_exit, industry, chapter_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if ($stmt) {
                $stmt->bind_param(
                    str_repeat('s', 11) . 'i' . str_repeat('s', 3) . 'ii',
                    $member_registered_id,
                    $first_name,
                    $last_name,
                    $member_name,
                    $company,
                    $business_area,
                    $service_provided,
                    $phone_number,
                    $email_address,
                    $photo_url,
                    $company_logo,
                    $member_status,
                    $insertZone,
                    $date_of_joining,
                    $date_of_exit,
                    $industryId,
                    $chapter_id_sql
                );

                try {
                    if ($stmt->execute()) {
                        $new_id = $stmt->insert_id;
                        b4bc_log_member_created(
                            $mysqli,
                            (int)$new_id,
                            $chapter_id_sql,
                            (string)$member_registered_id,
                            (string)$member_name,
                            (string)$insertZone,
                            (string)($_SESSION['b4bc_user'] ?? 'unknown')
                        );
                        $message = "🎉 Member added successfully! (ID: $new_id)";
                        $msg_class = "success";
                        $member_id = $new_id;
                        $is_edit = true; // now it exists
                    } else {
                        $message = "❌ Error inserting: " . $stmt->error;
                        $msg_class = "error";
                    }
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) { // Duplicate entry
                        $message = "❌ Error: This phone number is already registered.";
                    } else {
                        $message = "❌ Database Error: " . $e->getMessage();
                    }
                    $msg_class = "error";
                }
            } else {
                $message = "❌ SQL Error (insert): " . $mysqli->error;
                $msg_class = "error";
            }
        }
    }
}

$chapter_for_form = isset($_POST['chapter_id']) ? (int) $_POST['chapter_id'] : $chapter_id;
$chapterPickList = [];
if (strtoupper($zone) === 'ADMIN') {
    $qx = $mysqli->query('SELECT chapter_id, chapter_name, zone FROM b4b_chapters ORDER BY zone ASC, chapter_name ASC');
    if ($qx) {
        while ($r = $qx->fetch_assoc()) {
            $chapterPickList[] = $r;
        }
        $qx->free();
    }
} else {
    $ezUse = ($member_zone !== '') ? $member_zone : $zone;
    if ($ezUse !== '') {
        $cq = $mysqli->prepare('SELECT chapter_id, chapter_name, zone FROM b4b_chapters WHERE UPPER(TRIM(zone)) = UPPER(?) ORDER BY chapter_name ASC');
        if ($cq) {
            $cq->bind_param('s', $ezUse);
            $cq->execute();
            $rs = $cq->get_result();
            while ($r = $rs->fetch_assoc()) {
                $chapterPickList[] = $r;
            }
            $cq->close();
        }
    }
}
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title><?= $is_edit ? 'Edit Member' : 'Add New Member' ?></title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #eef1f7;
            padding: 30px;
        }

        .container {
            max-width: 700px;
            margin: auto;
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 0 12px rgba(0, 0, 0, 0.1);
        }

        h2 {
            margin-bottom: 20px;
            text-align: center;
        }

        label {
            font-weight: bold;
            display: block;
            margin-bottom: 5px;
            color: #333;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        button {
            margin-top: 20px;
            background: #007BFF;
            color: #fff;
            padding: 12px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
        }

        button:hover {
            background: #005fbd;
        }

        .message {
            margin-top: 15px;
            padding: 10px;
            border-radius: 6px;
            font-weight: bold;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .back-link {
            display: block;
            margin-top: 20px;
            text-align: center;
        }

        .id-label {
            font-size: 0.9em;
            color: #555;
        }
    </style>
</head>

<body>

    <div class="container">

        <h2><?= $is_edit ? 'Edit Guest Member' : 'Add New Guest /Member' ?></h2>

        <?php if ($message): ?>
            <div class="message <?= $msg_class ?? '' ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <!-- Hidden field to know if this is update or insert -->
            <input type="hidden" name="member_id" value="<?= htmlspecialchars($member_id) ?>">
            <!-- Keep existing URLs if no new files are uploaded -->
            <input type="hidden" name="photo_url" value="<?= htmlspecialchars($photo_url) ?>">
            <input type="hidden" name="company_logo" value="<?= htmlspecialchars($company_logo) ?>">

            <?php if ($is_edit && $member_id): ?>
                <div class="id-label">Editing Member ID: <?= htmlspecialchars($member_id) ?></div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label>First Name *</label>
                    <input type="text" id="first_name" name="first_name" required value="<?= htmlspecialchars($first_name) ?>">
                </div>

                <div class="form-group">
                    <label>Last Name</label>
                    <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($last_name) ?>">
                </div>

                <div class="form-group">
                    <label>Member Name</label>
                    <input type="text" id="member_name" name="member_name" required value="<?= htmlspecialchars($member_name) ?>" readonly>
                </div>

                <div class="form-group">
                    <label>Business Name *</label>
                    <input type="text" name="company" required value="<?= htmlspecialchars($company) ?>">
                </div>

                <div class="form-group">
                    <label>Business Area *</label>
                    <input type="text" name="business_area" required value="<?= htmlspecialchars($business_area) ?>">
                </div>

                <div class="form-group">
                    <label>Industry (ISCW segment)</label>
                    <select name="industry">
                        <option value="">— Select industry —</option>
                        <?php foreach ($industrySegments as $seg): ?>
                            <option value="<?= (int) $seg['segment_id'] ?>"
                                <?= $industryId === (int) $seg['segment_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($seg['segment_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="text" name="phone_number" value="<?= htmlspecialchars($phone_number) ?>">
                </div>

                <div class="form-group">
                    <label>Email Address *</label>
                    <input type="email" name="email_address" required value="<?= htmlspecialchars($email_address) ?>">
                </div>

                <div class="form-group">
                    <label>Profile Photo</label>
                    <?php if ($photo_url && $photo_url !== "uploads/10_profile_photo_1766063605.jpg"): ?>
                        <div><img src="<?= htmlspecialchars($photo_url) ?>" alt="Profile"
                                style="max-height: 50px; margin-bottom: 5px;"></div>
                    <?php endif; ?>
                    <input type="file" name="profile_photo" accept=" image/*">
                </div>

                <div class="form-group">
                    <label>Company Logo</label>
                    <?php if ($company_logo && $company_logo !== "uploads/10_company_logo_1766063582.png"): ?>
                        <div><img src="<?= htmlspecialchars($company_logo) ?>" alt="Logo"
                                style="max-height: 50px; margin-bottom: 5px;"></div>
                    <?php endif; ?>
                    <input type="file" name="company_logo_file" accept="image/*">
                </div>

                <div class="form-group">
                    <label>Date of Joining</label>
                    <input type="date" name="date_of_joining" value="<?= htmlspecialchars($date_of_joining) ?>">
                </div>

                <div class="form-group">
                    <label>Date of Exit</label>
                    <input type="date" name="date_of_exit" value="<?= htmlspecialchars($date_of_exit) ?>">
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="member_status">
                        <option value="0" <?= $member_status == 0 ? 'selected' : '' ?>>Active</option>
                        <option value="1" <?= $member_status == 1 ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>

                <?php if (!empty($chapterPickList)): ?>
                <div class="form-group full-width">
                    <label>Chapter (optional, same zone)</label>
                    <select name="chapter_id">
                        <option value="0">— No chapter —</option>
                        <?php foreach ($chapterPickList as $cp): ?>
                            <option value="<?= (int) $cp['chapter_id'] ?>"
                                <?= ($chapter_for_form === (int) $cp['chapter_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cp['chapter_name']) ?>
                                <?php if (!empty($cp['zone'])): ?>
                                    (<?= htmlspecialchars($cp['zone'] ?? '') ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group full-width">
                    <label>Service Provided *</label>
                    <textarea name="service_provided" rows="3"
                        required><?= htmlspecialchars($service_provided) ?></textarea>
                </div>
            </div>

            <button type="submit" class="full-width"><?= $is_edit ? 'Update Member' : 'Add Member' ?></button>
        </form>

        <a href="members.php" class="back-link">⬅ Back to Members List</a>
    </div>

</body>
<script>
(() => {
    const firstEl = document.getElementById('first_name');
    const lastEl = document.getElementById('last_name');
    const fullEl = document.getElementById('member_name');
    if (!firstEl || !lastEl || !fullEl) return;
    const sync = () => {
        fullEl.value = (firstEl.value + ' ' + lastEl.value).replace(/\s+/g, ' ').trim();
    };
    firstEl.addEventListener('input', sync);
    lastEl.addEventListener('input', sync);
    sync();
})();
</script>

</html>