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

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $reportsTo = (int) ($_POST['reports_to_role_id'] ?? 0);
        $reportsToParam = $reportsTo > 0 ? $reportsTo : null;

        if ($title === '') {
            $message = 'Title is required.';
        } elseif (!b4b_industry_role_reports_to_valid($mysqli, 0, $reportsToParam)) {
            $message = 'Invalid reporting line: would create a circular hierarchy.';
        } else {
            if ($reportsToParam === null) {
                $st = $mysqli->prepare('
                    INSERT INTO b4b_industry_segment_roles (title, sort_order, reports_to_role_id)
                    VALUES (?, 0, NULL)
                ');
                $st->bind_param('s', $title);
            } else {
                $st = $mysqli->prepare('
                    INSERT INTO b4b_industry_segment_roles (title, sort_order, reports_to_role_id)
                    VALUES (?, 0, ?)
                ');
                $st->bind_param('si', $title, $reportsToParam);
            }
            if ($st && $st->execute()) {
                $message = 'Role added.';
            } else {
                $message = 'Could not add (duplicate title?): ' . htmlspecialchars($mysqli->error);
            }
            if ($st) {
                $st->close();
            }
        }
    } elseif ($action === 'update_hierarchy') {
        $roleId = (int) ($_POST['role_id'] ?? 0);
        $reportsTo = (int) ($_POST['reports_to_role_id'] ?? 0);
        $reportsToParam = $reportsTo > 0 ? $reportsTo : null;

        if ($roleId <= 0) {
            $message = 'Invalid role.';
        } elseif (!b4b_industry_role_reports_to_valid($mysqli, $roleId, $reportsToParam)) {
            $message = 'Invalid reporting line: a role cannot report to itself or create a loop.';
        } else {
            if ($reportsToParam === null) {
                $st = $mysqli->prepare('
                    UPDATE b4b_industry_segment_roles SET reports_to_role_id = NULL WHERE role_id = ?
                ');
                $st->bind_param('i', $roleId);
            } else {
                $st = $mysqli->prepare('
                    UPDATE b4b_industry_segment_roles SET reports_to_role_id = ? WHERE role_id = ?
                ');
                $st->bind_param('ii', $reportsToParam, $roleId);
            }
            if ($st->execute()) {
                $message = 'Reporting hierarchy updated.';
            } else {
                $message = 'Could not update: ' . htmlspecialchars($mysqli->error);
            }
            $st->close();
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['role_id'] ?? 0);
        if ($id > 0) {
            if (b4b_industry_role_has_children($mysqli, $id)) {
                $message = 'Cannot delete: other roles report to this role. Reassign them first.';
            } else {
                $d = $mysqli->prepare('DELETE FROM b4b_industry_segment_roles WHERE role_id = ?');
                $d->bind_param('i', $id);
                if ($d->execute()) {
                    $message = $d->affected_rows ? 'Role deleted.' : 'Nothing deleted.';
                } else {
                    $message = 'Cannot delete: role may still be assigned to members.';
                }
                $d->close();
            }
        }
    }
}

$allRoles = b4b_industry_segment_roles_list($mysqli);
$hierarchyRows = b4b_industry_segment_roles_hierarchy_tree($mysqli);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>ISCW roles</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .hierarchy-chain {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem 0.5rem;
            font-size: 0.95rem;
        }
        .hierarchy-chain .arrow {
            color: #6c757d;
            font-size: 0.85rem;
        }
        .role-level-badge {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .hierarchy-indent {
            padding-left: calc(var(--depth, 0) * 1.25rem);
        }
    </style>
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4BC</a>
        <a href="industry_segments_list.php" class="nav-link text-white-50">← Segments</a>
    </div>
</nav>
<div class="container pb-5">
    <h1 class="fs-4 mb-1">ISCW role hierarchy</h1>
    <p class="text-muted mb-3">
        Wing Member reports to Coordinator; Coordinator reports to Lead Coordinator.
        Lower roles report to the role above them in the chain.
    </p>

    <?php if ($message !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4 border-primary border-opacity-25">
        <div class="card-header bg-white">Reporting chain (top → bottom)</div>
        <div class="card-body">
            <?php if (empty($hierarchyRows)): ?>
                <p class="text-muted mb-0">No roles defined yet.</p>
            <?php else: ?>
                <div class="hierarchy-chain mb-3">
                    <?php foreach ($hierarchyRows as $i => $role): ?>
                        <?php if ($i > 0): ?>
                            <span class="arrow" title="reports to">↓</span>
                        <?php endif; ?>
                        <span class="badge rounded-pill <?= $role['depth'] === 0 ? 'bg-primary' : ($role['depth'] === 1 ? 'bg-info text-dark' : 'bg-secondary') ?>">
                            <?= htmlspecialchars($role['title']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <p class="small text-muted mb-0">
                    Example: <strong>Wing Member</strong> → <strong>Coordinator</strong> → <strong>Lead Coordinator</strong>
                </p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Add role</div>
        <div class="card-body">
            <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="action" value="add">
                <div class="col-md-5">
                    <label class="form-label" for="title">Role title</label>
                    <input type="text" class="form-control" id="title" name="title" required maxlength="120"
                           placeholder="e.g. Deputy Coordinator">
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="add_reports_to">Reports to</label>
                    <select class="form-select" id="add_reports_to" name="reports_to_role_id">
                        <option value="">— Top level (no manager) —</option>
                        <?php foreach ($allRoles as $r): ?>
                            <option value="<?= (int) $r['role_id'] ?>">
                                <?= htmlspecialchars($r['title']) ?>
                                <?php if ($r['parent_title']): ?>
                                    (under <?= htmlspecialchars($r['parent_title']) ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">This role will report to the selected role.</div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Add</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header">Roles &amp; reporting lines</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>Role</th>
                    <th>Level</th>
                    <th>Reports to</th>
                    <th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($allRoles)): ?>
                    <tr><td colspan="4" class="text-muted p-3">No roles defined.</td></tr>
                <?php else: ?>
                    <?php foreach ($hierarchyRows as $role): ?>
                        <tr>
                            <td class="hierarchy-indent" style="--depth: <?= (int) $role['depth'] ?>">
                                <?php if ($role['depth'] > 0): ?>
                                    <span class="text-muted me-1">↳</span>
                                <?php endif; ?>
                                <strong><?= htmlspecialchars($role['title']) ?></strong>
                            </td>
                            <td>
                                <?php if ($role['depth'] === 0): ?>
                                    <span class="badge bg-primary role-level-badge">Top</span>
                                <?php elseif ($role['depth'] === 1): ?>
                                    <span class="badge bg-info text-dark role-level-badge">Mid</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary role-level-badge">Field</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" class="d-flex flex-wrap gap-1 align-items-center">
                                    <input type="hidden" name="action" value="update_hierarchy">
                                    <input type="hidden" name="role_id" value="<?= (int) $role['role_id'] ?>">
                                    <select name="reports_to_role_id" class="form-select form-select-sm" style="min-width:12rem">
                                        <option value="" <?= $role['reports_to_role_id'] === null ? 'selected' : '' ?>>
                                            — Top level —
                                        </option>
                                        <?php foreach ($allRoles as $parent): ?>
                                            <?php if ((int) $parent['role_id'] === (int) $role['role_id']) {
                                                continue;
                                            } ?>
                                            <option value="<?= (int) $parent['role_id'] ?>"
                                                <?= $role['reports_to_role_id'] === (int) $parent['role_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($parent['title']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                                </form>
                            </td>
                            <td class="text-end text-nowrap">
                                <form method="post" class="d-inline" onsubmit="return confirm('Delete this role?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="role_id" value="<?= (int) $role['role_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
