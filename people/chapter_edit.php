<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/chapter_schema.php';
require_once __DIR__ . '/member_chapter_audit_db.php';
b4b_chapter_ensure_schema($mysqli);
b4bc_ensure_member_chapter_audit_tables($mysqli);

$username = $_SESSION['b4bc_user'] ?? '';
$parts = explode('_', $username);
$userZone = isset($parts[1]) ? strtoupper($parts[1]) : '';
$isAdmin = ($userZone === 'ADMIN');

$chapter_id = isset($_GET['chapter_id']) ? (int) $_GET['chapter_id'] : 0;
$is_new = $chapter_id <= 0;

$message = '';
$chapter = [
    'chapter_name' => '',
    'zone' => '',
    'address' => '',
    'created_at' => '',
];

// Zones master list
$availableZones = [];
$zRes = $mysqli->query("SELECT zone_name FROM b4b_zones ORDER BY zone_name ASC");
if ($zRes) {
    while ($zRow = $zRes->fetch_assoc()) {
        $availableZones[] = $zRow['zone_name'];
    }
    $zRes->free();
}

if (!$is_new) {
    $st = $mysqli->prepare('SELECT chapter_id, chapter_name, zone, address, created_at FROM b4b_chapters WHERE chapter_id = ? LIMIT 1');
    $st->bind_param('i', $chapter_id);
    $st->execute();
    $res = $st->get_result();
    $row = $res->fetch_assoc();
    $st->close();
    if (!$row) {
        die('Chapter not found.');
    }
    $chapter = $row;
    if (!$isAdmin && !b4b_zone_matches($chapter['zone'], $userZone)) {
        die('You do not have access to this chapter.');
    }
}

