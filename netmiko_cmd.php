<?php
// netmiko_cmd.php — AJAX endpoint for the interactive terminal.
// POST action=run  + command=<cmd> + mode=exec|config → runs command, returns JSON
// POST action=disconnect                              → clears device session vars
ini_set('display_errors', 0);
session_start();

header('Content-Type: application/json');

if (empty($_SESSION['db_user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'output' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'output' => 'Method not allowed']);
    exit;
}

$action = $_POST['action'] ?? 'run';

if ($action === 'disconnect') {
    unset(
        $_SESSION['netm_host'],
        $_SESSION['netm_user'],
        $_SESSION['netm_pass'],
        $_SESSION['netm_secret'],
        $_SESSION['netm_python'],
        $_SESSION['netm_device_type'],
        $_SESSION['netm_timeout']
    );
    echo json_encode(['ok' => true]);
    exit;
}

if (empty($_SESSION['netm_host'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'output' => 'No active device session — test the connection first.']);
    exit;
}

$command = trim($_POST['command'] ?? '');
if ($command === '') {
    echo json_encode(['ok' => false, 'output' => 'Empty command']);
    exit;
}

$mode = $_POST['mode'] ?? 'exec';
if (!in_array($mode, ['exec', 'config'], true)) {
    $mode = 'exec';
}

$host        = $_SESSION['netm_host'];
$user        = $_SESSION['netm_user'];
$pass        = $_SESSION['netm_pass'];
$secret      = $_SESSION['netm_secret'];
$python      = $_SESSION['netm_python']      ?? 'python3';
$device_type = $_SESSION['netm_device_type'] ?? 'cisco_ios';
$timeout     = (int)($_SESSION['netm_timeout'] ?? 15);
$db_host     = $_SESSION['db_host'];
$db_user     = $_SESSION['db_user'];
$db_pass     = $_SESSION['db_pass'];
$db_name     = $_SESSION['db_name'];

$script = __DIR__ . DIRECTORY_SEPARATOR . 'netmiko_cmd.py';
if (!is_file($script)) {
    echo json_encode(['ok' => false, 'output' => 'netmiko_cmd.py not found next to netmiko_cmd.php']);
    exit;
}

$env = array_merge((array)getenv(), [
    'DEVICE_HOST'    => $host,
    'DEVICE_USER'    => $user,
    'DEVICE_PASS'    => $pass,
    'DEVICE_SECRET'  => $secret,
    'DEVICE_TYPE'    => $device_type,
    'DEVICE_TIMEOUT' => (string)$timeout,
    'DEVICE_CMD'     => $command,
    'DEVICE_MODE'    => $mode,
]);

$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];

session_write_close();

$proc = proc_open($python . ' ' . escapeshellarg($script), $descriptors, $pipes, null, $env);

if (!is_resource($proc)) {
    echo json_encode(['ok' => false, 'output' => 'Failed to start Python. Make sure it is installed and in your PATH.']);
    exit;
}

fclose($pipes[0]);
$stdout    = stream_get_contents($pipes[1]);
$stderr    = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit_code = proc_close($proc);

$ok     = ($exit_code === 0);
$output = trim($ok ? $stdout : ($stderr !== '' ? $stderr : $stdout));

if (strncmp($output, 'ERROR:', 6) === 0) {
    $output = trim(substr($output, 6));
}

// ── Log to DB ─────────────────────────────────────────────────────────────────
// If the connection fails the command output is still returned to the user,
// but a warning is included in the response so the failure is visible
// rather than silently ignored.
$db_warning = null;
$log_conn   = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);

if (!$log_conn) {
    $db_warning = 'DB logging failed (' . mysqli_connect_error() . ') — command result was not saved.';
} else {
    mysqli_set_charset($log_conn, 'utf8mb4');
    $stmt = mysqli_prepare(
        $log_conn,
        'INSERT INTO netm_logs (logged_at, device_host, event_type, command, message) VALUES (NOW(), ?, ?, ?, ?)'
    );
    if ($stmt) {
        $event = $ok ? ($mode === 'config' ? 'CONFIG' : 'COMMAND') : 'ERROR';
        mysqli_stmt_bind_param($stmt, 'ssss', $host, $event, $command, $output);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    mysqli_close($log_conn);
}

$response = ['ok' => $ok, 'output' => $output];
if ($db_warning !== null) {
    $response['warning'] = $db_warning;
}
echo json_encode($response);
