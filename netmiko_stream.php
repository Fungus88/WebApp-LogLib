<?php
ini_set('display_errors', 0); // prevent PHP HTML errors from breaking the SSE stream
set_time_limit(0);            // no PHP timeout — netm.py can run longer than 30 s
ignore_user_abort(true);      // keep running even if the browser tab is closed
session_start();

// SSE headers — must be set before any output
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

// Auth check
if (empty($_SESSION['db_user']) || empty($_SESSION['netm_host'])) {
    echo "event: run-error\ndata: \"Not authenticated or no device credentials\"\n\n";
    flush();
    exit;
}

// Flush any existing output buffers
while (ob_get_level()) {
    ob_end_clean();
}
ob_implicit_flush(true);

$host        = $_SESSION['netm_host'];
$user        = $_SESSION['netm_user'];
$pass        = $_SESSION['netm_pass'];
$secret      = $_SESSION['netm_secret'];
$python      = $_SESSION['netm_python']      ?? 'python3';
$device_type = $_SESSION['netm_device_type'] ?? 'cisco_ios';
$timeout     = (int)($_SESSION['netm_timeout'] ?? 15);

$db_host = $_SESSION['db_host'];
$db_user = $_SESSION['db_user'];
$db_pass = $_SESSION['db_pass'];
$db_name = $_SESSION['db_name'];

// Release session lock before the long-running process starts.
// Other browser tabs must not hang waiting for it.
session_write_close();

$cwd = __DIR__;

$env = array_merge((array)getenv(), [
    'DEVICE_HOST'    => $host,
    'DEVICE_USER'    => $user,
    'DEVICE_PASS'    => $pass,
    'DEVICE_SECRET'  => $secret,
    'DEVICE_TYPE'    => $device_type,
    'DEVICE_TIMEOUT' => (string)$timeout,
    'DB_HOST'        => $db_host,
    'DB_USER'        => $db_user,
    'DB_PASS'        => $db_pass,
    'DB_NAME'        => $db_name,
]);

$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

// Python executable is set by the user in the credential form and stored in session.
$script = $cwd . DIRECTORY_SEPARATOR . 'netm.py';
$proc   = proc_open($python . ' ' . escapeshellarg($script), $descriptors, $pipes, $cwd, $env);

if (!is_resource($proc)) {
    echo "event: run-error\ndata: \"Failed to start Python. Check the executable path in Advanced settings.\"\n\n";
    flush();
    exit;
}

fclose($pipes[0]);

// Set non-blocking mode on stdout and stderr
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

// Read both streams until process exits
$last_heartbeat = time();
while (true) {
    $status = proc_get_status($proc);

    // Send a keepalive SSE comment every 15 s so the browser doesn't time out
    // during slow operations (SSH handshake, large command output).
    if (time() - $last_heartbeat >= 15) {
        echo ": keepalive\n\n";
        flush();
        $last_heartbeat = time();
    }

    // Read available lines from stdout
    while (($line = fgets($pipes[1])) !== false) {
        echo 'data: ' . json_encode(rtrim($line)) . "\n\n";
        flush();
    }

    // Read available lines from stderr
    while (($line = fgets($pipes[2])) !== false) {
        echo 'data: ' . json_encode('[stderr] ' . rtrim($line)) . "\n\n";
        flush();
    }

    if (!$status['running']) {
        // Capture the real exit code now — proc_get_status() has already reaped
        // the process via waitpid(), so proc_close() will return -1 afterwards.
        $exit_code = $status['exitcode'];

        // Drain any remaining output after process exits
        stream_set_blocking($pipes[1], true);
        stream_set_blocking($pipes[2], true);
        while (($line = fgets($pipes[1])) !== false) {
            echo 'data: ' . json_encode(rtrim($line)) . "\n\n";
            flush();
        }
        while (($line = fgets($pipes[2])) !== false) {
            echo 'data: ' . json_encode('[stderr] ' . rtrim($line)) . "\n\n";
            flush();
        }
        break;
    }

    usleep(50000); // 50 ms poll interval
}

fclose($pipes[1]);
fclose($pipes[2]);
proc_close($proc); // cleanup only — exit code already captured above

echo 'event: done' . "\n";
echo 'data: ' . $exit_code . "\n\n";
flush();
