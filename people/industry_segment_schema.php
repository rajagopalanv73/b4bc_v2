<?php
/**
 * Industry Segment Coordination Wing (ISCW) — schema helpers.
 * Include after members_db.php.
 */

function b4b_industry_segment_ensure_schema(mysqli $mysqli): void
{
    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_industry_segments` (
  `segment_id` int(11) NOT NULL AUTO_INCREMENT,
  `segment_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`segment_id`),
  UNIQUE KEY `uk_segment_name` (`segment_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_industry_segment_roles` (
  `role_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(120) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `reports_to_role_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`role_id`),
  UNIQUE KEY `uk_iscw_role_title` (`title`),
  KEY `idx_isr_reports_to` (`reports_to_role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $col = $mysqli->query("SHOW COLUMNS FROM `b4b_industry_segment_roles` LIKE 'reports_to_role_id'");
    if ($col && $col->num_rows === 0) {
        $mysqli->query("
            ALTER TABLE `b4b_industry_segment_roles`
            ADD COLUMN `reports_to_role_id` int(11) DEFAULT NULL AFTER `sort_order`,
            ADD KEY `idx_isr_reports_to` (`reports_to_role_id`)
        ");
        $chkFk = $mysqli->query("
            SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'b4b_industry_segment_roles'
              AND CONSTRAINT_NAME = 'fk_isr_reports_to'
        ");
        if ($chkFk && $chkFk->num_rows === 0) {
            @$mysqli->query("
                ALTER TABLE `b4b_industry_segment_roles`
                ADD CONSTRAINT `fk_isr_reports_to`
                FOREIGN KEY (`reports_to_role_id`) REFERENCES `b4b_industry_segment_roles` (`role_id`)
                ON DELETE SET NULL
            ");
        }
        if ($chkFk) {
            $chkFk->free();
        }
    }
    if ($col) {
        $col->free();
    }

    $mysqli->query("
CREATE TABLE IF NOT EXISTS `b4b_industry_segment_assignments` (
  `assignment_id` int(11) NOT NULL AUTO_INCREMENT,
  `segment_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`assignment_id`),
  KEY `idx_isa_segment` (`segment_id`),
  KEY `idx_isa_member` (`member_id`),
  KEY `idx_isa_dates` (`start_date`,`end_date`),
  CONSTRAINT `fk_isa_segment` FOREIGN KEY (`segment_id`) REFERENCES `b4b_industry_segments` (`segment_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_isa_role` FOREIGN KEY (`role_id`) REFERENCES `b4b_industry_segment_roles` (`role_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_isa_member` FOREIGN KEY (`member_id`) REFERENCES `b4b_members` (`member_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $roleCount = 0;
    $roleCntRes = $mysqli->query('SELECT COUNT(*) AS c FROM b4b_industry_segment_roles');
    if ($roleCntRes) {
        $roleCount = (int) ($roleCntRes->fetch_assoc()['c'] ?? 0);
        $roleCntRes->free();
    }
    if ($roleCount === 0) {
        $mysqli->query("
INSERT INTO b4b_industry_segment_roles (title, sort_order) VALUES
  ('Lead Coordinator', 10),
  ('Coordinator', 20),
  ('Wing Member', 30)
        ");
    }

    $segmentCount = 0;
    $segCntRes = $mysqli->query('SELECT COUNT(*) AS c FROM b4b_industry_segments');
    if ($segCntRes) {
        $segmentCount = (int) ($segCntRes->fetch_assoc()['c'] ?? 0);
        $segCntRes->free();
    }
    if ($segmentCount === 0) {
        $defaultSegments = [
            ['Construction & Building Materials', 10],
            ['Packaged Food', 20],
            ['Finance', 30],
            ['Manufacture of Industrial Products', 40],
            ['Software', 50],
            ['ITES', 60],
            ['Education', 70],
            ['Consultancies', 80],
        ];
        $ins = $mysqli->prepare('
            INSERT INTO b4b_industry_segments (segment_name, sort_order, is_active)
            VALUES (?, ?, 1)
        ');
        if ($ins) {
            foreach ($defaultSegments as [$name, $order]) {
                $ins->bind_param('si', $name, $order);
                $ins->execute();
            }
            $ins->close();
        }
    }

    b4b_industry_segment_seed_role_hierarchy($mysqli);
    b4b_members_industry_ensure_int_fk($mysqli);
}

function b4b_members_industry_is_int_column(mysqli $mysqli): bool
{
    $colRes = $mysqli->query("SHOW COLUMNS FROM `b4b_members` LIKE 'industry'");
    if (!$colRes || $colRes->num_rows === 0) {
        return false;
    }
    $col = $colRes->fetch_assoc();
    $colRes->free();
    $type = strtolower((string) ($col['Type'] ?? ''));
    return strpos($type, 'int') !== false;
}

function b4b_members_industry_add_fk(mysqli $mysqli): void
{
    $chk = $mysqli->query("
        SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'b4b_members'
          AND CONSTRAINT_NAME = 'fk_b4b_members_industry_segment'
    ");
    if ($chk && $chk->num_rows === 0) {
        @$mysqli->query("
            ALTER TABLE `b4b_members`
            ADD CONSTRAINT `fk_b4b_members_industry_segment`
            FOREIGN KEY (`industry`) REFERENCES `b4b_industry_segments` (`segment_id`)
            ON DELETE SET NULL
        ");
    }
    if ($chk) {
        $chk->free();
    }
}

/**
 * Migrate b4b_members.industry from text to int FK (segment_id).
 */
function b4b_members_industry_ensure_int_fk(mysqli $mysqli): void
{
    $colRes = $mysqli->query("SHOW COLUMNS FROM `b4b_members` LIKE 'industry'");
    if (!$colRes || $colRes->num_rows === 0) {
        $mysqli->query('ALTER TABLE `b4b_members` ADD COLUMN `industry` int(11) DEFAULT NULL');
        $idx = $mysqli->query("SHOW INDEX FROM `b4b_members` WHERE Key_name = 'idx_member_industry'");
        if ($idx && $idx->num_rows === 0) {
            $mysqli->query('ALTER TABLE `b4b_members` ADD KEY `idx_member_industry` (`industry`)');
        }
        if ($idx) {
            $idx->free();
        }
        b4b_members_industry_add_fk($mysqli);
        return;
    }
    $col = $colRes->fetch_assoc();
    $colRes->free();

    if (b4b_members_industry_is_int_column($mysqli)) {
        b4b_members_industry_add_fk($mysqli);
        return;
    }

    $legacyCol = $mysqli->query("SHOW COLUMNS FROM `b4b_members` LIKE 'industry_legacy_text'");
    $hasLegacy = $legacyCol && $legacyCol->num_rows > 0;
    if ($legacyCol) {
        $legacyCol->free();
    }

    if (!$hasLegacy) {
        $mysqli->query("
            ALTER TABLE `b4b_members`
            ADD COLUMN `industry_legacy_text` varchar(200) DEFAULT NULL AFTER `industry`
        ");
        $mysqli->query('UPDATE `b4b_members` SET `industry_legacy_text` = `industry`');
    }

    $mysqli->query('ALTER TABLE `b4b_members` DROP COLUMN `industry`');
    $mysqli->query('ALTER TABLE `b4b_members` ADD COLUMN `industry` int(11) DEFAULT NULL');

    $mysqli->query("
        UPDATE `b4b_members` m
        INNER JOIN `b4b_industry_segments` s
          ON UPPER(TRIM(m.industry_legacy_text)) = UPPER(TRIM(s.segment_name))
        SET m.industry = s.segment_id
        WHERE m.industry_legacy_text IS NOT NULL AND TRIM(m.industry_legacy_text) <> ''
    ");

    $mysqli->query('ALTER TABLE `b4b_members` DROP COLUMN `industry_legacy_text`');
    $mysqli->query('ALTER TABLE `b4b_members` ADD KEY `idx_member_industry` (`industry`)');
    b4b_members_industry_add_fk($mysqli);
}

/**
 * @return array{ok:bool,message:string}
 */
function b4b_industry_segment_delete(mysqli $mysqli, int $segmentId): array
{
    if ($segmentId <= 0) {
        return ['ok' => false, 'message' => 'Invalid segment.'];
    }

    $st = $mysqli->prepare('SELECT segment_id, segment_name FROM b4b_industry_segments WHERE segment_id = ? LIMIT 1');
    if (!$st) {
        return ['ok' => false, 'message' => 'Could not load segment.'];
    }
    $st->bind_param('i', $segmentId);
    $st->execute();
    $segment = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$segment) {
        return ['ok' => false, 'message' => 'Segment not found.'];
    }

    $segmentName = (string) $segment['segment_name'];

    $assignmentCount = 0;
    $ac = $mysqli->prepare('SELECT COUNT(*) AS c FROM b4b_industry_segment_assignments WHERE segment_id = ?');
    if ($ac) {
        $ac->bind_param('i', $segmentId);
        $ac->execute();
        $assignmentCount = (int) ($ac->get_result()->fetch_assoc()['c'] ?? 0);
        $ac->close();
    }

    $mysqli->begin_transaction();
    try {
        $clr = $mysqli->prepare('UPDATE b4b_members SET industry = NULL WHERE industry = ?');
        if (!$clr) {
            throw new RuntimeException('Could not clear member industry links.');
        }
        $clr->bind_param('i', $segmentId);
        $clr->execute();
        $membersCleared = $clr->affected_rows;
        $clr->close();

        $d = $mysqli->prepare('DELETE FROM b4b_industry_segments WHERE segment_id = ?');
        if (!$d) {
            throw new RuntimeException('Could not prepare delete.');
        }
        $d->bind_param('i', $segmentId);
        if (!$d->execute()) {
            throw new RuntimeException($d->error ?: 'Delete failed.');
        }
        if ($d->affected_rows === 0) {
            $d->close();
            throw new RuntimeException('Segment not found.');
        }
        $d->close();

        $mysqli->commit();

        $msg = 'Segment deleted.';
        if ($assignmentCount > 0) {
            $msg .= ' ' . $assignmentCount . ' role assignment(s) removed.';
        }
        if ($membersCleared > 0) {
            $msg .= ' ' . $membersCleared . ' member(s) had industry cleared.';
        }
        return ['ok' => true, 'message' => $msg];
    } catch (Throwable $e) {
        $mysqli->rollback();
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

function b4b_industry_segment_seed_role_hierarchy(mysqli $mysqli): void
{
    $byTitle = [];
    $res = $mysqli->query('SELECT role_id, title FROM b4b_industry_segment_roles');
    if (!$res) {
        return;
    }
    while ($row = $res->fetch_assoc()) {
        $byTitle[(string) $row['title']] = (int) $row['role_id'];
    }
    $res->free();

    $links = [
        'Coordinator' => 'Lead Coordinator',
        'Wing Member' => 'Coordinator',
    ];
    $upd = $mysqli->prepare('
        UPDATE b4b_industry_segment_roles SET reports_to_role_id = ? WHERE role_id = ?
    ');
    if (!$upd) {
        return;
    }
    foreach ($links as $childTitle => $parentTitle) {
        if (!isset($byTitle[$childTitle], $byTitle[$parentTitle])) {
            continue;
        }
        $parentId = $byTitle[$parentTitle];
        $childId = $byTitle[$childTitle];
        $upd->bind_param('ii', $parentId, $childId);
        $upd->execute();
    }
    $upd->close();

    if (isset($byTitle['Lead Coordinator'])) {
        $topId = $byTitle['Lead Coordinator'];
        $clear = $mysqli->prepare('
            UPDATE b4b_industry_segment_roles SET reports_to_role_id = NULL WHERE role_id = ?
        ');
        if ($clear) {
            $clear->bind_param('i', $topId);
            $clear->execute();
            $clear->close();
        }
    }
}

/**
 * @return array<int, array{role_id:int,title:string,sort_order:int,reports_to_role_id:?int,parent_title:?string}>
 */
function b4b_industry_segment_roles_list(mysqli $mysqli): array
{
    $rows = [];
    $sql = "
        SELECT r.role_id, r.title, r.sort_order, r.reports_to_role_id, p.title AS parent_title
        FROM b4b_industry_segment_roles r
        LEFT JOIN b4b_industry_segment_roles p ON p.role_id = r.reports_to_role_id
        ORDER BY r.sort_order ASC, r.title ASC
    ";
    $res = $mysqli->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'role_id' => (int) $row['role_id'],
                'title' => (string) $row['title'],
                'sort_order' => (int) $row['sort_order'],
                'reports_to_role_id' => $row['reports_to_role_id'] !== null ? (int) $row['reports_to_role_id'] : null,
                'parent_title' => $row['parent_title'] !== null ? (string) $row['parent_title'] : null,
            ];
        }
        $res->free();
    }
    return $rows;
}

function b4b_industry_role_reports_to_valid(mysqli $mysqli, int $roleId, ?int $reportsToRoleId): bool
{
    if ($reportsToRoleId === null || $reportsToRoleId <= 0) {
        return true;
    }
    if ($roleId > 0 && $reportsToRoleId === $roleId) {
        return false;
    }
    $visited = [];
    if ($roleId > 0) {
        $visited[$roleId] = true;
    }
    $current = $reportsToRoleId;
    while ($current > 0) {
        if (isset($visited[$current])) {
            return false;
        }
        $visited[$current] = true;
        $st = $mysqli->prepare('SELECT reports_to_role_id FROM b4b_industry_segment_roles WHERE role_id = ? LIMIT 1');
        if (!$st) {
            return false;
        }
        $st->bind_param('i', $current);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row || $row['reports_to_role_id'] === null) {
            break;
        }
        $current = (int) $row['reports_to_role_id'];
    }
    return true;
}

function b4b_industry_role_has_children(mysqli $mysqli, int $roleId): bool
{
    $st = $mysqli->prepare('SELECT 1 FROM b4b_industry_segment_roles WHERE reports_to_role_id = ? LIMIT 1');
    if (!$st) {
        return false;
    }
    $st->bind_param('i', $roleId);
    $st->execute();
    $st->store_result();
    $has = $st->num_rows > 0;
    $st->close();
    return $has;
}

/**
 * Roles ordered top-down (Lead Coordinator first, then children).
 *
 * @return array<int, array>
 */
function b4b_industry_segment_roles_hierarchy_tree(mysqli $mysqli): array
{
    $all = b4b_industry_segment_roles_list($mysqli);
    $byId = [];
    foreach ($all as $role) {
        $byId[$role['role_id']] = $role + ['children' => []];
    }
    $roots = [];
    foreach ($byId as $id => $role) {
        $parentId = $role['reports_to_role_id'];
        if ($parentId !== null && isset($byId[$parentId])) {
            $byId[$parentId]['children'][] = &$byId[$id];
        } else {
            $roots[] = &$byId[$id];
        }
    }
    unset($role);

    $ordered = [];
    $walk = static function (array $node, int $depth) use (&$walk, &$ordered): void {
        $ordered[] = [
            'role_id' => $node['role_id'],
            'title' => $node['title'],
            'sort_order' => $node['sort_order'],
            'reports_to_role_id' => $node['reports_to_role_id'],
            'parent_title' => $node['parent_title'],
            'depth' => $depth,
        ];
        usort($node['children'], static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']
            ?: strcasecmp($a['title'], $b['title']));
        foreach ($node['children'] as $child) {
            $walk($child, $depth + 1);
        }
    };
    usort($roots, static fn(array $a, array $b): int => $a['sort_order'] <=> $b['sort_order']
        ?: strcasecmp($a['title'], $b['title']));
    foreach ($roots as $root) {
        $walk($root, 0);
    }
    return $ordered;
}

function b4b_industry_member_is_active(array $row): bool
{
    return isset($row['member_status']) && (int) $row['member_status'] === 0;
}

/**
 * @return array<int, array{segment_id:int,segment_name:string}>
 */
function b4b_industry_segment_active_list(mysqli $mysqli): array
{
    $rows = [];
    $res = $mysqli->query("
        SELECT segment_id, segment_name, sort_order
        FROM b4b_industry_segments
        WHERE is_active = 1
        ORDER BY sort_order ASC, segment_name ASC
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = [
                'segment_id' => (int) $row['segment_id'],
                'segment_name' => (string) $row['segment_name'],
                'sort_order' => (int) $row['sort_order'],
            ];
        }
        $res->free();
    }
    return $rows;
}

/** @return array<int, string> segment names only */
function b4b_industry_segment_active_names(mysqli $mysqli): array
{
    return array_column(b4b_industry_segment_active_list($mysqli), 'segment_name');
}

function b4b_industry_segment_id_valid(mysqli $mysqli, int $segmentId, bool $activeOnly = true): bool
{
    if ($segmentId <= 0) {
        return false;
    }
    $sql = 'SELECT 1 FROM b4b_industry_segments WHERE segment_id = ?';
    if ($activeOnly) {
        $sql .= ' AND is_active = 1';
    }
    $sql .= ' LIMIT 1';
    $st = $mysqli->prepare($sql);
    if (!$st) {
        return false;
    }
    $st->bind_param('i', $segmentId);
    $st->execute();
    $st->store_result();
    $ok = $st->num_rows > 0;
    $st->close();
    return $ok;
}

/** Accept segment id from form; returns null or valid segment_id. */
function b4b_industry_normalize_segment_id(mysqli $mysqli, $value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    $id = (int) $value;
    if ($id <= 0) {
        return null;
    }
    return b4b_industry_segment_id_valid($mysqli, $id) ? $id : null;
}

function b4b_industry_segment_name_by_id(mysqli $mysqli, ?int $segmentId): string
{
    if ($segmentId === null || $segmentId <= 0) {
        return '';
    }
    $st = $mysqli->prepare('SELECT segment_name FROM b4b_industry_segments WHERE segment_id = ? LIMIT 1');
    if (!$st) {
        return '';
    }
    $st->bind_param('i', $segmentId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (string) $row['segment_name'] : '';
}

