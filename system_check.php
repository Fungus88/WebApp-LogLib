<?php
// system_check.php — Runs all environment/dependency checks and returns an
// HTML fragment. Called via AJAX from pages/system.php.
// Never linked directly — always auth-gated through this check.
ini_set('display_errors', 0);
session_start();

if (empty($_SESSION['db_user'])) {
    http_response_code(401);
    echo '<p class="text-danger p-3">Not authenticated.</p>';
    exit;
}

require_once __DIR__ . '/inc/db.php';

// ── Python subprocess helper ──────────────────────────────────────────────────
function py_check(string $python, string $code) {
    if (!function_exists('proc_open')) return null;
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open(
        $python . ' -c ' . escapeshellarg($code),
        $descriptors, $pipes, null, null
    );
    if (!is_resource($proc)) return null;
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout   = '';
    $stderr   = '';
    $deadline = time() + 8;
    while (time() < $deadline) {
        $stdout .= (string)fread($pipes[1], 4096);
        $stderr .= (string)fread($pipes[2], 4096);
        $status  = proc_get_status($proc);
        if (!$status['running']) break;
        usleep(50000);
    }
    stream_set_blocking($pipes[1], true);
    stream_set_blocking($pipes[2], true);
    $stdout .= stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $out = trim($stdout . $stderr);
    return $out !== '' ? $out : null;
}

// ── Determine Python candidates ───────────────────────────────────────────────
$session_python = $_SESSION['netm_python'] ?? '';
$candidates     = array_unique(array_filter([$session_python, 'python3', 'python']));

// ── Run checks ────────────────────────────────────────────────────────────────
$checks = [];

// PHP
$checks['PHP'] = [];
$phpver = PHP_VERSION;
$phpok  = version_compare($phpver, '7.1.0', '>=');
$checks['PHP'][] = ['label' => 'PHP Version',      'value' => $phpver,                          'status' => $phpok       ? 'ok'   : 'fail', 'note' => $phpok       ? '' : 'Requires PHP 7.1 or later.'];
$checks['PHP'][] = ['label' => 'mysqli extension',  'value' => extension_loaded('mysqli') ? 'Loaded' : 'Not loaded', 'status' => extension_loaded('mysqli') ? 'ok' : 'fail', 'note' => extension_loaded('mysqli') ? '' : 'Enable extension=mysqli in php.ini.'];
$checks['PHP'][] = ['label' => 'proc_open()',        'value' => function_exists('proc_open')  ? 'Available' : 'Disabled', 'status' => function_exists('proc_open')  ? 'ok' : 'fail', 'note' => function_exists('proc_open')  ? '' : 'proc_open must not be in disable_functions in php.ini.'];
$checks['PHP'][] = ['label' => 'shell_exec()',       'value' => function_exists('shell_exec') ? 'Available' : 'Disabled', 'status' => function_exists('shell_exec') ? 'ok' : 'warn', 'note' => function_exists('shell_exec') ? '' : 'Not required for core functionality.'];

// Required files
$checks['Required Files'] = [];
$required_files = [
    'netm.py'              => 'Automated run script (streamed output)',
    'netmiko_cmd.py'       => 'Interactive terminal command runner',
    'netmiko_test_conn.py' => 'Connection test script',
];
foreach ($required_files as $filename => $description) {
    $path   = __DIR__ . DIRECTORY_SEPARATOR . $filename;
    $exists = file_exists($path);
    $checks['Required Files'][] = ['label' => $filename, 'value' => $exists ? 'Found' : 'Missing', 'status' => $exists ? 'ok' : 'fail', 'note' => $exists ? $description : "Expected at: $path"];
}

