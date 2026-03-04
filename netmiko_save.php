<?php
// netmiko_save.php — Saves device credentials to session before the SSE run starts.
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

$host = trim($_POST['host'] ?? '');
$user = trim($_POST['user'] ?? '');

if ($host === '' || $user === '') {
    echo json_encode(['ok' => false, 'msg' => 'Host and username are required']);
    exit;
}

$_SESSION['netm_host']        = $host;
$_SESSION['netm_user']        = $user;
$_SESSION['netm_pass']        = $_POST['pass']        ?? '';
$_SESSION['netm_secret']      = $_POST['secret']      ?? '';
$_SESSION['netm_python']      = trim($_POST['python_exec'] ?? 'python3') ?: 'python3';
$_SESSION['netm_device_type'] = trim($_POST['device_type'] ?? 'cisco_ios') ?: 'cisco_ios';
$_SESSION['netm_timeout']     = max(5, min(120, (int)($_POST['timeout'] ?? 15)));

echo json_encode(['ok' => true]);
