<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/industry_segment_schema.php';
b4b_industry_segment_ensure_schema($mysqli);

$segment_id = isset($_GET['segment_id']) ? (int) $_GET['segment_id'] : 0;
$is_new = $segment_id <= 0;

$message = '';
$segment = [
    'segment_name' => '',
    'description' => '',
    'sort_order' => 0,
    'is_active' => 1,
    'created_at' => '',
];

if (!$is_new) {
    $st = $mysqli->prepare('
        SELECT segment_id, segment_name, description, sort_order, is_active, created_at
        FROM b4b_industry_segments WHERE segment_id = ? LIMIT 1
    ');
    $st->bind_param('i', $segment_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) {
        die('Segment not found.');
    }
    $segment = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_segment') {
        $segment_name = trim($_POST['segment_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $sort_order = (int) ($_POST['sort_order'] ?? 0);
        $is_active = !empty($_POST['is_active']) ? 1 : 0;

        if ($segment_name === '') {
            $message = 'Segment name is required.';
        } elseif ($is_new) {
            $ins = $mysqli->prepare('
                INSERT INTO b4b_industry_segments (segment_name, description, sort_order, is_active)
                VALUES (?, ?, ?, ?)
            ');
            $ins->bind_param('ssii', $segment_name, $description, $sort_order, $is_active);
            if ($ins->execute()) {
                $segment_id = (int) $ins->insert_id;
                $ins->close();
                header('Location: industry_segment_edit.php?segment_id=' . $segment_id . '&msg=' . rawurlencode('Segment created.'));
                exit;
            }
            $message = 'Could not save: ' . htmlspecialchars($mysqli->error);
            $ins->close();
        } else {
            $upd = $mysqli->prepare('
                UPDATE b4b_industry_segments
                SET segment_name = ?, description = ?, sort_order = ?, is_active = ?
                WHERE segment_id = ?
            ');
            $upd->bind_param('ssiii', $segment_name, $description, $sort_order, $is_active, $segment_id);
            if ($upd->execute()) {
                $message = 'Segment updated.';
                $segment['segment_name'] = $segment_name;
                $segment['description'] = $description;
                $segment['sort_order'] = $sort_order;
                $segment['is_active'] = $is_active;
            } else {
                $message = 'Could not update: ' . htmlspecialchars($mysqli->error);
            }
            $upd->close();
        }
    } elseif (!$is_new && $action === 'add_assignment') {
        $role_id = (int) ($_POST['role_id'] ?? 0);
        $member_id = (int) ($_POST['member_id'] ?? 0);
        $start_date = trim($_POST['start_date'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $close_previous = isset($_POST['close_previous']);

        if ($role_id <= 0 || $member_id <= 0 || $start_date === '') {
            $message = 'Role, member, and start date are required.';
        } else {
            $mst = $mysqli->prepare('SELECT member_id, member_status FROM b4b_members WHERE member_id = ? LIMIT 1');
            $mst->bind_param('i', $member_id);
            $mst->execute();
            $mem = $mst->get_result()->fetch_assoc();
            $mst->close();

            if (!$mem || !b4b_industry_member_is_active($mem)) {
                $message = 'Member must be active.';
            } else {
                $mysqli->begin_transaction();
                try {
                    if ($close_previous) {
                        $sd = new DateTimeImmutable($start_date);
                        $endPrev = $sd->modify('-1 day')->format('Y-m-d');
                        $cl = $mysqli->prepare('
                            UPDATE b4b_industry_segment_assignments
                            SET end_date = ?
                            WHERE segment_id = ? AND role_id = ? AND end_date IS NULL
                        ');
                        $cl->bind_param('sii', $endPrev, $segment_id, $role_id);
                        $cl->execute();
                        $cl->close();
                    }
                    $ins = $mysqli->prepare('
                        INSERT INTO b4b_industry_segment_assignments
                            (segment_id, role_id, member_id, start_date, end_date, notes)
                        VALUES (?, ?, ?, ?, NULL, ?)
                    ');
                    $ins->bind_param('iiiss', $segment_id, $role_id, $member_id, $start_date, $notes);
                    $ins->execute();
                    $ins->close();
                    $mysqli->commit();
                    $message = 'Member assigned to segment.';
                } catch (Throwable $e) {
                    $mysqli->rollback();
                    $message = 'Could not save assignment: ' . htmlspecialchars($e->getMessage());
                }
            }
        }
    } elseif (!$is_new && $action === 'end_assignment') {
        $assignment_id = (int) ($_POST['assignment_id'] ?? 0);
        $end_date = trim($_POST['end_date'] ?? '');
        if ($assignment_id <= 0 || $end_date === '') {
            $message = 'End date is required.';
        } else {
            $u = $mysqli->prepare('
                UPDATE b4b_industry_segment_assignments
                SET end_date = ? WHERE assignment_id = ? AND segment_id = ?
            ');
            $u->bind_param('sii', $end_date, $assignment_id, $segment_id);
            if ($u->execute()) {
                $message = 'Assignment ended.';
            } else {
                $message = 'Could not update.';
            }
            $u->close();
        }
    } elseif (!$is_new && $action === 'delete_assignment') {
        $assignment_id = (int) ($_POST['assignment_id'] ?? 0);
        if ($assignment_id > 0) {
            $d = $mysqli->prepare('
                DELETE FROM b4b_industry_segment_assignments
                WHERE assignment_id = ? AND segment_id = ?
            ');
            $d->bind_param('ii', $assignment_id, $segment_id);
            $d->execute();
            $message = $d->affected_rows ? 'Assignment removed.' : 'Assignment not found.';
            $d->close();
        }
    }
}

if (isset($_GET['msg']) && $message === '') {
    $message = trim((string) $_GET['msg']);
}

if (!$is_new) {
    $st = $mysqli->prepare('
        SELECT segment_id, segment_name, description, sort_order, is_active, created_at
        FROM b4b_industry_segments WHERE segment_id = ? LIMIT 1
    ');
    $st->bind_param('i', $segment_id);
    $st->execute();
    $segment = $st->get_result()->fetch_assoc();
    $st->close();
}

$roles = b4b_industry_segment_roles_hierarchy_tree($mysqli);

$memberCandidates = [];
$mc = $mysqli->query("
    SELECT member_id, member_name, member_registered_id, company, phone_number, email_address, member_zone
    FROM b4b_members
    WHERE member_status = 0
    ORDER BY member_name ASC
");
if ($mc) {
    while ($row = $mc->fetch_assoc()) {
        $memberCandidates[] = $row;
    }
    $mc->free();
}

$assignmentRows = [];
if (!$is_new) {
    $ar = $mysqli->prepare("
        SELECT a.assignment_id, a.role_id, a.member_id, a.start_date, a.end_date, a.notes,
               r.title AS role_title, pr.title AS reports_to_title,
               m.member_name, m.member_registered_id, m.company
        FROM b4b_industry_segment_assignments a
        JOIN b4b_industry_segment_roles r ON r.role_id = a.role_id
        LEFT JOIN b4b_industry_segment_roles pr ON pr.role_id = r.reports_to_role_id
        JOIN b4b_members m ON m.member_id = a.member_id
        WHERE a.segment_id = ?
        ORDER BY r.sort_order ASC, a.start_date DESC, a.assignment_id DESC
    ");
    $ar->bind_param('i', $segment_id);
    $ar->execute();
    $res = $ar->get_result();
    while ($row = $res->fetch_assoc()) {
        $assignmentRows[] = $row;
    }
    $ar->close();
}

$currentAssignments = [];
$pastAssignments = [];
foreach ($assignmentRows as $row) {
    if (empty($row['end_date'])) {
        $currentAssignments[] = $row;
    } else {
        $pastAssignments[] = $row;
    }
}

$defaultStart = (new DateTimeImmutable('today'))->format('Y-m-d');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= $is_new ? 'Add industry segment' : 'Edit industry segment' ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4BC</a>
        <a class="nav-link text-white-50" href="industry_segments_list.php">← Segments</a>
    </div>
</nav>

<div class="container pb-5">
    <h1 class="fs-3 fw-semibold mb-3"><?= $is_new ? 'New industry segment' : 'Edit industry segment' ?></h1>

    <?php if ($message !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Segment details</div>
        <div class="card-body">
            <form method="post" class="row g-3">
                <input type="hidden" name="action" value="save_segment">
                <div class="col-md-6">
                    <label class="form-label" for="segment_name">Segment name</label>
                    <input type="text" class="form-control" id="segment_name" name="segment_name" required maxlength="200"
                           value="<?= htmlspecialchars($segment['segment_name'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input type="number" class="form-control" id="sort_order" name="sort_order"
                           value="<?= (int) ($segment['sort_order'] ?? 0) ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1"
                            <?= (int) ($segment['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="2"><?= htmlspecialchars($segment['description'] ?? '') ?></textarea>
                </div>
                <?php if (!$is_new && !empty($segment['created_at'])): ?>
                    <div class="col-12">
                        <span class="text-muted small">Created: <?= htmlspecialchars(date('d-M-Y', strtotime($segment['created_at']))) ?></span>
                    </div>
                <?php endif; ?>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save segment</button>
                    <a href="industry_segments_list.php" class="btn btn-outline-secondary">Back to list</a>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$is_new): ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>Add member to segment</span>
            <a href="industry_segment_roles.php" class="btn btn-sm btn-outline-primary">Manage roles</a>
        </div>
        <div class="card-body">
            <form method="post" class="row g-2">
                <input type="hidden" name="action" value="add_assignment">
                <div class="col-md-3">
                    <label class="form-label">Role</label>
                    <select name="role_id" class="form-select" required>
                        <option value="">—</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['role_id'] ?>">
                                <?= str_repeat('— ', (int) $role['depth']) . htmlspecialchars($role['title']) ?>
                                <?php if (!empty($role['parent_title'])): ?>
                                    (reports to <?= htmlspecialchars($role['parent_title']) ?>)
                                <?php else: ?>
                                    (top level)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label">Member</label>
                    <input type="search" class="form-control form-control-sm mb-1 member-search"
                           placeholder="Search member..." data-target="assign_member_select">
                    <select name="member_id" id="assign_member_select" class="form-select" required>
                        <option value="">—</option>
                        <?php foreach ($memberCandidates as $m): ?>
                            <option value="<?= (int) $m['member_id'] ?>">
                                <?= htmlspecialchars(
                                    ($m['member_name'] ?? '')
                                    . ' | ' . ($m['company'] ?? '')
                                    . ' | ' . ($m['phone_number'] ?? '')
                                    . ' | ' . ($m['member_zone'] ?? '')
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Start date</label>
                    <input type="date" name="start_date" class="form-control" required value="<?= htmlspecialchars($defaultStart) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" placeholder="Optional">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="close_previous" id="close_previous" checked>
                        <label class="form-check-label" for="close_previous">End current holder for this role in this segment</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Add assignment</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Current assignments</div>
        <div class="card-body p-0">
            <?php if (empty($currentAssignments)): ?>
                <p class="text-muted mb-0 p-3">No active role assignments for this segment.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th>Role</th>
                            <th>Member</th>
                            <th>Company</th>
                            <th>Start</th>
                            <th>Notes</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($currentAssignments as $a): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-primary"><?= htmlspecialchars($a['role_title']) ?></span>
                                    <?php if (!empty($a['reports_to_title'])): ?>
                                        <div class="small text-muted d-block">Reports to <?= htmlspecialchars($a['reports_to_title']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($a['member_name']) ?>
                                    <div class="small text-muted"><?= htmlspecialchars($a['member_registered_id'] ?? '') ?></div>
                                </td>
                                <td class="small"><?= htmlspecialchars($a['company'] ?? '') ?></td>
                                <td class="text-nowrap"><?= htmlspecialchars($a['start_date']) ?></td>
                                <td class="small"><?= htmlspecialchars($a['notes'] ?? '') ?></td>
                                <td class="text-nowrap">
                                    <form method="post" class="d-inline-flex flex-wrap gap-1 align-items-center mb-1">
                                        <input type="hidden" name="action" value="end_assignment">
                                        <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
                                        <input type="date" name="end_date" class="form-control form-control-sm" style="max-width:11rem" required>
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">End</button>
                                    </form>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Remove this assignment?');">
                                        <input type="hidden" name="action" value="delete_assignment">
                                        <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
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

    <?php if (!empty($pastAssignments)): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header">Past assignments</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead class="table-light">
                    <tr><th>Role</th><th>Member</th><th>Start</th><th>End</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pastAssignments as $a): ?>
                        <tr>
                            <td><?= htmlspecialchars($a['role_title']) ?></td>
                            <td><?= htmlspecialchars($a['member_name']) ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars($a['start_date']) ?></td>
                            <td class="text-nowrap"><?= htmlspecialchars($a['end_date']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php endif; ?>
</div>

<script>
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
