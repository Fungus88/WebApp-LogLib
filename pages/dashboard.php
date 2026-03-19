<?php
// pages/dashboard.php — Per-device stats, event type breakdown, 30-day activity chart.
// $conn is available from inc/db.php (included by index.php).

require_once __DIR__ . '/../inc/helpers.php';

// ── Stat cards — single query instead of four ─────────────────────────────────
// All four values come from one round-trip to MariaDB.
$total_rows    = 0;
$total_devices = 0;
$total_errors  = 0;
$latest_log    = 'N/A';

$r = mysqli_query($conn, "
    SELECT
        COUNT(*)                                                AS total_rows,
        COUNT(DISTINCT device_host)                            AS total_devices,
        SUM(CASE WHEN event_type = 'ERROR' THEN 1 ELSE 0 END) AS total_errors,
        MAX(logged_at)                                         AS latest_log
    FROM netm_logs
");
if ($r) {
    $row           = mysqli_fetch_assoc($r);
    $total_rows    = (int)$row['total_rows'];
    $total_devices = (int)$row['total_devices'];
    $total_errors  = (int)$row['total_errors'];
    $latest_log    = $row['latest_log'] ? htmlspecialchars($row['latest_log']) : 'N/A';
}

// ── Per-device breakdown ──────────────────────────────────────────────────────
$device_rows = [];
$r = mysqli_query($conn, "
    SELECT
        COALESCE(device_host, '(unknown)') AS device_host,
        COUNT(*)                            AS total_events,
        MAX(logged_at)                      AS last_seen,
        SUM(event_type = 'ERROR')           AS error_count,
        SUM(command IS NOT NULL AND command != '') AS cmd_count
    FROM netm_logs
    GROUP BY device_host
    ORDER BY last_seen DESC
");
if ($r) { while ($row = mysqli_fetch_assoc($r)) { $device_rows[] = $row; } }

// ── Event-type breakdown ──────────────────────────────────────────────────────
$event_types = [];
$r = mysqli_query($conn, "
    SELECT COALESCE(event_type, 'UNKNOWN') AS event_type, COUNT(*) AS cnt
    FROM netm_logs
    GROUP BY event_type
    ORDER BY cnt DESC
");
if ($r) { while ($row = mysqli_fetch_assoc($r)) { $event_types[] = $row; } }

// ── 30-day activity chart data ────────────────────────────────────────────────
$daily_raw = [];
$r = mysqli_query($conn, "
    SELECT
        DATE(logged_at) AS day,
        SUM(CASE WHEN event_type = 'ERROR' THEN 1 ELSE 0 END)  AS errors,
        SUM(CASE WHEN event_type != 'ERROR' THEN 1 ELSE 0 END) AS others
    FROM netm_logs
    WHERE logged_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY DATE(logged_at)
    ORDER BY day ASC
");
if ($r) {
    while ($row = mysqli_fetch_assoc($r)) {
        $daily_raw[$row['day']] = [(int)$row['errors'], (int)$row['others']];
    }
}

$chart_labels = [];
$chart_errors = [];
$chart_others = [];
for ($i = 29; $i >= 0; $i--) {
    // Store the timestamp once — used for both the array key and the label
    $ts             = strtotime("-$i days");
    $day            = date('Y-m-d', $ts);
    $chart_labels[] = date('M j', $ts);
    $chart_errors[] = $daily_raw[$day][0] ?? 0;
    $chart_others[] = $daily_raw[$day][1] ?? 0;
}
?>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['icon' => 'fa-table-list',       'color' => 'primary', 'value' => number_format($total_rows),    'label' => 'Total Log Entries'],
        ['icon' => 'fa-server',            'color' => 'success', 'value' => number_format($total_devices), 'label' => 'Distinct Devices'],
        ['icon' => 'fa-circle-xmark',      'color' => 'danger',  'value' => number_format($total_errors),  'label' => 'Total Errors'],
        ['icon' => 'fa-clock-rotate-left', 'color' => 'warning', 'value' => $latest_log,                   'label' => 'Latest Log Timestamp'],
    ];
    foreach ($cards as $c): ?>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="rounded-3 p-3 bg-<?= $c['color'] ?> bg-opacity-10 text-<?= $c['color'] ?>">
                    <i class="fa-solid <?= $c['icon'] ?> fa-lg"></i>
                </div>
                <div>
                    <div class="fw-bold fs-5"><?= $c['value'] ?></div>
                    <div class="text-muted small"><?= $c['label'] ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- 30-day activity chart -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold py-3 d-flex align-items-center gap-2">
                <i class="fa-solid fa-chart-column text-primary"></i>
                Activity — Last 30 Days
                <span class="text-muted fw-normal small ms-1">(errors highlighted)</span>
            </div>
            <div class="card-body" style="height:220px; position:relative;">
                <?php if (array_sum($chart_errors) + array_sum($chart_others) === 0): ?>
                    <p class="text-muted mb-0 mt-3">No data in the last 30 days.</p>
                <?php else: ?>
                    <canvas id="activityChart"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Per-device table -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold py-3">
                <i class="fa-solid fa-server me-2 text-primary"></i>Per-Device Summary
            </div>
            <div class="card-body p-0">
                <?php if (empty($device_rows)): ?>
                    <p class="text-muted p-3 mb-0">No data yet. Run <code>netm.py</code> to populate logs.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0" id="deviceTable">
                        <thead class="table-light">
                            <tr>
                                <th>Device Host</th>
                                <th class="text-end">Events</th>
                                <th class="text-end">Errors</th>
                                <th class="text-end">Commands</th>
                                <th>Last Seen</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($device_rows as $row): ?>
                            <tr>
                                <td><i class="fa-solid fa-network-wired me-1 text-secondary"></i><?= htmlspecialchars($row['device_host']) ?></td>
                                <td class="text-end"><?= number_format((int)$row['total_events']) ?></td>
                                <td class="text-end">
                                    <?php if ((int)$row['error_count'] > 0): ?>
                                        <span class="badge bg-danger"><?= (int)$row['error_count'] ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= number_format((int)$row['cmd_count']) ?></td>
                                <td><small><?= htmlspecialchars($row['last_seen'] ?? '') ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Event-type breakdown -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold py-3">
                <i class="fa-solid fa-chart-pie me-2 text-primary"></i>Event Types
            </div>
            <div class="card-body">
                <?php if (empty($event_types)): ?>
                    <p class="text-muted mb-0">No data yet.</p>
                <?php else: ?>
                    <?php foreach ($event_types as $et): ?>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge bg-<?= event_badge($et['event_type']) ?> fs-6">
                            <?= htmlspecialchars($et['event_type']) ?>
                        </span>
                        <span class="fw-semibold"><?= number_format((int)$et['cnt']) ?></span>
                    </div>
                    <?php if ($total_rows > 0): ?>
                    <div class="progress mb-3" style="height:6px">
                        <div class="progress-bar bg-<?= event_badge($et['event_type']) ?>"
                             style="width:<?= round($et['cnt'] / $total_rows * 100, 1) ?>%"></div>
                    </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js loaded only on dashboard — no need to ship it on every page -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    var canvas = document.getElementById('activityChart');
    if (!canvas) return;

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chart_labels) ?>,
            datasets: [
                {
                    label:           'Errors',
                    data:            <?= json_encode($chart_errors) ?>,
                    backgroundColor: 'rgba(220, 53, 69, 0.85)',
                    stack:           'events',
                },
                {
                    label:           'Other Events',
                    data:            <?= json_encode($chart_others) ?>,
                    backgroundColor: 'rgba(13, 110, 253, 0.40)',
                    stack:           'events',
                },
            ],
        },
        options: {
            responsive:          true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top' },
                tooltip: {
                    callbacks: {
                        footer: function (items) {
                            var total = items.reduce(function (s, i) { return s + i.parsed.y; }, 0);
                            return 'Total: ' + total;
                        },
                    },
                },
            },
            scales: {
                x: { stacked: true, grid: { display: false } },
                y: {
                    stacked:      true,
                    beginAtZero:  true,
                    // stepSize: 1 replaces the deprecated ticks.precision: 0 (Chart.js 4+)
                    ticks:        { stepSize: 1 },
                },
            },
        },
    });
})();
</script>

<script>
$(document).ready(function () {
    if ($('#deviceTable').length && $('#deviceTable tbody tr').length > 5) {
        $('#deviceTable').DataTable({
            pageLength: 10,
            order:      [[4, 'desc']],
        });
    }
});
</script>