// Python binaries
$checks['Python Binaries'] = [];
foreach ($candidates as $py) {
    $label  = ($py === $session_python && $session_python !== '') ? "$py (configured)" : $py;
    $ver    = py_check($py, 'import sys; print(sys.version)');
    $found  = ($ver !== null && stripos($ver, 'error') === false && stripos($ver, 'not found') === false);
    $crit   = ($py === $session_python && $session_python !== '') || $py === 'python3';
    $checks['Python Binaries'][] = ['label' => $label, 'value' => $found ? trim(explode("\n", $ver)[0]) : 'Not found', 'status' => $found ? 'ok' : ($crit ? 'fail' : 'warn'), 'note' => $found ? '' : 'Install Python 3 or check your PATH.'];
}

// Python packages
$checks['Python Packages'] = [];
$working_python = null;
foreach ($candidates as $py) {
    $v = py_check($py, 'import sys; print(sys.version)');
    if ($v !== null && stripos($v, 'error') === false) { $working_python = $py; break; }
}
if ($working_python === null) {
    $checks['Python Packages'][] = ['label' => 'Package checks skipped', 'value' => '—', 'status' => 'warn', 'note' => 'No working Python binary found.'];
} else {
    $packages = [
        'netmiko'         => ['import netmiko; print(netmiko.__version__)',               'Required for all SSH device operations.',            true],
        'mysql.connector' => ['import mysql.connector; print(mysql.connector.__version__)', 'Required for DB logging from netm.py.',              false],
        'paramiko'        => ['import paramiko; print(paramiko.__version__)',              'SSH transport library used internally by Netmiko.',   true],
    ];
    foreach ($packages as $pkg => $def) {
        list($code, $desc, $critical) = $def;
        $result = py_check($working_python, $code);
        $ok     = ($result !== null
                   && stripos($result, 'error') === false
                   && stripos($result, 'No module') === false
                   && stripos($result, 'ModuleNotFound') === false);
        $ver    = $ok ? trim(explode("\n", $result)[0]) : null;
        $hint   = 'pip install ' . explode('.', $pkg)[0];
        $checks['Python Packages'][] = ['label' => $pkg, 'value' => $ok ? "v$ver (via $working_python)" : 'Not installed', 'status' => $ok ? 'ok' : ($critical ? 'fail' : 'warn'), 'note' => $ok ? $desc : "$desc  Install: $hint"];
    }
}

// Database
$checks['Database'] = [];
$db_ver = null;
$r = @mysqli_query($conn, 'SELECT VERSION() AS v');
if ($r) { $row = mysqli_fetch_assoc($r); $db_ver = $row['v'] ?? null; }
$checks['Database'][] = ['label' => 'MariaDB / MySQL Version', 'value' => $db_ver ?? 'Unknown',                                                  'status' => $db_ver ? 'ok' : 'warn', 'note' => ''];
$checks['Database'][] = ['label' => 'Connected as',            'value' => $_SESSION['db_user'] . '@' . $_SESSION['db_host'],                      'status' => 'ok',                    'note' => ''];
$checks['Database'][] = ['label' => 'Database',                'value' => $_SESSION['db_name'] ?? APP_DB_NAME,                                    'status' => 'ok',                    'note' => ''];

$idx_r = @mysqli_query($conn, "SHOW INDEX FROM netm_logs WHERE Key_name IN ('idx_logged_at','idx_device_host')");
$existing = [];
if ($idx_r) { while ($row = mysqli_fetch_assoc($idx_r)) { $existing[] = $row['Key_name']; } }
foreach (['idx_logged_at', 'idx_device_host'] as $idx) {
    $present = in_array($idx, $existing);
    $checks['Database'][] = ['label' => "Index: $idx", 'value' => $present ? 'Present' : 'Missing', 'status' => $present ? 'ok' : 'warn', 'note' => $present ? '' : "ALTER TABLE netm_logs ADD INDEX $idx (...)"];
}

// ── Tally ─────────────────────────────────────────────────────────────────────
$counts = ['ok' => 0, 'warn' => 0, 'fail' => 0];
foreach ($checks as $group) { foreach ($group as $c) { $counts[$c['status']]++; } }

