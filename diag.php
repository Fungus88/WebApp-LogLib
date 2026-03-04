<?php
// diag.php — Persistent environment diagnostic page (login-protected).
session_start();
if (empty($_SESSION['db_user'])) {
    die('Not logged in. <a href="login.php">Login first</a>.');
}

function run($cmd) {
    $out = []; $ret = -1;
    exec($cmd . ' 2>&1', $out, $ret);
    return ['output' => implode("\n", $out), 'exit' => $ret];
}

$checks = [];

// Which python3/python binaries are in PHP's PATH
foreach (['python3', 'python'] as $py) {
    $w = run('which ' . $py);
    $checks[] = [
        'label' => 'which ' . $py,
        'ok'    => $w['exit'] === 0,
        'out'   => $w['output'] ?: '(not found in PATH)',
    ];
}

// Can each binary import netmiko?
foreach (['python3', 'python'] as $py) {
    $r = run($py . ' -c "import netmiko, sys; print(sys.executable + \' — netmiko \' + netmiko.__version__)"');
    $checks[] = [
        'label' => $py . ' → import netmiko',
        'ok'    => $r['exit'] === 0,
        'out'   => $r['output'] ?: '(no output)',
    ];
}

// Test the session-stored Python executable specifically
$session_py = $_SESSION['netm_python'] ?? null;
if ($session_py) {
    $r = run(escapeshellarg($session_py) . ' -c "import netmiko, sys; print(sys.executable + \' — netmiko \' + netmiko.__version__)"');
    $checks[] = [
        'label' => 'session python → import netmiko',
        'ok'    => $r['exit'] === 0,
        'out'   => $r['output'] ?: '(no output)',
    ];
}

// exec() available?
$exec_ok = function_exists('exec') &&
           !in_array('exec', array_map('trim', explode(',', ini_get('disable_functions'))));
$checks[] = [
    'label' => 'exec() available',
    'ok'    => $exec_ok,
    'out'   => $exec_ok ? 'yes' : 'DISABLED — Python path auto-detection will not work',
];

// PHP version & OS
$checks[] = [
    'label' => 'PHP version',
    'ok'    => true,
    'out'   => PHP_VERSION . ' (' . PHP_OS . ')',
];

// PATH as seen by PHP's process
$checks[] = [
    'label' => 'PATH (PHP process)',
    'ok'    => true,
    'out'   => getenv('PATH') ?: '(empty)',
];

// Session: device settings
$checks[] = [
    'label' => 'session: netm_python',
    'ok'    => isset($_SESSION['netm_python']),
    'out'   => $_SESSION['netm_python'] ?? '(not set — fill the form and click Run)',
];
$checks[] = [
    'label' => 'session: netm_device_type',
    'ok'    => isset($_SESSION['netm_device_type']),
    'out'   => $_SESSION['netm_device_type'] ?? '(not set)',
];
$checks[] = [
    'label' => 'session: netm_host',
    'ok'    => isset($_SESSION['netm_host']),
    'out'   => $_SESSION['netm_host'] ?? '(not set)',
];

$checked_at = date('H:i:s');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Diagnostics — Netmiko Log Viewer</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="p-4" style="max-width:900px">

<div class="d-flex align-items-center gap-3 mb-1">
    <h4 class="mb-0">Netmiko Diagnostics</h4>
    <button class="btn btn-sm btn-primary" onclick="location.reload()">
        <i class="fa-solid fa-rotate-right me-1"></i>Refresh now
    </button>
    <span class="text-muted small">
        Last checked: <strong id="checkedAt"><?= $checked_at ?></strong>
        &nbsp;&mdash;&nbsp;next in <strong id="countdown">30</strong>s
        <button class="btn btn-sm btn-outline-secondary ms-2" id="toggleAuto">Pause</button>
    </span>
</div>
<p class="text-muted small mb-3">
    Checks run inside the PHP/web-server process — the same environment <code>netmiko_stream.php</code> uses.
</p>

<table class="table table-bordered table-sm align-middle">
    <thead class="table-light">
        <tr>
            <th style="width:240px">Check</th>
            <th style="width:70px">Result</th>
            <th>Detail</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($checks as $c): ?>
    <tr>
        <td class="font-monospace small"><?= htmlspecialchars($c['label']) ?></td>
        <td>
            <?= $c['ok']
                ? '<span class="badge bg-success">OK</span>'
                : '<span class="badge bg-danger">FAIL</span>' ?>
        </td>
        <td class="font-monospace small" style="word-break:break-all">
            <?= htmlspecialchars($c['out']) ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<a href="index.php" class="btn btn-sm btn-outline-secondary">
    &larr; Back to app
</a>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script>
(function () {
    var interval = 30;
    var remaining = interval;
    var running = true;
    var timer;

    function tick() {
        if (!running) return;
        remaining--;
        document.getElementById('countdown').textContent = remaining;
        if (remaining <= 0) location.reload();
    }

    timer = setInterval(tick, 1000);

    document.getElementById('toggleAuto').addEventListener('click', function () {
        running = !running;
        this.textContent = running ? 'Pause' : 'Resume';
        if (running) {
            remaining = interval;
            document.getElementById('countdown').textContent = remaining;
        }
    });
})();
</script>
</body>
</html>
