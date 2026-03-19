<?php
// pages/export_csv.php — Stream netm_logs rows as a CSV download.
// Included by index.php before any HTML output; exits after streaming.
// $conn is available from inc/db.php (included by index.php).

require_once __DIR__ . '/../inc/helpers.php';

$filter  = build_log_where($_GET);
$where   = $filter['sql'];
$values  = $filter['values'];
$types   = $filter['types'];

$col_names = ['id', 'logged_at', 'device_host', 'event_type', 'command', 'message', 'created_at'];
$select    = "SELECT id, logged_at, device_host, event_type, command, message, created_at
              FROM netm_logs";
$suffix    = "ORDER BY logged_at ASC";

// Always use exec_prepared_select — avoids mysqli_stmt_get_result() which
// requires mysqlnd and is not reliably available on XAMPP.
// Pass empty values/types for the no-filter case; the helper handles it cleanly.
$rows = exec_prepared_select(
    $conn,
    "$select $where $suffix",
    $types,
    $values,
    $col_names
);

if ($rows === false) {
    http_response_code(500);
    echo 'Query failed: ' . htmlspecialchars(mysqli_error($conn));
    exit;
}

// ── Stream CSV ────────────────────────────────────────────────────────────────
$filename = 'netm_logs_' . date('Y-m-d_His') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');

// UTF-8 BOM for Excel compatibility
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, $col_names);

foreach ($rows as $row) {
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