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

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function normalize_zone(string $zone): string
{
    return strtoupper(trim($zone));
}

function display_zone(string $zone): string
{
    return ucwords(strtolower(trim($zone)));
}

function chapter_name_for_zone(string $zone, ?string $chennaiTemplate): string
{
    $zoneLabel = display_zone($zone);
    if ($chennaiTemplate !== null && preg_match('/chennai/i', $chennaiTemplate)) {
        return (string)preg_replace('/chennai/i', $zoneLabel, $chennaiTemplate, 1);
    }
    return $zoneLabel . ' Chapter';
}

function get_chennai_template(mysqli $mysqli): ?string
{
    $st = $mysqli->prepare("
        SELECT chapter_name
        FROM b4b_chapters
        WHERE UPPER(TRIM(zone)) = 'CHENNAI'
        ORDER BY chapter_id ASC
        LIMIT 1
    ");
    if (!$st) {
        return null;
    }
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    $name = trim((string)($row['chapter_name'] ?? ''));
    return $name !== '' ? $name : null;
}

function get_zones_from_members(mysqli $mysqli): array
{
    $zones = [];
    $res = $mysqli->query("
        SELECT DISTINCT UPPER(TRIM(member_zone)) AS zone_name
        FROM b4b_members
        WHERE member_zone IS NOT NULL AND TRIM(member_zone) <> ''
        ORDER BY zone_name ASC
    ");
    if (!$res) {
        return $zones;
    }
    while ($row = $res->fetch_assoc()) {
        $z = trim((string)($row['zone_name'] ?? ''));
        if ($z !== '') {
            $zones[] = $z;
        }
    }
    $res->free();
    return $zones;
}

function get_zone_chapter_map(mysqli $mysqli): array
{
    $map = [];
    $res = $mysqli->query("
        SELECT chapter_id, zone
        FROM b4b_chapters
        ORDER BY chapter_id ASC
    ");
    if (!$res) {
        return $map;
    }
    while ($row = $res->fetch_assoc()) {
        $z = normalize_zone((string)($row['zone'] ?? ''));
        $cid = (int)($row['chapter_id'] ?? 0);
        if ($z !== '' && $cid > 0 && !isset($map[$z])) {
            $map[$z] = $cid;
        }
    }
    $res->free();
    return $map;
}

function count_members_requiring_link(mysqli $mysqli, string $zone, int $chapterId): int
{
    $st = $mysqli->prepare("
        SELECT COUNT(*) AS c
        FROM b4b_members
        WHERE UPPER(TRIM(member_zone)) = UPPER(?)
          AND (chapter_id IS NULL OR chapter_id <> ?)
    ");
    if (!$st) {
        return 0;
    }
    $st->bind_param('si', $zone, $chapterId);
    $st->execute();
    $res = $st->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $st->close();
    return (int)($row['c'] ?? 0);
}

function build_preview(mysqli $mysqli): array
{
    $preview = [];
    $zones = get_zones_from_members($mysqli);
    $zoneChapterMap = get_zone_chapter_map($mysqli);
    $template = get_chennai_template($mysqli);

    foreach ($zones as $zone) {
        $chapterId = (int)($zoneChapterMap[$zone] ?? 0);
        $chapterName = chapter_name_for_zone($zone, $template);
        $needsCreate = false;

        if ($chapterId <= 0) {
            $needsCreate = true;
            $membersToLink = 0; // updated once created in run mode
        } else {
            $membersToLink = count_members_requiring_link($mysqli, $zone, $chapterId);
        }

        $preview[] = [
            'zone' => $zone,
            'chapter_name' => $chapterName,
            'existing_chapter_id' => $chapterId,
            'will_create' => $needsCreate,
            'members_to_link' => $membersToLink,
        ];
    }
    return $preview;
}

function run_bulk_setup(mysqli $mysqli): array
{
    $summary = [
        'chapters_created' => 0,
        'members_linked' => 0,
        'zones_processed' => 0,
    ];
    $details = [];

    $zones = get_zones_from_members($mysqli);
    $template = get_chennai_template($mysqli);

    $getChapter = $mysqli->prepare("
        SELECT chapter_id
        FROM b4b_chapters
        WHERE UPPER(TRIM(zone)) = UPPER(?)
        ORDER BY chapter_id ASC
        LIMIT 1
    ");
    $insertChapter = $mysqli->prepare("
        INSERT INTO b4b_chapters (chapter_name, zone, address)
        VALUES (?, ?, '')
    ");
    $updateMembers = $mysqli->prepare("
        UPDATE b4b_members
        SET chapter_id = ?
        WHERE UPPER(TRIM(member_zone)) = UPPER(?)
          AND (chapter_id IS NULL OR chapter_id <> ?)
    ");
    if (!$getChapter || !$insertChapter || !$updateMembers) {
        return [$summary, [['level' => 'danger', 'text' => 'Prepare failed: ' . $mysqli->error]]];
    }

    $mysqli->begin_transaction();
    try {
        foreach ($zones as $zone) {
            $summary['zones_processed']++;
            $chapterId = 0;

            $getChapter->bind_param('s', $zone);
            $getChapter->execute();
            $res = $getChapter->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            if ($row) {
                $chapterId = (int)($row['chapter_id'] ?? 0);
            }

            if ($chapterId <= 0) {
                $chapterName = chapter_name_for_zone($zone, $template);
                $zoneDisplay = display_zone($zone);
                $insertChapter->bind_param('ss', $chapterName, $zoneDisplay);
                if (!$insertChapter->execute()) {
                    throw new RuntimeException('Failed to create chapter for zone ' . $zone . ': ' . $insertChapter->error);
                }
                $chapterId = (int)$insertChapter->insert_id;
                $summary['chapters_created']++;
                $details[] = ['level' => 'success', 'text' => 'Created chapter "' . $chapterName . '" for zone ' . display_zone($zone) . '.'];
            }

            $updateMembers->bind_param('isi', $chapterId, $zone, $chapterId);
            if (!$updateMembers->execute()) {
                throw new RuntimeException('Failed linking members for zone ' . $zone . ': ' . $updateMembers->error);
            }
            $linked = (int)$updateMembers->affected_rows;
            $summary['members_linked'] += $linked;
            $details[] = ['level' => 'info', 'text' => 'Zone ' . display_zone($zone) . ': linked ' . $linked . ' member(s) to chapter_id ' . $chapterId . '.'];
        }

        $mysqli->commit();
    } catch (Throwable $e) {
        $mysqli->rollback();
        $details[] = ['level' => 'danger', 'text' => $e->getMessage()];
    }

    $getChapter->close();
    $insertChapter->close();
    $updateMembers->close();
    return [$summary, $details];
}

$previewRows = build_preview($mysqli);
$summary = null;
$details = [];
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'run_bulk_setup') {
    [$summary, $details] = run_bulk_setup($mysqli);
    $previewRows = build_preview($mysqli);
    $flash = 'Zone chapter utility finished.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Zone Chapter Utility</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light min-vh-100">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3">
    <div class="container-fluid px-3">
        <a class="navbar-brand" href="dashboard.php">B4Bc</a>
        <div class="navbar-nav">
            <a class="nav-link text-white-50" href="chapters_list.php">Chapters</a>
            <a class="nav-link text-white-50" href="members.php">Members</a>
        </div>
    </div>
</nav>

<div class="container px-3 pb-5" style="max-width: 70rem;">
    <h1 class="fs-4 fw-semibold mb-2">Create zone chapters and link members</h1>
    <p class="text-muted small mb-4">
        Creates one chapter per zone from <code>b4b_members.member_zone</code> (reusing Chennai naming style if available),
        then updates each member to the chapter for their zone.
    </p>

    <?php if ($flash !== ''): ?>
        <div class="alert alert-success"><?= h($flash) ?></div>
    <?php endif; ?>

    <?php if ($summary !== null): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header">Run summary</div>
            <div class="card-body">
                <ul class="mb-0">
                    <li><strong><?= (int)$summary['zones_processed'] ?></strong> zones processed</li>
                    <li><strong><?= (int)$summary['chapters_created'] ?></strong> chapters created</li>
                    <li><strong><?= (int)$summary['members_linked'] ?></strong> members linked/updated</li>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($details)): ?>
        <?php foreach ($details as $d): ?>
            <div class="alert alert-<?= h((string)$d['level']) ?> py-2 mb-2">
                <?= h((string)$d['text']) ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-header">Preview</div>
        <div class="card-body p-0">
            <?php if (empty($previewRows)): ?>
                <p class="p-3 mb-0 text-muted">No zones found in members table.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 align-middle">
                        <thead class="table-light">
                        <tr>
                            <th>Zone</th>
                            <th>Chapter Name Pattern</th>
                            <th class="text-nowrap">Existing chapter_id</th>
                            <th class="text-nowrap">Will create chapter</th>
                            <th class="text-nowrap">Members to link/update</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($previewRows as $row): ?>
                            <tr>
                                <td><?= h(display_zone((string)$row['zone'])) ?></td>
                                <td><?= h((string)$row['chapter_name']) ?></td>
                                <td><?= (int)$row['existing_chapter_id'] > 0 ? (int)$row['existing_chapter_id'] : '—' ?></td>
                                <td><?= !empty($row['will_create']) ? 'Yes' : 'No' ?></td>
                                <td><?= (int)$row['members_to_link'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-footer d-flex gap-2 flex-wrap">
            <form method="post" class="m-0">
                <input type="hidden" name="action" value="run_bulk_setup">
                <button type="submit" class="btn btn-primary"
                        onclick="return confirm('Create missing zone chapters and link members now?');">
                    Run utility
                </button>
            </form>
            <a href="chapters_list.php" class="btn btn-outline-secondary">Back to Chapters</a>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
