<?php
// pages/logs.php — Filterable log viewer with DataTables + CSV export link
// $conn is available from inc/db.php (included by index.php)

// --- Build device host dropdown options ---
$device_options = [];
$r = mysqli_query($conn, "SELECT DISTINCT device_host FROM netm_logs WHERE device_host IS NOT NULL ORDER BY device_host");
if ($r) {
    while ($row = mysqli_fetch_row($r)) {
        $device_options[] = $row[0];
    }
}

// --- Build event type dropdown options ---
$event_options = [];
$r = mysqli_query($conn, "SELECT DISTINCT event_type FROM netm_logs WHERE event_type IS NOT NULL ORDER BY event_type");
if ($r) {
    while ($row = mysqli_fetch_row($r)) {
        $event_options[] = $row[0];
    }
}

// --- Read & sanitize GET filter params ---
$f_device = $_GET['device_host'] ?? '';
$f_event  = $_GET['event_type']  ?? '';
$f_from   = $_GET['date_from']   ?? '';
$f_to     = $_GET['date_to']     ?? '';

// --- Build WHERE clause ---
$where_parts = [];

if ($f_device !== '') {
    $safe = mysqli_real_escape_string($conn, $f_device);
    $where_parts[] = "device_host = '$safe'";
}
if ($f_event !== '') {
    $safe = mysqli_real_escape_string($conn, $f_event);
    $where_parts[] = "event_type = '$safe'";
}
if ($f_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) {
    $where_parts[] = "logged_at >= '$f_from 00:00:00'";
}
if ($f_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to)) {
    $where_parts[] = "logged_at <= '$f_to 23:59:59'";
}

$where_sql = $where_parts ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

// --- Fetch rows (limit 5000 for client-side DataTables) ---
$logs = [];
$sql  = "SELECT id, logged_at, device_host, event_type, command, message FROM netm_logs $where_sql ORDER BY logged_at DESC LIMIT 5000";
$r    = mysqli_query($conn, $sql);
if ($r) {
    while ($row = mysqli_fetch_assoc($r)) {
        $logs[] = $row;
    }
}

// --- Build export CSV URL with current filters ---
$export_params = http_build_query(array_filter([
    'page'        => 'export_csv',
    'device_host' => $f_device,
    'event_type'  => $f_event,
    'date_from'   => $f_from,
    'date_to'     => $f_to,
]));
$export_url = 'index.php?' . $export_params;

// switch used for PHP 7.x compatibility (no match())
function event_badge_logs($type) {
    switch (strtoupper($type)) {
        case 'ERROR':   return 'danger';
        case 'WARNING':
        case 'WARN':    return 'warning';
        case 'INFO':    return 'info';
        case 'DEBUG':   return 'secondary';
        case 'SUCCESS': return 'success';
        default:        return 'dark';
    }
}
?>

<!-- Filter bar -->
<form method="get" action="index.php" class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <input type="hidden" name="page" value="logs">
            <div class="col-md-3">
                <label class="form-label fw-semibold small">Device Host</label>
                <select name="device_host" class="form-select form-select-sm">
                    <option value="">— All devices —</option>
                    <?php foreach ($device_options as $d): ?>
                        <option value="<?= htmlspecialchars($d) ?>"
                            <?= ($f_device === $d) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Event Type</label>
                <select name="event_type" class="form-select form-select-sm">
                    <option value="">— All types —</option>
                    <?php foreach ($event_options as $e): ?>
                        <option value="<?= htmlspecialchars($e) ?>"
                            <?= ($f_event === $e) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($e) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Date From</label>
                <input type="date" name="date_from" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($f_from) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold small">Date To</label>
                <input type="date" name="date_to" class="form-control form-control-sm"
                       value="<?= htmlspecialchars($f_to) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                    <i class="fa-solid fa-filter me-1"></i> Filter
                </button>
                <a href="index.php?page=logs" class="btn btn-outline-secondary btn-sm">
                    <i class="fa-solid fa-xmark"></i>
                </a>
                <a href="<?= htmlspecialchars($export_url) ?>" class="btn btn-success btn-sm">
                    <i class="fa-solid fa-file-csv me-1"></i> CSV
                </a>
            </div>
        </div>
    </div>
</form>

<!-- Results -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <span class="fw-semibold">
            <i class="fa-solid fa-list-ul me-2 text-primary"></i>Log Entries
        </span>
        <span class="badge bg-secondary"><?= number_format(count($logs)) ?> row<?= count($logs) !== 1 ? 's' : '' ?></span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($logs)): ?>
            <p class="text-muted p-3 mb-0">
                No log entries found.
                <?= ($where_sql !== '') ? 'Try clearing the filters.' : 'Run <code>netm.py</code> to populate logs.' ?>
            </p>
        <?php else: ?>
        <div class="table-responsive">
            <table id="logsTable" class="table table-striped table-hover table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Logged At</th>
                        <th>Device Host</th>
                        <th>Event Type</th>
                        <th>Command</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="text-muted small"><?= (int)$log['id'] ?></td>
                        <td class="text-nowrap small"><?= htmlspecialchars($log['logged_at'] ?? '') ?></td>
                        <td class="text-nowrap small"><?= htmlspecialchars($log['device_host'] ?? '') ?></td>
                        <td>
                            <span class="badge bg-<?= event_badge_logs($log['event_type'] ?? '') ?>">
                                <?= htmlspecialchars($log['event_type'] ?? '') ?>
                            </span>
                        </td>
                        <td class="small text-nowrap"><code><?= htmlspecialchars($log['command'] ?? '') ?></code></td>
                        <td class="small" style="max-width:420px; white-space:pre-wrap; word-break:break-word;">
                            <?= htmlspecialchars($log['message'] ?? '') ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
$(document).ready(function () {
    if ($('#logsTable').length) {
        $('#logsTable').DataTable({
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order: [[0, 'desc']],
            columnDefs: [
                { orderable: false, targets: 5 }   // message column — skip ordering
            ],
            language: {
                search: 'Quick search:',
            }
        });
    }
});
</script>
