<?php
/**
 * Audit tables for admin registration cancellations and attendance unmarks.
 */
declare(strict_types=1);

function b4bc_ensure_event_audit_tables(mysqli $mysqli): void
{
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_event_registration_cancellation_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            event_id INT(11) NOT NULL,
            member_id INT(11) NOT NULL,
            cancelled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reason VARCHAR(512) NOT NULL,
            done_by VARCHAR(191) NOT NULL,
            PRIMARY KEY (id),
            KEY idx_registration_cancel_event (event_id),
            KEY idx_registration_cancel_member (member_id),
            KEY idx_registration_cancel_at (cancelled_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $mysqli->query("
        CREATE TABLE IF NOT EXISTS b4b_event_attendance_unmark_log (
            id INT(11) NOT NULL AUTO_INCREMENT,
            event_id INT(11) NOT NULL,
            member_id INT(11) NOT NULL,
            unmarked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reason VARCHAR(512) NOT NULL,
            done_by VARCHAR(191) NOT NULL,
            PRIMARY KEY (id),
            KEY idx_attendance_unmark_event (event_id),
            KEY idx_attendance_unmark_member (member_id),
            KEY idx_attendance_unmark_at (unmarked_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}
