<?php
session_start();

// Auth guard
if (empty($_SESSION['db_user'])) {
    header('Location: login.php');
    exit;
}

require_once 'inc/db.php';
require_once 'inc/helpers.php';

$page = $_GET['page'] ?? 'dashboard';
$allowed_pages = ['dashboard', 'logs', 'export_csv', 'netmiko', 'system'];
if (!in_array($page, $allowed_pages, true)) {
    $page = 'dashboard';
}

// export_csv streams raw bytes — include it and exit before any HTML
if ($page === 'export_csv') {
    include 'pages/export_csv.php';
    exit;
}

// ── Quick PHP/file checks — instant, no subprocess, used for sidebar badge ────
// Python package checks are slow and only run on the system page itself.
$sys_issues = 0;
if (!extension_loaded('mysqli'))           $sys_issues++;
if (!function_exists('proc_open'))         $sys_issues++;
$_py_files = ['netm.py', 'netmiko_cmd.py', 'netmiko_test_conn.py'];
foreach ($_py_files as $_f) {
    if (!file_exists(__DIR__ . DIRECTORY_SEPARATOR . $_f)) $sys_issues++;
}

$nav_items = [
    'dashboard' => ['icon' => 'fa-gauge-high',     'label' => 'Dashboard'],
    'logs'      => ['icon' => 'fa-list-ul',         'label' => 'Logs'],
    'netmiko'   => ['icon' => 'fa-play-circle',     'label' => 'Run Netmiko'],
    'system'    => ['icon' => 'fa-stethoscope',     'label' => 'System Status'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Netmiko Log Viewer</title>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- DataTables + BS5 -->
    <link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.min.css">

    <!-- jQuery, Bootstrap JS, DataTables — loaded in head so page includes can use $ immediately -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/2.0.8/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.min.js"></script>

    <style>
        body { background: #f8f9fa; }

        /* Sidebar */
        #sidebar {
            min-height: 100vh;
            width: 220px;
            background: #212529;
            position: fixed;
            top: 0; left: 0;
            z-index: 100;
            padding-top: 0;
            transition: width .2s;
        }
        #sidebar .brand {
            display: flex;
            align-items: center;
            gap: .6rem;
            padding: 1rem 1.25rem;
            color: #fff;
            font-weight: 600;
            font-size: 1rem;
            border-bottom: 1px solid #343a40;
            text-decoration: none;
        }
        #sidebar .nav-link {
            color: #adb5bd;
            padding: .55rem 1.25rem;
            border-radius: 0;
            display: flex;
            align-items: center;
            gap: .6rem;
        }
        #sidebar .nav-link:hover,
        #sidebar .nav-link.active {
            color: #fff;
            background: #0d6efd22;
        }
        #sidebar .nav-link.active {
            border-left: 3px solid #0d6efd;
        }
        #sidebar .nav-link i { width: 1.1rem; text-align: center; }

        /* Main content */
        #main-content {
            margin-left: 220px;
        }
        #topbar {
            background: #fff;
            border-bottom: 1px solid #dee2e6;
            position: sticky;
            top: 0;
            z-index: 99;
        }
        #page-body { padding: 1.5rem; }

        /* Responsive */
        @media (max-width: 768px) {
            #sidebar { width: 0; overflow: hidden; }
            #sidebar.show { width: 220px; }
            #main-content { margin-left: 0; }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<nav id="sidebar">
    <a href="index.php" class="brand">
        <i class="fa-solid fa-network-wired text-primary"></i>
        Netmiko Logs
    </a>
    <ul class="nav flex-column mt-2">
        <?php foreach ($nav_items as $key => $item): ?>
        <li class="nav-item">
            <a href="index.php?page=<?= $key ?>"
               class="nav-link <?= ($page === $key) ? 'active' : '' ?>">
                <i class="fa-solid <?= $item['icon'] ?>"></i>
                <?= $item['label'] ?>
                <?php if ($key === 'system' && $sys_issues > 0): ?>
                    <span class="badge bg-danger ms-auto"><?= $sys_issues ?></span>
                <?php endif; ?>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</nav>

<!-- Main -->
<div id="main-content">
    <!-- Top bar -->
    <div id="topbar" class="d-flex align-items-center px-3 py-2 gap-3">
        <button class="btn btn-sm btn-outline-secondary d-md-none" id="sidebarToggle">
            <i class="fa-solid fa-bars"></i>
        </button>
        <span class="fw-semibold flex-grow-1">
            <?= $nav_items[$page]['label'] ?? 'Netmiko Log Viewer' ?>
        </span>
        <span class="text-muted small me-2">
            <i class="fa-solid fa-database me-1"></i>
            <?= htmlspecialchars($_SESSION['db_user'] . '@' . $_SESSION['db_host']) ?>
            / <strong><?= htmlspecialchars($_SESSION['db_name']) ?></strong>
        </span>
        <a href="logout.php" class="btn btn-sm btn-outline-danger">
            <i class="fa-solid fa-right-from-bracket me-1"></i> Logout
        </a>
    </div>

    <!-- Page body -->
    <div id="page-body">
        <?php include "pages/{$page}.php"; ?>
    </div>
</div>

<script>
// Sidebar toggle for mobile
document.getElementById('sidebarToggle')?.addEventListener('click', function () {
    document.getElementById('sidebar').classList.toggle('show');
});
</script>
</body>
</html>
