<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}

require __DIR__ . '/members_db.php';
require_once __DIR__ . '/chapter_schema.php';
b4b_chapter_ensure_schema($mysqli);

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') {
            $message = 'Title is required.';
        } else {
            $st = $mysqli->prepare('INSERT INTO b4b_chapter_position_types (title, sort_order) VALUES (?, 0)');
            $st->bind_param('s', $title);
            if ($st->execute()) {
                $message = 'Role added.';
            } else {
                $message = 'Could not add (duplicate title?): ' . htmlspecialchars($mysqli->error);
            }
            $st->close();
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['position_type_id'] ?? 0);
        if ($id > 0) {
            $d = $mysqli->prepare('DELETE FROM b4b_chapter_position_types WHERE position_type_id = ?');
            $d->bind_param('i', $id);
            if ($d->execute()) {
                $message = $d->affected_rows ? 'Role deleted.' : 'Nothing deleted.';
            } else {
                $message = 'Cannot delete: role may still be in use in leadership records.';
            }
            $d->close();
        }
    }
}

$rows = [];
$res = $mysqli->query('SELECT position_type_id, title, sort_order FROM b4b_chapter_position_types ORDER BY sort_order ASC, title ASC');
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $res->free();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Leadership roles</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <a class="nav-link text-white-50" href="chapters_list.php">← Chapters</a>
    </div>
</nav>

<div class="container pb-5">
    <h1 class="fs-3 fw-semibold mb-3">Leadership role titles</h1>
    <?php if ($message): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <p class="text-muted">These labels appear when assigning chapter leadership. Add new positions as your organization grows.</p>

    <div class="card shadow-sm mb-4">
        <div class="card-header">Add role</div>
        <div class="card-body">
            <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="action" value="add">
                <div class="col-md-6">
                    <label class="form-label" for="title">Title</label>
                    <input type="text" class="form-control" id="title" name="title" placeholder="e.g. Treasurer" maxlength="120" required>
                </div>
                <div class="col-md-6">
                    <button type="submit" class="btn btn-primary">Add</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header">Existing roles</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped mb-0 align-middle">
                    <thead class="table-light"><tr><th>Title</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['title']); ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline" onsubmit="return confirm('Delete this role? It must not be referenced by leadership rows.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="position_type_id" value="<?php echo (int) $r['position_type_id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <a href="chapters_list.php" class="btn btn-secondary mt-3">Back to chapters</a>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
