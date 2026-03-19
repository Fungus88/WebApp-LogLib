<?php
// logs_data.php — Server-side DataTables JSON endpoint for the Logs page.
//
// Column index → DB column mapping (must match logs.php table definition):
//   0 = checkbox (not orderable)
//   1 = id
//   2 = logged_at
//   3 = device_host
//   4 = event_type
//   5 = command
//   6 = message (not orderable)

ob_start();
ini_set('display_errors', 0);

// Surface non-fatal PHP errors as JSON so DataTables never hangs silently
set_error_handler(function ($sev, $msg, $file, $line) {
    ob_end_clean();
    header('Content-Type: application/json');
    echo json_encode(['error' => "PHP error ($sev): $msg in $file line $line"]);
    exit;
});

// Surface fatal errors as JSON
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_end_clean();
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Fatal PHP error: ' . $err['message'] . ' in ' . $err['file'] . ' line ' . $err['line']]);
    }
});

session_start();
header('Content-Type: application/json');

if (empty($_SESSION['db_user'])) {
    ob_end_clean();
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/helpers.php';

// ── DataTables params ─────────────────────────────────────────────────────────
$draw   = (int)($_GET['draw']   ?? 1);
$start  = max(0, (int)($_GET['start']  ?? 0));
$length = max(1, min(500, (int)($_GET['length'] ?? 25)));

$search_val = trim($_GET['search']['value'] ?? '');

$col_map = [
    1 => 'id',
    2 => 'logged_at',
    3 => 'device_host',
    4 => 'event_type',
    5 => 'command',
];
$order_col_idx = (int)($_GET['order'][0]['column'] ?? 2);
$order_col     = $col_map[$order_col_idx] ?? 'logged_at';
$order_dir     = (strtoupper($_GET['order'][0]['dir'] ?? 'DESC') === 'ASC') ? 'ASC' : 'DESC';

// ── Total unfiltered count ────────────────────────────────────────────────────
$total_records = exec_prepared_count($conn, 'SELECT COUNT(*) FROM netm_logs', '', []);

// ── Build WHERE ───────────────────────────────────────────────────────────────
// substr(..., 6) strips the literal "WHERE " prefix.
// Never use ltrim() here — it strips individual characters and corrupts any
// column name beginning with W, H, E, R, or a space.
$filter      = build_log_where($_GET);
$where_parts = $filter['sql'] !== '' ? [substr($filter['sql'], 6)] : [];
$bind_values = $filter['values'];
$bind_types  = $filter['types'];

// DataTables global search — full-text across key columns
if ($search_val !== '') {
    $like          = '%' . $search_val . '%';
    $where_parts[] = '(device_host LIKE ? OR event_type LIKE ? OR command LIKE ? OR message LIKE ?)';
    $bind_values   = array_merge($bind_values, [$like, $like, $like, $like]);
    $bind_types   .= 'ssss';
}

$where_sql = $where_parts ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

// ── Filtered count ────────────────────────────────────────────────────────────
// Always use exec_prepared_count even when $bind_values is empty —
// the helper handles the no-parameter case cleanly, removing the dual code path.
$filtered_records = exec_prepared_count(
    $conn,
    "SELECT COUNT(*) FROM netm_logs $where_sql",
    $bind_types,
    $bind_values
);
if ($filtered_records === false) {
    ob_end_clean();
    echo json_encode(['error' => 'Count query failed: ' . mysqli_error($conn)]);
    exit;
}

// ── Data page ─────────────────────────────────────────────────────────────────
// LIMIT/OFFSET inlined as integers — safe, and avoids two extra bind slots.
$col_names = ['id', 'logged_at', 'device_host', 'event_type', 'command', 'message'];
$data_sql  = "SELECT id, logged_at, device_host, event_type, command, message
              FROM netm_logs
              $where_sql
              ORDER BY $order_col $order_dir
              LIMIT $length OFFSET $start";

$rows = exec_prepared_select($conn, $data_sql, $bind_types, $bind_values, $col_names);
if ($rows === false) {
    ob_end_clean();
    echo json_encode(['error' => 'Data query failed: ' . mysqli_error($conn)]);
    exit;
}

ob_end_clean();
echo json_encode([
    'draw'            => $draw,
    'recordsTotal'    => $total_records,
    'recordsFiltered' => $filtered_records,
    'data'            => $rows,
]);
