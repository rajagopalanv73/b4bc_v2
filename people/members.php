<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

//require_once 'no_cache.php';


if (empty($_SESSION['b4bc_user'])) {
    header('Location: ..\index.php');
    exit;
}
//$currentUser = $_SESSION['b4bc_user'];

$username = $_SESSION['b4bc_user'] ?? '';   // e.g. "b4bc_admin"
//echo $username;
$parts = explode('_', $username);
$zone = $parts[1] ?? '';                // "admin", "chennai", ...
$zone = isset($parts[1]) ? strtoupper($parts[1]) : '';
//if ($zone === 'ADMIN') {
//    $zone = '';
//}

if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ..\index.php');
    exit;
}

require __DIR__ . '/members_db.php'; // adjust path if needed
require_once __DIR__ . '/industry_segment_schema.php';
b4b_industry_segment_ensure_schema($mysqli);

$search = trim((string) ($_GET['search'] ?? $_POST['search'] ?? ''));
$zoneFilter = ($zone === 'ADMIN')
    ? trim((string) ($_GET['zone_filter'] ?? $_POST['zone_filter'] ?? ''))
    : '';
$flashMessage = trim((string) ($_GET['msg'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_industry') {
    $memberId = (int) ($_POST['member_id'] ?? 0);
    $postedIndustry = $_POST['industry'] ?? '';

    if ($memberId <= 0) {
        $flashMessage = 'Invalid member.';
    } elseif ($postedIndustry !== '' && $postedIndustry !== null) {
        $segmentId = b4b_industry_normalize_segment_id($mysqli, $postedIndustry);
        if ($segmentId === null) {
            $flashMessage = 'Please select a valid industry segment.';
        } else {
            $st = $mysqli->prepare('UPDATE b4b_members SET industry = ? WHERE member_id = ?');
            if ($st) {
                $st->bind_param('ii', $segmentId, $memberId);
                if ($st->execute()) {
                    $flashMessage = 'Industry updated.';
                } else {
                    $flashMessage = 'Could not update industry.';
                }
                $st->close();
            }
        }
    } else {
        $st = $mysqli->prepare('UPDATE b4b_members SET industry = NULL WHERE member_id = ?');
        if ($st) {
            $st->bind_param('i', $memberId);
            if ($st->execute()) {
                $flashMessage = 'Industry cleared.';
            } else {
                $flashMessage = 'Could not update industry.';
            }
            $st->close();
        }
    }

    $redirectParams = [];
    if ($search !== '') {
        $redirectParams['search'] = $search;
    }
    if ($zoneFilter !== '') {
        $redirectParams['zone_filter'] = $zoneFilter;
    }
    if ($flashMessage !== '') {
        $redirectParams['msg'] = $flashMessage;
    }
    $redirect = 'members.php' . ($redirectParams ? '?' . http_build_query($redirectParams) : '');
    header('Location: ' . $redirect);
    exit;
}

if (isset($_GET['delete']) && ctype_digit($_GET['delete'])) {
    $memberId = (int) $_GET['delete'];
    $mysqli->query("UPDATE b4b_members SET member_status = 1 WHERE member_id = $memberId");
}

// Fetch distinct zones for admin dropdown
$availableZones = [];
if ($zone === 'ADMIN') {
    $zRes = $mysqli->query("SELECT DISTINCT member_zone FROM b4b_members WHERE member_zone != '' ORDER BY member_zone ASC");
    while ($zRow = $zRes->fetch_assoc()) {
        $availableZones[] = $zRow['member_zone'];
    }
}

// Build WHERE conditions
$conditions = [];
$like = '';
if ($search !== '') {
    $like = '%' . $mysqli->real_escape_string($search) . '%';
    $conditions[] = "(member_name LIKE '$like' OR company LIKE '$like')";
}
if ($zone !== 'ADMIN') {
    // Non-admin: always filter by own zone
    $conditions[] = "UPPER(member_zone) = '$zone'";
} elseif ($zoneFilter !== '') {
    // Admin with dropdown selection
    $safeZone = $mysqli->real_escape_string($zoneFilter);
    $conditions[] = "UPPER(member_zone) = UPPER('$safeZone')";
}

$whereClause = count($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
$sql = "SELECT * FROM b4b_members $whereClause ORDER BY member_name ASC";

$result = $mysqli->query($sql);
if (!$result) {
    die("DB Error: " . $mysqli->error);
}

$industrySegments = b4b_industry_segment_active_list($mysqli);
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>B4BC Members List</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #eef1f7;
            padding: 20px;
        }

        h1 {
            margin-bottom: 10px;
        }

        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .btn {
            display: inline-block;
            padding: 8px 14px;
            background: #007BFF;
            color: #fff;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
        }

        .btn:hover {
            background: #005fbd;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 0 8px rgba(0, 0, 0, 0.1);
        }

        th,
        td {
            padding: 10px;
            border-bottom: 1px solid #ddd;
            font-size: 14px;
            vertical-align: top;
        }

        th {
            background: #f0f3fa;
            text-align: left;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .actions a {
            margin-right: 4px;
            white-space: nowrap;
        }

        .small {
            font-size: 12px;
            color: #555;
        }

        .nowrap {
            white-space: nowrap;
        }

        .industry-select {
            min-width: 11rem;
            max-width: 14rem;
            font-size: 12px;
            padding: 4px 6px;
            border-radius: 4px;
            border: 1px solid #ccc;
        }

        .flash-msg {
            background: #d4edda;
            color: #155724;
            padding: 8px 12px;
            border-radius: 6px;
            margin-bottom: 12px;
            font-size: 14px;
        }

        .icon-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 16px;
            border: 1px solid #d0d7e2;
            background: #fff;
            color: #334155;
        }

        .icon-action:hover {
            background: #f1f5f9;
        }

        .icon-action.delete {
            border-color: #fecaca;
            color: #b91c1c;
        }

        .icon-action.delete:hover {
            background: #fef2f2;
        }
    </style>
</head>

<body>

    <div class="top-bar">
        <h1>B4Bc Members</h1>
        <a href="dashboard.php" class="btn" style="background:#6c757d; margin-left:auto;">← Back to Dashboard</a>
    </div>
    <!-- QUICK PRESENT FORM -->
    <div style="margin: 15px 0; padding: 12px; background: #fff; border-radius: 8px;
            box-shadow: 0 0 6px rgba(0,0,0,0.08); display:flex; align-items:center; justify-content:space-between;">

        <form name="present_form" action="slideshow.php" method="GET" target="projector"
            style="display:flex; align-items:center;">

            <label for="mid" style="margin-right:10px; font-weight:bold;">
                Present Member ID:
            </label>

            <input type="text" id="mid" name="id" required
                placeholder="Enter Member Registration ID or Phone number or ID" style="padding:8px 10px; font-size:14px; width:120px; border-radius:6px;
                      border:1px solid #ccc; margin-right:10px;">

            <button type="submit" style="padding:8px 16px; background:#28a745; color:white; border:none;
                       border-radius:6px; cursor:pointer;">🎥 View Card</button>
            <h5>&nbsp;&nbsp;&nbsp;Logged user: <?php echo $_SESSION['b4bc_user']; ?></h5>
            <div style="display:flex; align-items:center; gap:12px; margin-left:24px;">
                <a href="add_member.php" class="btn">➕ Add New Member</a>
                <a href="upload_b4b_members.php" class="btn">Upload b4b Members CSV</a>
            </div>
        </form>

        <form name="search_form" method="get" class="mb-3">
            <div class="input-group" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                <label for="search"></label>
                <input type="text" name="search" id="search" class="form-control"
                    placeholder="Search by Member or Company" value="<?= htmlspecialchars($search) ?>" style="padding:8px 10px; font-size:14px; width:220px; border-radius:6px; border:1px solid #ccc;">
                <?php if ($zone === 'ADMIN'): ?>
                <select name="zone_filter" id="zone_filter" style="padding:8px 10px; font-size:14px; border-radius:6px; border:1px solid #ccc;">
                    <option value="">-- All Zones --</option>
                    <?php foreach ($availableZones as $z): ?>
                        <option value="<?= htmlspecialchars($z) ?>" <?= ($zoneFilter === $z) ? 'selected' : '' ?>>
                            <?= htmlspecialchars(ucwords(strtolower($z))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button class="btn btn-outline-secondary" type="submit">Search</button>
                <?php if ($search !== '' || $zoneFilter !== ''): ?>
                    <a href="members.php" class="btn btn-outline-light border">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div class="flash-msg"><?= htmlspecialchars($flashMessage) ?></div>
    <?php endif; ?>

    <p class="small">
        Click <strong>Present</strong> to show a member on the projector.<br>
        The link uses a fixed target window called <code>projector</code>, so the same projector tab is reused every
        time.<br>
        Change <strong>Industry</strong> from the dropdown to assign an ISCW segment (saves automatically).
    </p>

    <table>
        <thead>
            <tr>
                <th class="nowrap">Member ID</th>
                <th>Member Name</th>
                <th>Business Name</th>
                <th>Business Area</th>
                <th>Zone</th>
                <th>Industry</th>
                <th>Phone</th>
                <th>Email</th>
                <th class="nowrap">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td class="nowrap"><?= htmlspecialchars($row['member_registered_id']) ?></td>
                        <td><?= htmlspecialchars($row['member_name']) ?></td>
                        <td><?= htmlspecialchars($row['company']) ?></td>
                        <td><?= htmlspecialchars(mb_strimwidth($row['business_area'], 0, 40, '...')) ?></td>
                        <td><?= htmlspecialchars(ucwords(strtolower($row['member_zone'] ?? ''))) ?></td>
                        <td class="small">
                            <?php $memberIndustryId = (int) ($row['industry'] ?? 0); ?>
                            <form method="post" class="industry-form">
                                <input type="hidden" name="action" value="set_industry">
                                <input type="hidden" name="member_id" value="<?= (int) $row['member_id'] ?>">
                                <?php if ($search !== ''): ?>
                                    <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
                                <?php endif; ?>
                                <?php if ($zoneFilter !== ''): ?>
                                    <input type="hidden" name="zone_filter" value="<?= htmlspecialchars($zoneFilter) ?>">
                                <?php endif; ?>
                                <select name="industry" class="industry-select" title="Industry segment"
                                        onchange="this.form.submit()">
                                    <option value="">— Select industry —</option>
                                    <?php foreach ($industrySegments as $seg): ?>
                                        <option value="<?= (int) $seg['segment_id'] ?>"
                                            <?= $memberIndustryId === (int) $seg['segment_id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($seg['segment_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                        <td class="small nowrap"><?= htmlspecialchars((string)$row['phone_number']) ?></td>
                        <td class="small"><?= htmlspecialchars((string)$row['email_address']) ?></td>
                        <td class="actions nowrap">
                            <!-- Present on projector -->
                            <a class="icon-action" href="slideshow.php?id=<?= $row['member_id'] ?>" target="projector" title="View Card">
                                🎥
                            </a>

                            <!-- Edit member -->
                            <a class="icon-action" href="add_member.php?id=<?= $row['member_id'] ?>" title="Edit Member">
                                ✏️
                            </a>
                            <a href="members.php?delete=<?= urlencode($row['member_id']) ?>"
                                class="icon-action delete"
                                title="Mark Inactive"
                                onclick="return confirm('Mark this member as inactive?');">
                                🗑
                            </a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="9">No members found. Click "Add New Member" to create one.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

</body>

</html>