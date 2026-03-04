<?php
// inc/db.php — Connect using session credentials; auto-create DB + table.
// Requires session_start() before including.

define('APP_DB_NAME',    'netm_logs_db');
define('APP_TABLE_NAME', 'netm_logs');

$db_host = $_SESSION['db_host'] ?? '';
$db_user = $_SESSION['db_user'] ?? '';
$db_pass = $_SESSION['db_pass'] ?? '';

// Keep session in sync so the topbar and netmiko_stream.php always see the right name.
$_SESSION['db_name'] = APP_DB_NAME;

// Step 1: Connect without selecting a database.
// try/catch required for PHP 8.1+ where mysqli throws exceptions even with @.
try {
    $conn = mysqli_connect($db_host, $db_user, $db_pass);
} catch (Exception $e) {
    $conn = false;
}
if (!$conn) {
    session_destroy();
    header('Location: login.php?err=conn');
    exit;
}

mysqli_set_charset($conn, 'utf8mb4');

// Step 2: Create database if it does not exist
if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `" . APP_DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    $errmsg = urlencode(mysqli_error($conn));
    session_destroy();
    header('Location: login.php?err=priv&detail=' . $errmsg);
    exit;
}

// Step 3: Select the database
if (!mysqli_select_db($conn, APP_DB_NAME)) {
    session_destroy();
    header('Location: login.php?err=conn');
    exit;
}

// Step 4: Create netm_logs table if it does not exist
$create_table_sql = "
CREATE TABLE IF NOT EXISTS `" . APP_TABLE_NAME . "` (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    logged_at   DATETIME     NOT NULL,
    device_host VARCHAR(100) DEFAULT NULL,
    event_type  VARCHAR(20)  DEFAULT 'INFO',
    command     VARCHAR(255) DEFAULT NULL,
    message     TEXT,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

if (!mysqli_query($conn, $create_table_sql)) {
    $errmsg = urlencode(mysqli_error($conn));
    session_destroy();
    header('Location: login.php?err=priv&detail=' . $errmsg);
    exit;
}