// ── Badge helper ──────────────────────────────────────────────────────────────
function status_badge(string $status): string {
    switch ($status) {
        case 'ok':   return '<span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>OK</span>';
        case 'warn': return '<span class="badge bg-warning text-dark"><i class="fa-solid fa-triangle-exclamation me-1"></i>Warning</span>';
        case 'fail': return '<span class="badge bg-danger"><i class="fa-solid fa-xmark me-1"></i>Fail</span>';
        default:     return '<span class="badge bg-secondary">Unknown</span>';
    }
}

$ran_at = date('Y-m-d H:i:s');
?>

<!-- Summary cards -->
<div class="row g-3 mb-4">
<?php
$summary_cards = [
    ['color' => 'success', 'icon' => 'fa-circle-check',         'value' => $counts['ok'],   'label' => 'Passed'],
    ['color' => 'warning', 'icon' => 'fa-triangle-exclamation', 'value' => $counts['warn'], 'label' => 'Warnings'],
    ['color' => 'danger',  'icon' => 'fa-circle-xmark',         'value' => $counts['fail'], 'label' => 'Failed'],
];
foreach ($summary_cards as $c): ?>
    <div class="col-sm-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-3 p-3 bg-<?= $c['color'] ?> bg-opacity-10 text-<?= $c['color'] ?>">
                    <i class="fa-solid <?= $c['icon'] ?> fa-lg"></i>
                </div>
                <div>
                    <div class="fw-bold fs-4"><?= $c['value'] ?></div>
                    <div class="text-muted small"><?= $c['label'] ?></div>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php if ($counts['fail'] > 0): ?>
<div class="alert alert-danger mb-4">
    <i class="fa-solid fa-circle-xmark me-2"></i>
    <strong><?= $counts['fail'] ?> critical check<?= $counts['fail'] > 1 ? 's' : '' ?> failed.</strong>
    The app will not work correctly until these are resolved.
</div>
<?php elseif ($counts['warn'] > 0): ?>
<div class="alert alert-warning mb-4">
    <i class="fa-solid fa-triangle-exclamation me-2"></i>
    <strong><?= $counts['warn'] ?> warning<?= $counts['warn'] > 1 ? 's' : '' ?>.</strong>
    Core functionality should work, but some features may be limited.
</div>
<?php else: ?>
<div class="alert alert-success mb-4">
    <i class="fa-solid fa-circle-check me-2"></i>
    <strong>All checks passed.</strong> The environment looks good.
</div>
<?php endif; ?>

<!-- Check groups -->
<?php
$group_icons = [
    'PHP'             => 'fa-code',
    'Required Files'  => 'fa-file-code',
    'Python Binaries' => 'fa-terminal',
    'Python Packages' => 'fa-box',
    'Database'        => 'fa-database',
];
foreach ($checks as $group_name => $group_checks):
    $icon = $group_icons[$group_name] ?? 'fa-circle-dot';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold py-3">
        <i class="fa-solid <?= $icon ?> me-2 text-primary"></i>
        <?= htmlspecialchars($group_name) ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:30%">Check</th>
                    <th style="width:12%">Status</th>
                    <th style="width:28%">Value</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($group_checks as $check): ?>
                <tr class="<?= $check['status'] === 'fail' ? 'table-danger' : ($check['status'] === 'warn' ? 'table-warning' : '') ?>">
                    <td class="fw-semibold small"><?= htmlspecialchars($check['label']) ?></td>
                    <td><?= status_badge($check['status']) ?></td>
                    <td class="font-monospace small"><?= htmlspecialchars($check['value']) ?></td>
                    <td class="small text-muted"><?= htmlspecialchars($check['note']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<div class="text-muted small text-end" id="systemRunAt">
    Checks ran at <?= htmlspecialchars($ran_at) ?>
</div>
