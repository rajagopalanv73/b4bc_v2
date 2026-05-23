<?php
require 'members_db.php';
$res = $mysqli->query('DESCRIBE b4b_event_attendance');
$cols = [];
if ($res) {
    while($row = $res->fetch_assoc()) $cols[] = $row['Field'] . ' (' . $row['Type'] . ')';
    echo "b4b_event_attendance columns:\n" . implode("\n", $cols) . "\n\n";
} else {
    echo "No b4b_event_attendance table or error.\n";
}
