<?php
$prefill_host    = htmlspecialchars($_SESSION['netm_host']        ?? '');
$prefill_user    = htmlspecialchars($_SESSION['netm_user']        ?? '');
$prefill_python  = htmlspecialchars($_SESSION['netm_python']      ?? 'python3');
$prefill_type    = $_SESSION['netm_device_type'] ?? 'cisco_ios';
$prefill_timeout = (int)($_SESSION['netm_timeout'] ?? 15);

$device_types = [
    'cisco_ios'     => 'Cisco IOS / IOS-XE',
    'cisco_xr'      => 'Cisco IOS-XR',
    'cisco_nxos'    => 'Cisco NX-OS',
    'cisco_asa'     => 'Cisco ASA',
    'juniper_junos' => 'Juniper JunOS',
    'arista_eos'    => 'Arista EOS',
    'hp_procurve'   => 'HP ProCurve',
    'linux'         => 'Linux',
];
?>

<!-- Credential form -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold py-3">
        <i class="fa-solid fa-plug me-2 text-primary"></i>Device Credentials
    </div>
    <div class="card-body">
        <form id="credForm" autocomplete="off">
            <div class="row g-3">
                <div class="col-sm-6">
                    <label class="form-label">Host / IP</label>
                    <input type="text" class="form-control" name="host"
                           placeholder="192.168.1.1"
                           value="<?= $prefill_host ?>" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Username</label>
                    <input type="text" class="form-control" name="user"
                           placeholder="admin"
                           value="<?= $prefill_user ?>" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <input type="password" class="form-control" name="pass"
                               placeholder="Password" id="inputPass">
                        <button type="button" class="btn btn-outline-secondary toggle-pw"
                                data-target="inputPass">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>
                <div class="col-sm-6">
                    <label class="form-label">Enable Secret <span class="text-muted fw-normal">(optional)</span></label>
                    <div class="input-group">
                        <input type="password" class="form-control" name="secret"
                               placeholder="Leave blank if not required" id="inputSecret">
                        <button type="button" class="btn btn-outline-secondary toggle-pw"
                                data-target="inputSecret">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Advanced settings -->
            <div class="mt-3">
                <a class="small text-decoration-none text-muted" data-bs-toggle="collapse"
                   href="#advancedSettings" role="button" id="advToggle">
                    <i class="fa-solid fa-sliders me-1"></i>Advanced settings
                    <i class="fa-solid fa-chevron-down fa-xs ms-1" id="advChevron"></i>
                </a>
            </div>
            <div class="collapse mt-2" id="advancedSettings">
                <div class="row g-3">
                    <div class="col-sm-5">
                        <label class="form-label">Python Executable</label>
                        <input type="text" class="form-control form-control-sm font-monospace"
                               name="python_exec" id="inputPython"
                               value="<?= $prefill_python ?>" placeholder="python3">
                        <div class="form-text">e.g. <code>python3</code>, <code>python</code>, or a full path</div>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label">Device Type</label>
                        <select class="form-select form-select-sm" name="device_type">
                            <?php foreach ($device_types as $val => $label): ?>
                            <option value="<?= $val ?>"<?= ($prefill_type === $val) ? ' selected' : '' ?>>
                                <?= $label ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label">Timeout <span class="text-muted fw-normal">(sec)</span></label>
                        <input type="number" class="form-control form-control-sm" name="timeout"
                               min="5" max="120" value="<?= $prefill_timeout ?>">
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <button type="button" class="btn btn-success" id="btnRun">
                    <span id="spinnerRun" class="spinner-border spinner-border-sm me-1 d-none"
                          role="status"></span>
                    <i class="fa-solid fa-play me-1" id="iconRun"></i>
                    Run Netmiko
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Output terminal (hidden until Run is clicked) -->
<div id="terminalSection" class="d-none">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex align-items-center gap-2 py-3">
            <i class="fa-solid fa-terminal me-1 text-primary"></i>
            <span class="fw-semibold">Output</span>
            <span id="statusBadge" class="badge bg-secondary ms-1">Running&hellip;</span>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="btnClear">
                <i class="fa-solid fa-trash-can me-1"></i>Clear
            </button>
        </div>
        <div class="card-body p-0">
            <pre id="terminal"
                 style="background:#1e1e1e;color:#d4d4d4;margin:0;padding:1rem;
                        min-height:200px;max-height:520px;overflow-y:auto;
                        font-size:.82rem;white-space:pre-wrap;word-break:break-word;"></pre>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // Password show/hide toggles
    document.querySelectorAll('.toggle-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            var icon  = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });
    });

    // Auto-open advanced section if Python is non-default
    (function () {
        var el      = document.getElementById('advancedSettings');
        var chevron = document.getElementById('advChevron');
        var py      = document.getElementById('inputPython');
        if (py && py.value !== 'python3' && py.value !== '') {
            el.classList.add('show');
            chevron.classList.replace('fa-chevron-down', 'fa-chevron-up');
        }
        el.addEventListener('show.bs.collapse', function () {
            chevron.classList.replace('fa-chevron-down', 'fa-chevron-up');
        });
        el.addEventListener('hide.bs.collapse', function () {
            chevron.classList.replace('fa-chevron-up', 'fa-chevron-down');
        });
    })();

    var terminal        = document.getElementById('terminal');
    var terminalSection = document.getElementById('terminalSection');
    var statusBadge     = document.getElementById('statusBadge');
    var btnRun          = document.getElementById('btnRun');
    var spinnerRun      = document.getElementById('spinnerRun');
    var iconRun         = document.getElementById('iconRun');
    var activeSource    = null;

    function setStatus(state) {
        statusBadge.className = 'badge ms-1';
        if (state === 'success') {
            statusBadge.classList.add('bg-success');
            statusBadge.textContent = 'Completed \u2713';
        } else if (state === 'error') {
            statusBadge.classList.add('bg-danger');
            statusBadge.textContent = 'Error \u2717';
        } else {
            statusBadge.classList.add('bg-secondary');
            statusBadge.textContent = 'Running\u2026';
        }
    }

    function setBusy(busy) {
        btnRun.disabled = busy;
        spinnerRun.classList.toggle('d-none', !busy);
        iconRun.classList.toggle('d-none', busy);
    }

    function appendLine(text) {
        terminal.textContent += text + '\n';
        terminal.scrollTop = terminal.scrollHeight;
    }

    btnRun.addEventListener('click', async function () {
        // Stop any previous run
        if (activeSource) {
            activeSource.close();
            activeSource = null;
        }

        // 1. Save credentials to session via AJAX
        setBusy(true);
        var fd = new FormData(document.getElementById('credForm'));
        try {
            var res  = await fetch('netmiko_save.php', { method: 'POST', body: fd });
            var json = await res.json();
            if (!json.ok) {
                alert(json.msg || 'Failed to save credentials.');
                setBusy(false);
                return;
            }
        } catch (err) {
            alert('Request failed: ' + err.message);
            setBusy(false);
            return;
        }

        // 2. Show terminal and start SSE stream
        terminal.textContent = '';
        setStatus('running');
        terminalSection.classList.remove('d-none');

        var es = new EventSource('netmiko_stream.php');
        activeSource = es;

        es.onmessage = function (e) {
            appendLine(JSON.parse(e.data));
        };

        es.addEventListener('done', function (e) {
            es.close();
            activeSource = null;
            setStatus(parseInt(e.data, 10) === 0 ? 'success' : 'error');
            setBusy(false);
        });

        es.addEventListener('run-error', function (e) {
            try { appendLine('[error] ' + JSON.parse(e.data)); } catch (_) {}
            es.close();
            activeSource = null;
            setStatus('error');
            setBusy(false);
        });

        es.onerror = function () {
            if (es.readyState === EventSource.CLOSED) return;
            es.close();
            activeSource = null;
            setStatus('error');
            setBusy(false);
        };
    });

    document.getElementById('btnClear').addEventListener('click', function () {
        terminal.textContent = '';
        setStatus('running');
    });

})();
</script>
