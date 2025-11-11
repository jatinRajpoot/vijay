<?php
// config.php - handles database connection and ensures required schema exists.

$host = 'localhost';
$user = 'root';
$pass = '';
$dbName = 'studytracker_db';
$tableName = 'studytracker';

$mysqli = new mysqli($host, $user, $pass);
if ($mysqli->connect_errno) {
    http_response_code(500);
    die('Failed to connect to MySQL: ' . $mysqli->connect_error);
}

// Create database if needed and select it.
if (!$mysqli->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    http_response_code(500);
    die('Failed to ensure database exists: ' . $mysqli->error);
}

if (!$mysqli->select_db($dbName)) {
    http_response_code(500);
    die('Failed to select database: ' . $mysqli->error);
}

$createTableSQL = "CREATE TABLE IF NOT EXISTS `$tableName` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `record_type` ENUM('USER','STUDY') NOT NULL,
    `user_identifier` VARCHAR(255) NOT NULL,
    `display_name` VARCHAR(255) DEFAULT NULL,
    `password_hash` VARCHAR(255) DEFAULT NULL,
    `subject` VARCHAR(255) DEFAULT NULL,
    `topic` VARCHAR(255) DEFAULT NULL,
    `study_minutes` INT DEFAULT NULL,
    `status` ENUM('pending','completed') DEFAULT 'pending',
    `study_date` DATE DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_record_type` (`user_identifier`, `record_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if (!$mysqli->query($createTableSQL)) {
    http_response_code(500);
    die('Failed to ensure table exists: ' . $mysqli->error);
}

$columnCheck = $mysqli->query("SHOW COLUMNS FROM `$tableName` LIKE 'display_name'");
if ($columnCheck && $columnCheck->num_rows === 0) {
    if (!$mysqli->query("ALTER TABLE `$tableName` ADD COLUMN `display_name` VARCHAR(255) DEFAULT NULL AFTER `user_identifier`")) {
        http_response_code(500);
        die('Failed to add display_name column: ' . $mysqli->error);
    }
}
if ($columnCheck instanceof mysqli_result) {
    $columnCheck->free();
}

?>  
