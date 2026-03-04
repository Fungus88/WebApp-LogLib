<?php
// pages/export_csv.php — Stream netm_logs rows as a CSV download.
// Included by index.php BEFORE any HTML output; exits after streaming.
// $conn is available from inc/db.php (included by index.php).

// --- Read & sanitize GET filter params (same as logs.php) ---
$f_device = $_GET['device_host'] ?? '';
$f_event  = $_GET['event_type']  ?? '';
$f_from   = $_GET['date_from']   ?? '';
$f_to     = $_GET['date_to']     ?? '';

$where_parts = [];

if ($f_device !== '') {
    $safe = mysqli_real_escape_string($conn, $f_device);
    $where_parts[] = "device_host = '$safe'";
}
if ($f_event !== '') {
    $safe = mysqli_real_escape_string($conn, $f_event);
    $where_parts[] = "event_type = '$safe'";
}
if ($f_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) {
    $where_parts[] = "logged_at >= '$f_from 00:00:00'";
}
if ($f_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to)) {
    $where_parts[] = "logged_at <= '$f_to 23:59:59'";
}

$where_sql = $where_parts ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

$sql = "SELECT id, logged_at, device_host, event_type, command, message, created_at
        FROM netm_logs $where_sql ORDER BY logged_at ASC";

$result = mysqli_query($conn, $sql);
if (!$result) {
    http_response_code(500);
    echo 'Query failed: ' . htmlspecialchars(mysqli_error($conn));
    exit;
}

// --- Stream CSV ---
$filename = 'netm_logs_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');

// UTF-8 BOM for Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

// Header row
fputcsv($out, ['id', 'logged_at', 'device_host', 'event_type', 'command', 'message', 'created_at']);

// Data rows
while ($row = mysqli_fetch_assoc($result)) {
    fputcsv($out, [
        $row['id'],
        $row['logged_at'],
        $row['device_host'],
        $row['event_type'],
        $row['command'],
        $row['message'],
        $row['created_at'],
    ]);
}

fclose($out);
mysqli_free_result($result);
