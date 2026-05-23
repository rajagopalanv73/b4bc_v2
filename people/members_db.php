<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Remote host: allow this web server IP on MySQL (or use localhost if DB is on the same host).
// $servername = "92.204.172.30";
// $servername = "157.119.43.49";
// $port = 3306;
// $username = "b4bc_dbadmin";
// $password = '$ri9iVaas@@';
// $dbname = "b4bc_members";

$servername = "193.203.184.149";
$port = 3306;
$username = "u482963442_events_db_mgr";
$password = '@Chennai2026';
$dbname = "u482963442_events_mgmt";

$mysqli = new mysqli($servername, $username, $password, $dbname, $port);



// Check connection

if ($mysqli->connect_errno) {

    echo "Failed to connect to MySQL: " . $mysqli->connect_error;

//   exit();

}

$mysqli->query("SET SESSION sql_mode = ''");