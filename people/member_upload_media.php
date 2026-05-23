<?php
// member_upload_media.php
require 'members_db.php'; // $mysqli

$message = '';
$member = null;

// Auto-lookup when arriving from members list via GET params
if ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['id']) || isset($_GET['phone']))) {
    $input_member_id = trim($_GET['id'] ?? '');
    $input_phone     = trim($_GET['phone'] ?? '');

    if ($input_member_id !== '') {
        // Detect if it's a registered ID (e.g. B4BC-00042) or numeric
        if (is_numeric($input_member_id)) {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name, company, photo_url, company_logo
                FROM b4b_members WHERE member_id = ? LIMIT 1
            ");
            $mid_int = (int)$input_member_id;
            $lookup_stmt->bind_param("i", $mid_int);
        } else {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name, company, photo_url, company_logo
                FROM b4b_members WHERE member_registered_id = ? LIMIT 1
            ");
            $lookup_stmt->bind_param("s", $input_member_id);
        }
    } else {
        $lookup_stmt = $mysqli->prepare("
            SELECT member_id, member_name, company, photo_url, company_logo
            FROM b4b_members WHERE phone_number = ? LIMIT 1
        ");
        $lookup_stmt->bind_param("s", $input_phone);
    }
    $lookup_stmt->execute();
    $member = $lookup_stmt->get_result()->fetch_assoc();
    $lookup_stmt->close();
    if (!$member) $message = "No member found with the given details.";
}

// Handle member lookup + upload (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input_member_id = trim($_POST['member_id'] ?? '');
    $input_phone     = trim($_POST['phone_number'] ?? '');

    if ($input_member_id === '' && $input_phone === '') {
        $message = "Please enter either Member ID or Phone Number.";
    }
    else {
        // 1. Resolve member
        if ($input_member_id !== '') {
        if (is_numeric($input_member_id)) {
            $member_id_int = (int)$input_member_id;
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name, company, photo_url, company_logo
                FROM b4b_members WHERE member_id = ? LIMIT 1
            ");
            $lookup_stmt->bind_param("i", $member_id_int);
        } else {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name, company, photo_url, company_logo
                FROM b4b_members WHERE member_registered_id = ? LIMIT 1
            ");
            $lookup_stmt->bind_param("s", $input_member_id);
        }
    }
        else {
            $lookup_stmt = $mysqli->prepare("
                SELECT member_id, member_name, company, photo_url, company_logo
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
        }
        else {
            $member_id = (int)$member['member_id'];

            // 2. Handle file uploads if member found
            $upload_dir = __DIR__ . '/uploads'; // filesystem path
            $upload_url = 'uploads'; // URL path

            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }

            $allowed_ext = ['jpg', 'jpeg', 'png', 'gif'];
            $updates = [];
            $params = [];

            // Helper to process one image field
            $process_image = function ($field, $targetColumn, $blobColumn) use ($member_id, $upload_dir, $upload_url, $allowed_ext, &$updates, &$params) {
                if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
                    return;
                }
                if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException("Error uploading file for $field.");
                }

                $name = $_FILES[$field]['name'];
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed_ext, true)) {
                    throw new RuntimeException("Invalid file type for $field. Only JPG, PNG, GIF allowed.");
                }

                // Save file to disk
                $new_name = $member_id . '_' . $field . '_' . time() . '.' . $ext;
                $dest_path = $upload_dir . '/' . $new_name;
                $dest_url  = $upload_url . '/' . $new_name;

                if (!move_uploaded_file($_FILES[$field]['tmp_name'], $dest_path)) {
                    throw new RuntimeException("Failed to move uploaded file for $field.");
                }

                // Queue file URL update
                $updates[] = "$targetColumn = ?";
                $params[]  = $dest_url;

                // Also store binary blob in DB
                global $mysqli;
                $binary_data = file_get_contents($dest_path);
                if ($binary_data !== false) {
                    $blob_stmt = $mysqli->prepare("UPDATE b4b_members SET $blobColumn = ? WHERE member_id = ?");
                    $null = null;
                    $blob_stmt->bind_param("bi", $null, $member_id);
                    $blob_stmt->send_long_data(0, $binary_data);
                    $blob_stmt->execute();
                    $blob_stmt->close();
                }
            };

            try {
                $hasUpload = false;

                // Profile photo (maps to photo_url + profile_photo blob)
                $process_image('profile_photo', 'photo_url', 'profile_photo');
                // Company logo (maps to company_logo + logo_image blob)
                $process_image('company_logo', 'company_logo', 'logo_image');

                if (!empty($updates)) {
                    $hasUpload = true;
                    $sql = "UPDATE b4b_members SET " . implode(', ', $updates) . " WHERE member_id = ?";
                    $params[] = $member_id;

                    // Build types string
                    $types = str_repeat('s', count($params) - 1) . 'i';

                    $stmt = $mysqli->prepare($sql);
                    $stmt->bind_param($types, ...$params);
                    $stmt->execute();
                    $stmt->close();

                    $message = "Images uploaded and profile updated successfully.";
                }
                else {
                    if ($message === '') {
                        $message = "Member found. Please choose files to upload.";
                    }
                }
            }
            catch (RuntimeException $e) {
                $message = $e->getMessage();
            }

            // Reload member info after update
            if ($member) {
                $stmt = $mysqli->prepare("
                    SELECT member_id, member_name, company, photo_url, company_logo
                    FROM b4b_members
                    WHERE member_id = ?
                ");
                $stmt->bind_param("i", $member_id);
                $stmt->execute();
                $res = $stmt->get_result();
                $member = $res->fetch_assoc();
                $stmt->close();
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Upload Logo & Profile Photo</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Optional Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <h1 class="mb-4">Upload Logo & Profile Photo</h1>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php
endif; ?>

    <div class="card mb-4">
        <div class="card-header">
            Find Your Member Profile
        </div>
        <div class="card-body">
            <form method="post" action="" enctype="multipart/form-data" class="row g-3">
                <div class="col-md-4">
                    <label for="member_id" class="form-label">Member Registered ID</label>
                    <input type="text" name="member_id" id="member_id" class="form-control"
                           placeholder="e.g. B4BC-00042"
                           value="<?= htmlspecialchars($input_member_id ?? $_GET['id'] ?? '') ?>">
                    <div class="form-text">
                        You may leave this empty if you prefer to use your phone number.
                    </div>
                </div>

                <div class="col-md-4">
                    <label for="phone_number" class="form-label">Phone Number</label>
                    <input type="text" name="phone_number" id="phone_number" class="form-control"
                           placeholder="Enter registered phone (optional)"
                           value="<?= htmlspecialchars($input_phone ?? $_GET['phone'] ?? '') ?>">
                    <div class="form-text">
                        Enter either Member ID or Phone Number. If both are filled, Member ID is used.
                    </div>
                </div>

                <div class="col-12">
                    <hr>
                </div>

                <div class="col-md-6">
                    <label for="profile_photo" class="form-label">Profile Photo</label>
                    <input type="file" name="profile_photo" id="profile_photo"
                           class="form-control" accept="image/*">
                    <div class="form-text">
                        Optional. JPG, PNG, or GIF.
                    </div>
                </div>

                <div class="col-md-6">
                    <label for="company_logo" class="form-label">Company Logo</label>
                    <input type="file" name="company_logo" id="company_logo"
                           class="form-control" accept="image/*">
                    <div class="form-text">
                        Optional. JPG, PNG, or GIF.
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Upload</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($member): ?>
        <div class="card">
            <div class="card-header">
                Current Member Profile
            </div>
            <div class="card-body">
                <p><strong>ID:</strong> <?php echo (int)$member['member_id']; ?></p>
                <p><strong>Name:</strong> <?php echo htmlspecialchars($member['member_name']); ?></p>
                <p><strong>Company:</strong> <?php echo htmlspecialchars($member['company']); ?></p>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <h6>Profile Photo</h6>
                        <?php if (!empty($member['photo_url'])): ?>
                            <img src="<?php echo htmlspecialchars($member['photo_url']); ?>"
                                 alt="Profile Photo" class="img-fluid rounded">
                        <?php
    else: ?>
                            <p class="text-muted">No profile photo uploaded yet.</p>
                        <?php
    endif; ?>
                    </div>
                    <div class="col-md-6 mb-3">
                        <h6>Company Logo</h6>
                        <?php if (!empty($member['company_logo'])): ?>
                            <img src="<?php echo htmlspecialchars($member['company_logo']); ?>"
                                 alt="Company Logo" class="img-fluid">
                        <?php
    else: ?>
                            <p class="text-muted">No logo uploaded yet.</p>
                        <?php
    endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php
endif; ?>
</div>

<!-- Optional Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
