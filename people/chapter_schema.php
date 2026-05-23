<?php
/**
 * Ensures chapter-related tables and b4b_members.chapter_id exist.
 * Include after members_db.php on pages that use chapters.
 */
function b4b_zone_matches(string $a, string $b): bool
{
    return strtoupper(trim($a)) === strtoupper(trim($b));
}

function b4b_zone_normalize(string $zone): string
{
    return strtoupper(trim($zone));
}

/** Active members use member_status = 0. */
function b4b_member_row_is_active(array $row): bool
{
    return isset($row['member_status']) && (int) $row['member_status'] === 0;
}

function b4b_chapter_ensure_schema(mysqli $mysqli): void
{
    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_chapters` (
  `chapter_id` int(11) NOT NULL AUTO_INCREMENT,
  `chapter_name` varchar(200) NOT NULL,
  `zone` varchar(100) NOT NULL,
  `address` text,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`chapter_id`),
  UNIQUE KEY `uk_chapter_name_zone` (`chapter_name`,`zone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_zones` (
  `zone_id` int(11) NOT NULL AUTO_INCREMENT,
  `zone_name` varchar(100) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`zone_id`),
  UNIQUE KEY `uk_zone_name` (`zone_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_chapter_position_types` (
  `position_type_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`position_type_id`),
  UNIQUE KEY `uk_title` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_chapter_leadership` (
  `leadership_id` int(11) NOT NULL AUTO_INCREMENT,
  `chapter_id` int(11) NOT NULL,
  `position_type_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  PRIMARY KEY (`leadership_id`),
  KEY `idx_lead_chapter` (`chapter_id`),
  KEY `idx_lead_member` (`member_id`),
  KEY `idx_lead_dates` (`start_date`,`end_date`),
  CONSTRAINT `fk_lead_chapter` FOREIGN KEY (`chapter_id`) REFERENCES `b4b_chapters` (`chapter_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lead_position` FOREIGN KEY (`position_type_id`) REFERENCES `b4b_chapter_position_types` (`position_type_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_lead_member` FOREIGN KEY (`member_id`) REFERENCES `b4b_members` (`member_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_event_chapters` (
  `event_id` int(11) NOT NULL,
  `chapter_id` int(11) NOT NULL,
  PRIMARY KEY (`event_id`,`chapter_id`),
  KEY `idx_ec_chapter` (`chapter_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $r = $mysqli->query("SHOW COLUMNS FROM `b4b_members` LIKE 'chapter_id'");
    if ($r && $r->num_rows === 0) {
        $mysqli->query("ALTER TABLE `b4b_members` ADD COLUMN `chapter_id` int(11) DEFAULT NULL AFTER `member_zone`");
        $mysqli->query("ALTER TABLE `b4b_members` ADD KEY `idx_member_chapter` (`chapter_id`)");
    }
    if ($r) {
        $r->free();
    }

    $chk = $mysqli->query("
SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'b4b_members'
  AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME = 'fk_b4b_members_chapter'
    ");
    if ($chk && $chk->num_rows === 0) {
        @$mysqli->query("
ALTER TABLE `b4b_members`
ADD CONSTRAINT `fk_b4b_members_chapter`
FOREIGN KEY (`chapter_id`) REFERENCES `b4b_chapters` (`chapter_id`) ON DELETE SET NULL
        ");
    }
    if ($chk) {
        $chk->free();
    }

    // Seed zones table from existing members/chapters in uppercase.
    $seed = $mysqli->query("
SELECT DISTINCT UPPER(TRIM(z)) AS zone_name
FROM (
    SELECT member_zone AS z FROM b4b_members
    UNION ALL
    SELECT zone AS z FROM b4b_chapters
) src
WHERE z IS NOT NULL AND TRIM(z) <> ''
    ");
    if ($seed) {
        $insZone = $mysqli->prepare("INSERT IGNORE INTO b4b_zones (zone_name) VALUES (?)");
        if ($insZone) {
            while ($zr = $seed->fetch_assoc()) {
                $zoneName = trim((string) ($zr['zone_name'] ?? ''));
                if ($zoneName === '') {
                    continue;
                }
                $insZone->bind_param('s', $zoneName);
                $insZone->execute();
            }
            $insZone->close();
        }
        $seed->free();
    }

    // Ensure core position types are always present.
    $mysqli->query("
INSERT INTO b4b_chapter_position_types (title, sort_order) VALUES
  ('President', 10),
  ('Vice President', 20),
  ('Secretary', 30),
  ('Treasurer', 40)
ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order)
    ");
}

/**
 * Replace chapter links for an event (empty array removes all links).
 *
 * @param int[] $chapterIds
 */
function b4b_save_event_chapter_links(mysqli $mysqli, int $eventId, array $chapterIds): void
{
    $del = $mysqli->prepare('DELETE FROM b4b_event_chapters WHERE event_id = ?');
    if ($del) {
        $del->bind_param('i', $eventId);
        $del->execute();
        $del->close();
    }
    $ins = $mysqli->prepare('INSERT INTO b4b_event_chapters (event_id, chapter_id) VALUES (?, ?)');
    if (!$ins) {
        return;
    }
    foreach ($chapterIds as $cid) {
        $cid = (int) $cid;
        if ($cid <= 0) {
            continue;
        }
        $ins->bind_param('ii', $eventId, $cid);
        $ins->execute();
    }
    $ins->close();
}

/** Second Sunday of a given calendar month (year 1-9999, month 1-12). */
function b4b_second_sunday_of_month(int $year, int $month): DateTimeImmutable
{
    $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
    $dow = (int) $first->format('N'); // 1=Mon .. 7=Sun
    $daysUntilSunday = $dow === 7 ? 0 : (7 - $dow);
    $firstSunday = $first->modify("+{$daysUntilSunday} days");
    return $firstSunday->modify('+7 days');
}
