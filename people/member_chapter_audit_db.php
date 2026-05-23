<?php
declare(strict_types=1);

function b4bc_ensure_member_chapter_audit_tables(mysqli $mysqli): void
{
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_member_chapter_activity_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            activity_type VARCHAR(64) NOT NULL,
            member_id INT(11) NOT NULL,
            chapter_id INT(11) DEFAULT NULL,
            member_registered_id VARCHAR(32) DEFAULT NULL,
            member_name VARCHAR(255) DEFAULT NULL,
            member_zone VARCHAR(100) DEFAULT NULL,
            done_by VARCHAR(191) NOT NULL,
            detail VARCHAR(512) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_member_activity_type (activity_type),
            KEY idx_member_activity_member (member_id),
            KEY idx_member_activity_chapter (chapter_id),
            KEY idx_member_activity_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function b4bc_log_member_created(
    mysqli $mysqli,
    int $memberId,
    ?int $chapterId,
    string $memberRegisteredId,
    string $memberName,
    string $memberZone,
    string $doneBy
): void {
    $st = $mysqli->prepare("
        INSERT INTO b4b_member_chapter_activity_log
            (activity_type, member_id, chapter_id, member_registered_id, member_name, member_zone, done_by, detail)
        VALUES ('member_created', ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$st) {
        return;
    }
    $cid = $chapterId;
    $detail = 'Member created via add_member.php';
    $st->bind_param('iisssss', $memberId, $cid, $memberRegisteredId, $memberName, $memberZone, $doneBy, $detail);
    $st->execute();
    $st->close();
}

function b4bc_log_member_removed_from_chapter(
    mysqli $mysqli,
    int $memberId,
    int $chapterId,
    ?string $memberRegisteredId,
    ?string $memberName,
    ?string $memberZone,
    string $doneBy
): void {
    $st = $mysqli->prepare("
        INSERT INTO b4b_member_chapter_activity_log
            (activity_type, member_id, chapter_id, member_registered_id, member_name, member_zone, done_by, detail)
        VALUES ('member_removed_from_chapter', ?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$st) {
        return;
    }
    $rid = $memberRegisteredId;
    $name = $memberName;
    $zone = $memberZone;
    $detail = 'Member unlinked from chapter via chapter_edit.php';
    $st->bind_param('iisssss', $memberId, $chapterId, $rid, $name, $zone, $doneBy, $detail);
    $st->execute();
    $st->close();
}
