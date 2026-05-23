<?php
require 'members_db.php';
$res = $mysqli->query('DESCRIBE b4b_members');
$cols = [];
while($row = $res->fetch_assoc()) $cols[] = $row['Field'] . ' (' . $row['Type'] . ')';
echo "b4b_members columns:\n" . implode("\n", $cols) . "\n\n";