// ----- POST -----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_chapter') {
        $chapter_name = trim($_POST['chapter_name'] ?? '');
        $zoneInput = trim($_POST['zone'] ?? '');
        $zoneNewInput = trim($_POST['zone_new'] ?? '');
        $address = trim($_POST['address'] ?? '');
        if ($zoneNewInput !== '') {
            $zoneInput = b4b_zone_normalize($zoneNewInput);
        } else {
            $zoneInput = b4b_zone_normalize($zoneInput);
        }
        if ($chapter_name === '' || $zoneInput === '') {
            $message = 'Chapter name and zone are required.';
        } else {
            $zoneIns = $mysqli->prepare('INSERT IGNORE INTO b4b_zones (zone_name) VALUES (?)');
            if ($zoneIns) {
                $zoneIns->bind_param('s', $zoneInput);
                $zoneIns->execute();
                $zoneIns->close();
            }
            if ($is_new) {
                $ins = $mysqli->prepare('INSERT INTO b4b_chapters (chapter_name, zone, address) VALUES (?, ?, ?)');
                $ins->bind_param('sss', $chapter_name, $zoneInput, $address);
                if ($ins->execute()) {
                    $chapter_id = (int) $ins->insert_id;
                    $ins->close();
                    header('Location: chapter_edit.php?chapter_id=' . $chapter_id . '&msg=' . rawurlencode('Chapter created.'));
                    exit;
                }
                $message = 'Could not save: ' . htmlspecialchars($mysqli->error);
                $ins->close();
            } else {
                $upd = $mysqli->prepare('UPDATE b4b_chapters SET chapter_name = ?, zone = ?, address = ? WHERE chapter_id = ?');
                $upd->bind_param('sssi', $chapter_name, $zoneInput, $address, $chapter_id);
                if ($upd->execute()) {
                    $message = 'Chapter updated.';
                    $chapter['chapter_name'] = $chapter_name;
                    $chapter['zone'] = $zoneInput;
                    $chapter['address'] = $address;
                } else {
                    $message = 'Could not update: ' . htmlspecialchars($mysqli->error);
                }
                $upd->close();
            }
        }
    } elseif (!$is_new && $action === 'add_leadership') {
        $position_type_id = (int) ($_POST['position_type_id'] ?? 0);
        $member_id = (int) ($_POST['member_id'] ?? 0);
        $start_date = trim($_POST['start_date'] ?? '');
        $close_previous = isset($_POST['close_previous']);
        if ($position_type_id <= 0 || $member_id <= 0 || $start_date === '') {
            $message = 'Role, member, and start date are required for leadership.';
        } else {
            $mst = $mysqli->prepare('SELECT member_id, member_zone, member_status FROM b4b_members WHERE member_id = ? LIMIT 1');
            $mst->bind_param('i', $member_id);
            $mst->execute();
            $mem = $mst->get_result()->fetch_assoc();
            $mst->close();
            if (!$mem || !b4b_member_row_is_active($mem) || !b4b_zone_matches($mem['member_zone'] ?? '', $chapter['zone'])) {
                $message = 'Member must be active and in the same zone as this chapter.';
            } else {
                $mysqli->begin_transaction();
                try {
                    if ($close_previous) {
                        $sd = new DateTimeImmutable($start_date);
                        $endPrev = $sd->modify('-1 day')->format('Y-m-d');
                        $cl = $mysqli->prepare('
                            UPDATE b4b_chapter_leadership
                            SET end_date = ?
                            WHERE chapter_id = ? AND position_type_id = ? AND end_date IS NULL
                        ');
                        $cl->bind_param('sii', $endPrev, $chapter_id, $position_type_id);
                        $cl->execute();
                        $cl->close();
                    }
                    $ins = $mysqli->prepare('
                        INSERT INTO b4b_chapter_leadership (chapter_id, position_type_id, member_id, start_date, end_date)
                        VALUES (?, ?, ?, ?, NULL)
                    ');
                    $ins->bind_param('iiis', $chapter_id, $position_type_id, $member_id, $start_date);
                    $ins->execute();
                    $ins->close();
                    $mysqli->commit();
                    $message = 'Leadership assignment saved.';
                } catch (Throwable $e) {
                    $mysqli->rollback();
                    $message = 'Could not save leadership: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    } elseif (!$is_new && $action === 'end_leadership') {
        $leadership_id = (int) ($_POST['leadership_id'] ?? 0);
        $end_date = trim($_POST['end_date'] ?? '');
        if ($leadership_id <= 0 || $end_date === '') {
            $message = 'End date is required.';
        } else {
            $u = $mysqli->prepare('UPDATE b4b_chapter_leadership SET end_date = ? WHERE leadership_id = ? AND chapter_id = ?');
            $u->bind_param('sii', $end_date, $leadership_id, $chapter_id);
            if ($u->execute()) {
                $message = 'End date updated.';
            } else {
                $message = 'Could not update.';
            }
            $u->close();
        }
    } elseif (!$is_new && $action === 'assign_member') {
        $member_id = (int) ($_POST['assign_member_id'] ?? 0);
        if ($member_id <= 0) {
            $message = 'Select a member to assign.';
        } else {
            $mst = $mysqli->prepare('SELECT member_id, member_zone, member_status, chapter_id FROM b4b_members WHERE member_id = ? LIMIT 1');
            $mst->bind_param('i', $member_id);
            $mst->execute();
            $mem = $mst->get_result()->fetch_assoc();
            $mst->close();
            if (!$mem || !b4b_member_row_is_active($mem)) {
                $message = 'Member must be active.';
            } elseif (!b4b_zone_matches($mem['member_zone'] ?? '', $chapter['zone'])) {
                $message = 'Member must belong to the same zone as the chapter.';
            } elseif ((int) ($mem['chapter_id'] ?? 0) > 0 && (int) $mem['chapter_id'] !== $chapter_id) {
                $message = 'This member is already linked to another chapter. Remove them there first.';
            } else {
                $u = $mysqli->prepare('UPDATE b4b_members SET chapter_id = ? WHERE member_id = ?');
                $u->bind_param('ii', $chapter_id, $member_id);
                if ($u->execute()) {
                    $message = 'Member linked to this chapter.';
                }
                $u->close();
            }
        }
    } elseif (!$is_new && $action === 'unassign_member') {
        $member_id = (int) ($_POST['member_id'] ?? 0);
        if ($member_id > 0) {
            $memberRegId = null;
            $memberName = null;
            $memberZone = null;
            $m = $mysqli->prepare('SELECT member_registered_id, member_name, member_zone FROM b4b_members WHERE member_id = ? LIMIT 1');
            if ($m) {
                $m->bind_param('i', $member_id);
                $m->execute();
                $mr = $m->get_result()->fetch_assoc();
                $m->close();
                if ($mr) {
                    $memberRegId = (string)($mr['member_registered_id'] ?? '');
                    $memberName = (string)($mr['member_name'] ?? '');
                    $memberZone = (string)($mr['member_zone'] ?? '');
                }
            }
            $u = $mysqli->prepare('UPDATE b4b_members SET chapter_id = NULL WHERE member_id = ? AND chapter_id = ?');
            $u->bind_param('ii', $member_id, $chapter_id);
            $u->execute();
            if ($u->affected_rows > 0) {
                b4bc_log_member_removed_from_chapter(
                    $mysqli,
                    $member_id,
                    $chapter_id,
                    $memberRegId,
                    $memberName,
                    $memberZone,
                    (string)($_SESSION['b4bc_user'] ?? 'unknown')
                );
            }
            $u->close();
            $message = 'Member unlinked from chapter.';
        }
    }
}

if (isset($_GET['msg']) && $message === '') {
    $message = trim((string) $_GET['msg']);
}

// Reload chapter after mutations
if (!$is_new) {
    $st = $mysqli->prepare('SELECT chapter_id, chapter_name, zone, address, created_at FROM b4b_chapters WHERE chapter_id = ? LIMIT 1');
    $st->bind_param('i', $chapter_id);
    $st->execute();
    $chapter = $st->get_result()->fetch_assoc();
    $st->close();
}

// Zone dropdown: include current chapter zone
if ($isAdmin && !empty($chapter['zone']) && !in_array($chapter['zone'], $availableZones, true)) {
    $availableZones[] = $chapter['zone'];
    sort($availableZones, SORT_NATURAL | SORT_FLAG_CASE);
}

// Position types
$positionTypes = [];
$ptRes = $mysqli->query('SELECT position_type_id, title FROM b4b_chapter_position_types ORDER BY sort_order ASC, title ASC');
if ($ptRes) {
    while ($p = $ptRes->fetch_assoc()) {
        $positionTypes[] = $p;
    }
    $ptRes->free();
}

// Members in this chapter
$chapterMembers = [];
if (!$is_new) {
    $cm = $mysqli->prepare("
        SELECT member_id, member_name, member_registered_id, phone_number
        FROM b4b_members
        WHERE chapter_id = ?
        ORDER BY member_name ASC
    ");
    $cm->bind_param('i', $chapter_id);
    $cm->execute();
    $r = $cm->get_result();
    while ($row = $r->fetch_assoc()) {
        $chapterMembers[] = $row;
    }
    $cm->close();
}

// Candidates for assignment: active, same zone, no chapter or already this chapter
$assignCandidates = [];
if (!$is_new) {
    $zoneEsc = $chapter['zone'];
    $q = "
        SELECT member_id, member_name, member_registered_id, chapter_id, company, phone_number, email_address
        FROM b4b_members
        WHERE member_status = 0
          AND UPPER(TRIM(member_zone)) = UPPER(TRIM(?))
          AND (chapter_id IS NULL OR chapter_id = ?)
        ORDER BY member_name ASC
    ";
    $ac = $mysqli->prepare($q);
    $ac->bind_param('si', $zoneEsc, $chapter_id);
    $ac->execute();
    $r = $ac->get_result();
    while ($row = $r->fetch_assoc()) {
        $assignCandidates[] = $row;
    }
    $ac->close();
}

// Leadership rows
$leadershipRows = [];
if (!$is_new) {
    $lr = $mysqli->prepare("
        SELECT l.leadership_id, l.position_type_id, l.member_id, l.start_date, l.end_date,
               pt.title, m.member_name
        FROM b4b_chapter_leadership l
        JOIN b4b_chapter_position_types pt ON pt.position_type_id = l.position_type_id
        JOIN b4b_members m ON m.member_id = l.member_id
        WHERE l.chapter_id = ?
        ORDER BY l.start_date DESC, l.leadership_id DESC
    ");
    $lr->bind_param('i', $chapter_id);
    $lr->execute();
    $r = $lr->get_result();
    while ($row = $r->fetch_assoc()) {
        $leadershipRows[] = $row;
    }
    $lr->close();
}
$currentLeadershipRows = [];
$pastLeadershipRows = [];
foreach ($leadershipRows as $row) {
    if (empty($row['end_date'])) {
        $currentLeadershipRows[] = $row;
    } else {
        $pastLeadershipRows[] = $row;
    }
}

// Members for leadership dropdown (active, same zone)
$leadershipCandidates = [];
if (!$is_new) {
    $q = "
        SELECT member_id, member_name, member_registered_id, company, phone_number, email_address
        FROM b4b_members
        WHERE member_status = 0
          AND UPPER(TRIM(member_zone)) = UPPER(TRIM(?))
        ORDER BY member_name ASC
    ";
    $lc = $mysqli->prepare($q);
    $z = $chapter['zone'];
    $lc->bind_param('s', $z);
    $lc->execute();
    $r = $lc->get_result();
    while ($row = $r->fetch_assoc()) {
        $leadershipCandidates[] = $row;
    }
    $lc->close();
}

$defaultStart = (new DateTimeImmutable('today'))->format('Y-m-d');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?php echo $is_new ? 'Add chapter' : 'Edit chapter'; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="chapters_list.php">← Chapters</a>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <h1 class="fs-3 fw-semibold mb-3"><?php echo $is_new ? 'New chapter' : 'Edit chapter'; ?></h1>

    <?php if ($message !== ''): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Chapter details</div>
        <div class="card-body">
            <form method="post" class="row g-3">
                <input type="hidden" name="action" value="save_chapter">
                <div class="col-md-6">
                    <label class="form-label" for="chapter_name">Chapter name</label>
                    <input type="text" class="form-control" id="chapter_name" name="chapter_name" required
                           value="<?php echo htmlspecialchars($chapter['chapter_name'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="zone">Zone</label>
                    <select class="form-select" id="zone" name="zone">
                        <option value="">— Select zone —</option>
                        <?php foreach ($availableZones as $z): ?>
                            <option value="<?php echo htmlspecialchars($z); ?>"
                                <?php echo b4b_zone_matches($chapter['zone'] ?? '', $z) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(ucwords(strtolower($z))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Select an existing zone or type a new one in the next field (saved in uppercase).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="zone_new">New zone (optional)</label>
                    <input type="text" class="form-control text-uppercase" id="zone_new" name="zone_new"
                           maxlength="100" placeholder="e.g. CHENNAI SOUTH" style="text-transform:uppercase;">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="address">Address</label>
                    <textarea class="form-control" id="address" name="address" rows="2"><?php echo htmlspecialchars($chapter['address'] ?? ''); ?></textarea>
                </div>
                <?php if (!$is_new && !empty($chapter['created_at'])): ?>
                    <div class="col-12">
                        <span class="text-muted small">Date of creation: <?php echo htmlspecialchars(date('d-M-Y', strtotime($chapter['created_at']))); ?></span>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save</button>
                    <a href="chapters_list.php" class="btn btn-outline-secondary">Back to list</a>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$is_new): ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>Leadership management (add new)</span>
            <a href="chapter_position_types.php" class="btn btn-sm btn-outline-primary">Manage roles</a>
        </div>
        <div class="card-body">
            <form method="post" class="row g-2 mb-4 pb-4 border-bottom">
                <input type="hidden" name="action" value="add_leadership">
                <div class="col-md-3">
                    <label class="form-label">Role</label>
                    <select name="position_type_id" class="form-select" required>
                        <option value="">—</option>
                        <?php foreach ($positionTypes as $pt): ?>
                            <option value="<?php echo (int) $pt['position_type_id']; ?>"><?php echo htmlspecialchars($pt['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Member</label>
                    <input type="search" class="form-control form-control-sm mb-1 member-search" placeholder="Search member..." data-target="leadership_member_select">
                    <select name="member_id" id="leadership_member_select" class="form-select" required>
                        <option value="">—</option>
                        <?php foreach ($leadershipCandidates as $m): ?>
                            <option value="<?php echo (int) $m['member_id']; ?>">
                                <?php
                                echo htmlspecialchars(
                                    ($m['member_name'] ?? '')
                                    . ' | ' . ($m['company'] ?? '')
                                    . ' | ' . ($m['phone_number'] ?? '')
                                    . ' | ' . ($m['email_address'] ?? '')
                                );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Start date</label>
                    <input type="date" name="start_date" class="form-control" required value="<?php echo htmlspecialchars($defaultStart); ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="close_previous" id="close_previous" checked>
                        <label class="form-check-label" for="close_previous">End current holder (same role)</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Add assignment</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Current leadership (editable)</div>
        <div class="card-body">
            <?php if (empty($currentLeadershipRows)): ?>
                <p class="text-muted mb-0">No active leadership assignments.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>
                            <th>Role</th><th>Member</th><th>Start</th><th>End term</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($currentLeadershipRows as $lr): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($lr['title']); ?></td>
                                <td><?php echo htmlspecialchars($lr['member_name']); ?></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($lr['start_date']); ?></td>
                                <td>
                                    <form method="post" class="d-flex flex-wrap gap-1 align-items-center">
                                        <input type="hidden" name="action" value="end_leadership">
                                        <input type="hidden" name="leadership_id" value="<?php echo (int) $lr['leadership_id']; ?>">
                                        <input type="date" name="end_date" class="form-control form-control-sm" style="max-width:11rem" required>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Leadership history (view only)</div>
        <div class="card-body">
            <?php if (empty($pastLeadershipRows)): ?>
                <p class="text-muted mb-0">No completed leadership terms yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr>
                            <th>Role</th><th>Member</th><th>Start</th><th>End</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($pastLeadershipRows as $lr): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($lr['title']); ?></td>
                                <td><?php echo htmlspecialchars($lr['member_name']); ?></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($lr['start_date']); ?></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars((string) $lr['end_date']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>Members in this chapter</span>
            <span class="small text-muted">Each member can belong to only one chapter.</span>
        </div>
        <div class="card-body">
            <?php if (empty($chapterMembers)): ?>
                <p class="text-muted mb-3">No members linked yet.</p>
            <?php else: ?>
                <ul class="list-group mb-3">
                    <?php foreach ($chapterMembers as $m): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <strong><?php echo htmlspecialchars($m['member_name']); ?></strong>
                                <span class="text-muted small"><?php echo htmlspecialchars($m['member_registered_id'] ?? ''); ?></span>
                            </div>
                            <form method="post" class="m-0" onsubmit="return confirm('Remove this member from the chapter?');">
                                <input type="hidden" name="action" value="unassign_member">
                                <input type="hidden" name="member_id" value="<?php echo (int) $m['member_id']; ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="action" value="assign_member">
                <div class="col-md-8">
                    <label class="form-label" for="assign_member_id">Link active member (same zone)</label>
                    <input type="search" class="form-control form-control-sm mb-1 member-search" placeholder="Search member..." data-target="assign_member_id">
                    <select name="assign_member_id" id="assign_member_id" class="form-select">
                        <option value="">— Select member —</option>
                        <?php foreach ($assignCandidates as $m): ?>
                            <option value="<?php echo (int) $m['member_id']; ?>">
                                <?php
                                echo htmlspecialchars(
                                    ($m['member_name'] ?? '')
                                    . ' | ' . ($m['company'] ?? '')
                                    . ' | ' . ($m['phone_number'] ?? '')
                                    . ' | ' . ($m['email_address'] ?? '')
                                    . ' | ' . ($m['member_registered_id'] ?? '')
                                );
                                ?>
                                <?php if (!empty($m['chapter_id']) && (int) $m['chapter_id'] === $chapter_id): ?>
                                    (already in this chapter)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-success">Link member</button>
                </div>
            </form>
        </div>
    </div>

    <?php endif; ?>
</div>
<script>
const zoneSelectEl = document.getElementById('zone');
const zoneNewEl = document.getElementById('zone_new');
if (zoneSelectEl && zoneNewEl) {
    const syncZoneRequired = () => {
        const hasNew = zoneNewEl.value.trim() !== '';
        zoneSelectEl.required = !hasNew;
    };
    zoneNewEl.addEventListener('input', () => {
        zoneNewEl.value = zoneNewEl.value.toUpperCase();
        syncZoneRequired();
    });
    syncZoneRequired();
}

document.querySelectorAll('.member-search').forEach((inputEl) => {
    inputEl.addEventListener('input', () => {
        const targetId = inputEl.getAttribute('data-target');
        const selectEl = targetId ? document.getElementById(targetId) : null;
        if (!selectEl) return;
        const q = inputEl.value.trim().toLowerCase();
        Array.from(selectEl.options).forEach((opt, idx) => {
            if (idx === 0) {
                opt.hidden = false;
                return;
            }
            const txt = (opt.textContent || '').toLowerCase();
            opt.hidden = q !== '' && !txt.includes(q);
        });
    });
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
