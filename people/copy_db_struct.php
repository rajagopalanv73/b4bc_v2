<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'members_db.php';

/**
 * Script to copy database structure from b4bc_members to ngp_venu without data.
 */

$source_db = "b4bc_members";
$target_db = "ngp_venu";

echo "<h2>Copying Database Structure</h2>";
echo "Source: <b>$source_db</b><br>";
echo "Target: <b>$target_db</b><br><hr>";

// Create target database if it doesn't exist
$sql = "CREATE DATABASE IF NOT EXISTS `$target_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
if ($mysqli->query($sql)) {
    echo "Database `$target_db` checked/created successfully.<br>";
} else {
    die("Error creating database: " . $mysqli->error);
}

// Get all tables from the source database
$tables_result = $mysqli->query("SHOW TABLES FROM `$source_db`") or die($mysqli->error);

$tables_copied = 0;

while ($row = $tables_result->fetch_row()) {
    $table_name = $row[0];
    
    // Get the CREATE TABLE statement for the source table
    $show_create_result = $mysqli->query("SHOW CREATE TABLE `$source_db`.`$table_name`") or die($mysqli->error);
    $show_create_row = $show_create_result->fetch_assoc();
    $create_sql = $show_create_row['Create Table'];
    
    // Switch to target database
    $mysqli->select_db($target_db);
    
    // Drop the table if it exists in the target database
    $mysqli->query("DROP TABLE IF EXISTS `$table_name`") or die($mysqli->error);
    
    // Execute the CREATE TABLE statement in the target database
    if ($mysqli->query($create_sql)) {
        echo "Successfully copied structure for table: <b>$table_name</b><br>";
        $tables_copied++;
    } else {
        echo "<span style='color:red;'>Error creating table `$table_name`: " . $mysqli->error . "</span><br>";
    }
}

echo "<hr>";
echo "Finished! Total tables copied: <b>$tables_copied</b>";
?>
