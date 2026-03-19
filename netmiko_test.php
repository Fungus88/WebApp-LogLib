<?php
// netmiko_test.php — AJAX endpoint: test SSH connectivity to a device.
// On success stores device credentials in session and returns {ok:true}.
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

$host        = trim($_POST['host']        ?? '');
$user        = trim($_POST['user']        ?? '');
$pass        =      $_POST['pass']        ?? '';
$secret      = trim($_POST['secret']      ?? '');
$python      = trim($_POST['python_exec'] ?? $_SESSION['netm_python']      ?? 'python3');
$device_type = trim($_POST['device_type'] ?? $_SESSION['netm_device_type'] ?? 'cisco_ios');
$timeout     = max(5, min(120, (int)($_POST['timeout'] ?? $_SESSION['netm_timeout'] ?? 15)));
if ($python === '') $python = 'python3';

if ($host === '' || $user === '') {
    echo json_encode(['ok' => false, 'msg' => 'Host and username are required']);
    exit;
}

// External script — credentials pass via env vars, no shell injection risk
$script = __DIR__ . DIRECTORY_SEPARATOR . 'netmiko_test_conn.py';
if (!is_file($script)) {
    echo json_encode(['ok' => false, 'msg' => 'netmiko_test_conn.py not found next to netmiko_test.php']);
    exit;
}

$env = array_merge((array)getenv(), [
    'DEVICE_HOST'    => $host,
    'DEVICE_USER'    => $user,
    'DEVICE_PASS'    => $pass,
    'DEVICE_SECRET'  => $secret,
    'DEVICE_TYPE'    => $device_type,
    'DEVICE_TIMEOUT' => (string)$timeout,
]);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

// Release session lock before the blocking Python call
session_write_close();

$proc = proc_open($python . ' ' . escapeshellarg($script), $descriptors, $pipes, null, $env);

if (!is_resource($proc)) {
    echo json_encode(['ok' => false, 'msg' => 'Failed to start Python. Make sure it is installed and in your PATH.']);
    exit;
}

fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($proc);

$output = trim($stdout . $stderr);

if (strncmp($output, 'OK', 2) === 0) {
    session_start();
    $_SESSION['netm_host']        = $host;
    $_SESSION['netm_user']        = $user;
    $_SESSION['netm_pass']        = $pass;
    $_SESSION['netm_secret']      = $secret;
    $_SESSION['netm_python']      = $python;
    $_SESSION['netm_device_type'] = $device_type;
    $_SESSION['netm_timeout']     = $timeout;
    session_write_close();
    echo json_encode(['ok' => true, 'msg' => 'Connected to ' . $host]);
} else {
    $msg = $output !== '' ? $output : 'Unknown error';
    if (strncmp($msg, 'ERROR:', 6) === 0) {
        $msg = substr($msg, 6);
    }
    echo json_encode(['ok' => false, 'msg' => trim($msg)]);
}
