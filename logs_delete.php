<?php
// logs_delete.php — Bulk-delete netm_logs rows by ID.
// POST ids[] = [1, 2, 3, ...]  → returns {ok, deleted}
ini_set('display_errors', 0);
session_start();

header('Content-Type: application/json');

if (empty($_SESSION['db_user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'msg' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'msg' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/inc/db.php';

$raw_ids = $_POST['ids'] ?? [];
if (!is_array($raw_ids) || empty($raw_ids)) {
    echo json_encode(['ok' => false, 'msg' => 'No IDs provided']);
    exit;
}

// Cast to int and reject anything <= 0
$ids = array_values(
    array_filter(
        array_map('intval', $raw_ids),
        function ($id) { return $id > 0; }
    )
);

if (empty($ids)) {
    echo json_encode(['ok' => false, 'msg' => 'No valid IDs provided']);
    exit;
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types        = str_repeat('i', count($ids));

$stmt = mysqli_prepare($conn, "DELETE FROM netm_logs WHERE id IN ($placeholders)");
if (!$stmt) {
    echo json_encode(['ok' => false, 'msg' => 'Query preparation failed: ' . mysqli_error($conn)]);
    exit;
}

mysqli_stmt_bind_param($stmt, $types, ...$ids);
$ok       = mysqli_stmt_execute($stmt);
$deleted  = mysqli_stmt_affected_rows($stmt);
mysqli_stmt_close($stmt);

echo json_encode(['ok' => $ok, 'deleted' => $deleted]);
