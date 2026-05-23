<?php
/**
 * CLI helper: create event registrations by matching business names from CSV.
 *
 * Usage:
 *   php people/event_registration_restore_business_from_csv.php [csv_path] [event_id]
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from CLI.\n");
    exit(1);
}

require __DIR__ . '/members_db.php';

$csvPath = $argv[1] ?? (__DIR__ . '/../extracted_members.csv');
$eventId = isset($argv[2]) ? (int)$argv[2] : 23;

if (!is_file($csvPath)) {
    fwrite(STDERR, "CSV file not found: {$csvPath}\n");
    exit(1);
}

function ensure_restore_business_log_table(mysqli $mysqli): void
{
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_event_registration_restore_business_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            event_id INT(11) NOT NULL,
            search_business_name VARCHAR(255) NOT NULL,
            member_id INT(11) DEFAULT NULL,
            phone_number VARCHAR(64) DEFAULT NULL,
            member_name VARCHAR(255) DEFAULT NULL,
            member_company VARCHAR(255) DEFAULT NULL,
            action VARCHAR(32) NOT NULL,
            detail VARCHAR(512) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_event_created (event_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function normalize_business_name(string $raw): ?string
{
    $s = trim($raw);
    if ($s === '') {
        return null;
    }
    $s = preg_replace('/\s+/u', ' ', $s);
    if ($s === null) {
        return null;
    }
    return trim($s);
}

function read_business_names_from_csv(string $path): array
{
    $h = fopen($path, 'rb');
    if ($h === false) {
        return [];
    }

    $header = fgetcsv($h);
    if (!is_array($header)) {
        fclose($h);
        return [];
    }

    $businessIdx = null;
    foreach ($header as $idx => $col) {
        $key = mb_strtolower(trim((string)$col));
        if ($key === 'business name' || $key === 'business_name') {
            $businessIdx = (int)$idx;
            break;
        }
    }
    if ($businessIdx === null) {
        fclose($h);
        return [];
    }

    $map = [];
    while (($row = fgetcsv($h)) !== false) {
        $raw = isset($row[$businessIdx]) ? (string)$row[$businessIdx] : '';
        $n = normalize_business_name($raw);
        if ($n === null) {
            continue;
        }
        $map[mb_strtolower($n)] = $n;
    }
    fclose($h);
    $names = array_values($map);
    sort($names);
    return $names;
}

function log_restore_business_row(
    mysqli $mysqli,
    int $eventId,
    string $searchBusinessName,
    ?int $memberId,
    ?string $phone,
    ?string $memberName,
    ?string $memberCompany,
    string $action,
    ?string $detail
): void {
    $st = $mysqli->prepare("
        INSERT INTO b4b_event_registration_restore_business_log
            (event_id, search_business_name, member_id, phone_number, member_name, member_company, action, detail)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$st) {
        return;
    }
    $mid = $memberId;
    $ph = $phone;
    $nm = $memberName;
    $mc = $memberCompany;
    $dt = $detail;
    $st->bind_param('isisssss', $eventId, $searchBusinessName, $mid, $ph, $nm, $mc, $action, $dt);
    $st->execute();
    $st->close();
}

ensure_restore_business_log_table($mysqli);
$names = read_business_names_from_csv($csvPath);
if (!$names) {
    fwrite(STDERR, "No business names found in CSV: {$csvPath}\n");
    exit(1);
}

$inserted = 0;
$skipped = 0;
$notFound = 0;
$errors = 0;
$duplicateInput = 0;
$processedMembers = [];

$lookupExact = $mysqli->prepare("
    SELECT member_id, member_name, phone_number, company
    FROM b4b_members
    WHERE LOWER(TRIM(company)) = LOWER(TRIM(?))
");
$lookupLike = $mysqli->prepare("
    SELECT member_id, member_name, phone_number, company
    FROM b4b_members
    WHERE LOWER(company) LIKE CONCAT('%', LOWER(?), '%')
    ORDER BY member_id ASC
    LIMIT 5
");
$lookupContained = $mysqli->prepare("
    SELECT member_id, member_name, phone_number, company
    FROM b4b_members
    WHERE ? LIKE CONCAT('%', LOWER(company), '%')
    ORDER BY CHAR_LENGTH(company) DESC, member_id ASC
    LIMIT 5
");
$checkReg = $mysqli->prepare("
    SELECT registration_id
    FROM b4b_event_registrations
    WHERE event_id = ? AND member_id = ?
    LIMIT 1
");
$insertReg = $mysqli->prepare("
    INSERT INTO b4b_event_registrations (event_id, member_id, registration_status, role)
    VALUES (?, ?, 'registered', 'member')
");

if (!$lookupExact || !$lookupLike || !$lookupContained || !$checkReg || !$insertReg) {
    fwrite(STDERR, "Statement preparation failed: " . $mysqli->error . "\n");
    exit(1);
}

foreach ($names as $businessName) {
    $lookupExact->bind_param('s', $businessName);
    $lookupExact->execute();
    $res = $lookupExact->get_result();
    $matches = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $matches[] = $row;
        }
    }

    if (empty($matches)) {
        $lookupLike->bind_param('s', $businessName);
        $lookupLike->execute();
        $resLike = $lookupLike->get_result();
        if ($resLike) {
            while ($row = $resLike->fetch_assoc()) {
                $matches[] = $row;
            }
        }
    }

    if (empty($matches)) {
        $lineLower = mb_strtolower($businessName);
        $lookupContained->bind_param('s', $lineLower);
        $lookupContained->execute();
        $resContained = $lookupContained->get_result();
        if ($resContained) {
            while ($row = $resContained->fetch_assoc()) {
                $matches[] = $row;
            }
        }
    }

    if (empty($matches)) {
        log_restore_business_row($mysqli, $eventId, $businessName, null, null, null, null, 'not_found', 'No member company match');
        $notFound++;
        continue;
    }

    foreach ($matches as $row) {
        $memberId = (int)$row['member_id'];
        $phone = (string)($row['phone_number'] ?? '');
        $memberName = (string)($row['member_name'] ?? '');
        $memberCompany = (string)($row['company'] ?? '');
        $memberKey = (string)$memberId;

        if (isset($processedMembers[$memberKey])) {
            $duplicateInput++;
            log_restore_business_row(
                $mysqli,
                $eventId,
                $businessName,
                $memberId,
                $phone,
                $memberName,
                $memberCompany,
                'skipped_duplicate_input',
                'Member matched by multiple input business names in this run'
            );
            continue;
        }
        $processedMembers[$memberKey] = true;

        $checkReg->bind_param('ii', $eventId, $memberId);
        $checkReg->execute();
        $existingRes = $checkReg->get_result();
        $existing = $existingRes ? $existingRes->fetch_assoc() : null;
        if ($existing) {
            $skipped++;
            log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $memberName, $memberCompany, 'skipped_exists', null);
            continue;
        }

        $insertReg->bind_param('ii', $eventId, $memberId);
        if ($insertReg->execute()) {
            $inserted++;
            log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $memberName, $memberCompany, 'inserted', null);
        } else {
            $errors++;
            log_restore_business_row($mysqli, $eventId, $businessName, $memberId, $phone, $memberName, $memberCompany, 'error', $insertReg->error);
        }
    }
}

$lookupExact->close();
$lookupLike->close();
$lookupContained->close();
$checkReg->close();
$insertReg->close();

echo "CSV: {$csvPath}\n";
echo "Event ID: {$eventId}\n";
echo "Business names: " . count($names) . "\n";
echo "Inserted: {$inserted}\n";
echo "Skipped exists: {$skipped}\n";
echo "Not found: {$notFound}\n";
echo "Skipped duplicate_input: {$duplicateInput}\n";
echo "Errors: {$errors}\n";
exit(0);

