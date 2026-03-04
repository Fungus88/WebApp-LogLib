<?php
session_start();

// Already logged in
if (!empty($_SESSION['db_user'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = trim($_POST['db_host'] ?? 'localhost');
    $user = trim($_POST['db_user'] ?? '');
    $pass = $_POST['db_pass'] ?? '';

    if ($host === '' || $user === '') {
        $error = 'Host and username are required.';
    } else {
        // Test connection (no DB selected yet).
        // try/catch required for PHP 8.1+ where mysqli throws exceptions even with @.
        try {
            $conn = mysqli_connect($host, $user, $pass);
        } catch (Exception $e) {
            $conn  = false;
            $error = 'Connection failed: ' . $e->getMessage();
        }
        if ($conn === false && $error === '') {
            $error = 'Connection failed: ' . mysqli_connect_error();
        }
        if ($conn) {
            mysqli_close($conn);
            $_SESSION['db_host'] = $host;
            $_SESSION['db_user'] = $user;
            $_SESSION['db_pass'] = $pass;
            header('Location: index.php');
            exit;
        }
    }
}

$conn_err = $_GET['err'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login — Netmiko Log Viewer</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        body { background: #f0f2f5; }
        .login-card { max-width: 420px; margin: 80px auto; }
        .brand-icon { font-size: 2rem; color: #0d6efd; }
    </style>
</head>
<body>
<div class="login-card">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <i class="fa-solid fa-network-wired brand-icon"></i>
                <h4 class="mt-2 mb-0">Netmiko Log Viewer</h4>
                <small class="text-muted">Sign in with your MariaDB credentials</small>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-circle-exclamation me-1"></i>
                    <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($conn_err === 'conn'): ?>
                <div class="alert alert-warning" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Session expired or connection lost. Please log in again.
                </div>
            <?php endif; ?>

            <?php if ($conn_err === 'priv'): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fa-solid fa-circle-exclamation me-1"></i>
                    The database user does not have enough privileges to create
                    the database or table. Grant <strong>CREATE</strong> privilege
                    and try again.
                    <?php if (!empty($_GET['detail'])): ?>
                        <hr class="my-2">
                        <small class="font-monospace"><?= htmlspecialchars(urldecode($_GET['detail'])) ?></small>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <form method="post" action="login.php" novalidate>
                <div class="mb-3">
                    <label for="db_host" class="form-label">Host</label>
                    <input type="text" class="form-control" id="db_host" name="db_host"
                           value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>"
                           placeholder="localhost" required>
                </div>
                <div class="mb-3">
                    <label for="db_user" class="form-label">Username</label>
                    <input type="text" class="form-control" id="db_user" name="db_user"
                           value="<?= htmlspecialchars($_POST['db_user'] ?? '') ?>"
                           placeholder="root" required autocomplete="username">
                </div>
                <div class="mb-3">
                    <label for="db_pass" class="form-label">Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="db_pass" name="db_pass"
                               placeholder="(leave blank if none)" autocomplete="current-password">
                        <button class="btn btn-outline-secondary" type="button" id="togglePass"
                                title="Toggle password visibility">
                            <i class="fa-solid fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>
                <div class="mb-4 text-muted small">
                    <i class="fa-solid fa-database me-1"></i>
                    Will connect to database <strong>netm_logs_db</strong> and
                    create it automatically if it does not exist.
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fa-solid fa-right-to-bracket me-1"></i> Connect
                </button>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePass').addEventListener('click', function () {
    const input = document.getElementById('db_pass');
    const icon  = document.getElementById('eyeIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
});
</script>
</body>
</html>
