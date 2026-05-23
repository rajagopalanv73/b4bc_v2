<?php
// upload_b4b_members.php
require_once 'members_db.php';   // defines $mysqli

$message = '';
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    try {
        if ($_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('File upload error.');
        }

        $tmpName = $_FILES['csv_file']['tmp_name'];
        $name    = $_FILES['csv_file']['name'];

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'csv') {
            throw new Exception('Please upload a .csv file.');
        }

        $handle = fopen($tmpName, 'r');
        if (!$handle) {
            throw new Exception('Unable to open uploaded file.');
        }

        // Skip header row
        $header = fgetcsv($handle);
        if ($header === false) {
            throw new Exception('CSV looks empty.');
        }

        $rowNum   = 1;
        $inserted = 0;
        $skipped  = 0;

        while (($data = fgetcsv($handle)) !== false) {
            $rowNum++;

            // Map CSV columns to variables (keep as you already had)
            $member_registered_id    = trim($data[0] ?? '');
            $member_name             = trim($data[1] ?? '');
            $member_address1         = trim($data[2] ?? '');
            $member_address2         = trim($data[3] ?? '');
            $member_address3         = trim($data[4] ?? '');
            $member_city             = trim($data[5] ?? '');
            $member_state            = trim($data[6] ?? '');
            $member_country          = trim($data[7] ?? '');
            $member_company_address  = trim($data[8] ?? '');
            $company                 = trim($data[9] ?? '');
            $business_area           = trim($data[10] ?? '');
            $service_provided        = trim($data[11] ?? '');
            $phone_number            = trim($data[12] ?? '');
            $email_address           = trim($data[13] ?? '');
            $photo_url               = trim($data[14] ?? '');
            $company_logo            = trim($data[15] ?? '');
            $member_status           = trim($data[16] ?? '0');
            $member_zone             = trim($data[17] ?? '');

            // Fill missing important fields with ** Not Available **
            if ($member_name === '')    $member_name    = '** Not Available **';
            if ($company === '')        $company        = '** Not Available **';
            if ($business_area === '')  $business_area  = '** Not Available **';
            if ($service_provided === '') $service_provided = $business_area;
            if ($email_address === '')  $email_address  = '** Not Available **';
            if ($phone_number === '')   $phone_number   = '** Not Available **';
            if ($member_zone === '')    $member_zone    = '** Not Available **';

            // Generate member_registered_id: B4BC-00001 style based on max(member_id)+1
            $sqlMax = "SELECT IFNULL(MAX(member_id), 0) + 1 AS next_id FROM b4b_members";
            $resMax = $mysqli->query($sqlMax);
            if (!$resMax) {
                throw new Exception('Failed to get next member_id: ' . $mysqli->error);
            }
            $rowMax = $resMax->fetch_assoc();
            $next   = (int)$rowMax['next_id'];
            $member_registered_id = 'B4BC-' . str_pad((string)$next, 5, '0', STR_PAD_LEFT);

            // Normalize status
            $member_status_int = ($member_status === '' ? 0 : (int)$member_status);

            // Escape all values
            $mrid   = $mysqli->real_escape_string($member_registered_id);
            $nameEsc= $mysqli->real_escape_string($member_name);
            $addr1  = $mysqli->real_escape_string($member_address1);
            $addr2  = $mysqli->real_escape_string($member_address2);
            $addr3  = $mysqli->real_escape_string($member_address3);
            $city   = $mysqli->real_escape_string($member_city);
            $state  = $mysqli->real_escape_string($member_state);
            $country= $mysqli->real_escape_string($member_country);
            $compAddr = $mysqli->real_escape_string($member_company_address);
            $comp   = $mysqli->real_escape_string($company);
            $barea  = $mysqli->real_escape_string($business_area);
            $sprov  = $mysqli->real_escape_string($service_provided);
            $phone  = $mysqli->real_escape_string($phone_number);
            $email  = $mysqli->real_escape_string($email_address);
            $photo  = $mysqli->real_escape_string($photo_url);
            $clogo  = $mysqli->real_escape_string($company_logo);
            $zone   = $mysqli->real_escape_string($member_zone);

            // Simple INSERT using the same columns as the table
            $sqlInsert = "
                INSERT INTO b4b_members (
                    member_registered_id,
                    member_name,
                    member_address1,
                    member_address2,
                    member_address3,
                    member_city,
                    member_state,
                    member_country,
                    member_company_address,
                    company,
                    business_area,
                    service_provided,
                    phone_number,
                    email_address,
                    photo_url,
                    company_logo,
                    member_status,
                    member_zone
                ) VALUES (
                    '$mrid',
                    '$nameEsc',
                    '$addr1',
                    '$addr2',
                    '$addr3',
                    '$city',
                    '$state',
                    '$country',
                    '$compAddr',
                    '$comp',
                    '$barea',
                    '$sprov',
                    '$phone',
                    '$email',
                    '$photo',
                    '$clogo',
                    $member_status_int,
                    '$zone'
                )
            ";

            try {
                if (!$mysqli->query($sqlInsert)) {
                    throw new Exception("Row $rowNum insert failed: " . $mysqli->error);
                }
                $inserted++;
            } catch (Exception $e) {
                $skipped++;
                $errors[] = $e->getMessage();
            }
        }

        fclose($handle);
        $message = "Import completed. Inserted: $inserted, Skipped: $skipped";

    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>b4b_members CSV Upload</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Upload b4b_members CSV</h5>
                </div>
                <div class="card-body">
                    <?php if ($message): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $err): ?>
                                    <li><?= htmlspecialchars($err) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" enctype="multipart/form-data" class="mt-3">
                        <div class="mb-3">
                            <label for="csv_file" class="form-label">Choose CSV file</label>
                            <input class="form-control" type="file" id="csv_file" name="csv_file" accept=".csv" required>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            Upload &amp; Import
                        </button>
                        <a href="members.php" class="btn btn-secondary ms-2">Back to Members</a>
                    </form>

                    <hr>

                    <h6>Expected CSV Header</h6>
                    <pre class="small bg-light p-2 border">
member_registered_id,member_name,member_address1,member_address2,member_address3,member_city,member_state,member_country,member_company_address,company,business_area,service_provided,phone_number,email_address,photo_url,company_logo,member_status,member_zone
                    </pre>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
