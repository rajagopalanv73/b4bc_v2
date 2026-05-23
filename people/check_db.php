<?php
require 'members_db.php';
$res = $mysqli->query('DESCRIBE b4b_event_registrations');
$cols = [];
while($row = $res->fetch_assoc()) $cols[] = $row['Field'] . ' (' . $row['Type'] . ')';
echo "b4b_event_registrations columns:\n" . implode("\n", $cols) . "\n\n";

$res2 = $mysqli->query('SHOW TABLES LIKE "%attendance%"');
while($row = $res2->fetch_array()) echo "Found attendance related table: " . $row[0] . "\n";
