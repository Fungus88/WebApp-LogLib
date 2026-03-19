<?php
// netmiko_stream.php — SSE endpoint that streams netm.py output to the browser.
ini_set('display_errors', 0);
set_time_limit(0);
ignore_user_abort(true);
session_start();

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no');

// Auth check
if (empty($_SESSION['db_user']) || empty($_SESSION['netm_host'])) {
    echo "event: run-error\ndata: \"Not authenticated or no device credentials\"\n\n";
    flush();
    exit;
}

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
$db_host     = $_SESSION['db_host'];
$db_user     = $_SESSION['db_user'];
$db_pass     = $_SESSION['db_pass'];
$db_name     = $_SESSION['db_name'];

session_write_close();

$cwd    = __DIR__;
$script = $cwd . DIRECTORY_SEPARATOR . 'netm.py';

if (!is_file($script)) {
    echo "event: run-error\ndata: \"netm.py not found in " . json_encode($cwd) . "\"\n\n";
    flush();
    exit;
}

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

$proc = proc_open($python . ' ' . escapeshellarg($script), $descriptors, $pipes, $cwd, $env);

if (!is_resource($proc)) {
    echo "event: run-error\ndata: \"Failed to start netm.py. Make sure Python is installed and in your PATH.\"\n\n";
    flush();
    exit;
}

fclose($pipes[0]);
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

// ── Max runtime cap ───────────────────────────────────────────────────────────
// Prevents a hung SSH handshake or unresponsive device from holding a PHP
// process open indefinitely. Without this, set_time_limit(0) above means the
// process can run forever. Five minutes is generous for any legitimate run.
const MAX_RUNTIME_SECONDS = 300;
$start_time     = time();
$last_heartbeat = time();

while (true) {
    $status = proc_get_status($proc);

    // ── Keepalive comment every 15 s so the browser EventSource doesn't time out
    if (time() - $last_heartbeat >= 15) {
        echo ": keepalive\n\n";
        flush();
        $last_heartbeat = time();
    }

    // ── Max runtime guard
    if (time() - $start_time >= MAX_RUNTIME_SECONDS) {
        $msg = '[timeout] Maximum runtime of ' . MAX_RUNTIME_SECONDS . 's reached — process terminated.';
        echo 'data: ' . json_encode($msg) . "\n\n";
        flush();
        proc_terminate($proc);
        // Drain pipes so the process can exit cleanly
        stream_set_blocking($pipes[1], true);
        stream_set_blocking($pipes[2], true);
        while (($line = fgets($pipes[1])) !== false) {} // discard
        while (($line = fgets($pipes[2])) !== false) {} // discard
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        echo "event: done\ndata: 1\n\n";
        flush();
        exit;
    }

    // ── Drain stdout
    while (($line = fgets($pipes[1])) !== false) {
        echo 'data: ' . json_encode(rtrim($line)) . "\n\n";
        flush();
    }

    // ── Drain stderr
    while (($line = fgets($pipes[2])) !== false) {
        echo 'data: ' . json_encode('[stderr] ' . rtrim($line)) . "\n\n";
        flush();
    }

    if (!$status['running']) {
        $exit_code = $status['exitcode'];

        // Drain any final output after the process exits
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
proc_close($proc);

echo "event: done\n";
echo 'data: ' . $exit_code . "\n\n";
flush();
