<?php
// inc/db.php — Connect using session credentials; auto-create DB, table, and indexes.

define('APP_DB_NAME',    'netm_logs_db');
define('APP_TABLE_NAME', 'netm_logs');

$db_host = $_SESSION['db_host'] ?? '';
$db_user = $_SESSION['db_user'] ?? '';
$db_pass = $_SESSION['db_pass'] ?? '';

$_SESSION['db_name'] = APP_DB_NAME;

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

if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `" . APP_DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
    $errmsg = urlencode(mysqli_error($conn));
    session_destroy();
    header('Location: login.php?err=priv&detail=' . $errmsg);
    exit;
}

if (!mysqli_select_db($conn, APP_DB_NAME)) {
    session_destroy();
    header('Location: login.php?err=conn');
    exit;
}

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

// Add indexes if they don't exist. The @ suppresses the harmless
// "Duplicate key name" error on subsequent page loads when they already exist.
// idx_logged_at  — used by ORDER BY logged_at DESC on every DataTables request
// idx_device_host — used by the device_host filter and per-device GROUP BY
@mysqli_query($conn, "ALTER TABLE `" . APP_TABLE_NAME . "` ADD INDEX `idx_logged_at` (logged_at)");
@mysqli_query($conn, "ALTER TABLE `" . APP_TABLE_NAME . "` ADD INDEX `idx_device_host` (device_host)");
