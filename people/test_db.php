<?php
require __DIR__ . '/members_db.php';
$res = $mysqli->query("DESC b4b_members");
while($row = $res->fetch_assoc()) {
    echo $row['Field'] . " " . $row['Key'] . " " . $row['Extra'] . "\n";
}
