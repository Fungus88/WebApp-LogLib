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

<!-- Section 1: Credential form -->
<?php if ($prefill_host !== ''): ?>
<div class="alert alert-info alert-dismissible fade show mb-3" role="alert">
    <i class="fa-solid fa-circle-info me-2"></i>
    Previous session for <strong><?= $prefill_host ?></strong> found.
    Re-enter your <strong>password</strong> and click <strong>Test Connection</strong> to reconnect.
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<div class="card mb-4">
    <div class="card-header">
        <i class="fa-solid fa-plug me-2"></i>Device Credentials
    </div>
    <div class="card-body">
        <form id="credForm">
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
                               placeholder="Password" id="inputPass"
                               autocomplete="new-password">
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
                               placeholder="Leave blank if not required" id="inputSecret"
                               autocomplete="new-password">
                        <button type="button" class="btn btn-outline-secondary toggle-pw"
                                data-target="inputSecret">
                            <i class="fa-solid fa-eye"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Advanced settings (collapsed by default, auto-opened if non-default values) -->
            <div class="col-12 mt-1">
                <a class="small text-decoration-none text-muted" data-bs-toggle="collapse"
                   href="#advancedSettings" role="button" id="advToggle">
                    <i class="fa-solid fa-sliders me-1"></i>Advanced settings
                    <i class="fa-solid fa-chevron-down fa-xs ms-1" id="advChevron"></i>
                </a>
            </div>
            <div class="collapse col-12" id="advancedSettings">
                <div class="row g-3 pt-1">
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
                <button type="button" class="btn btn-primary" id="btnTest">
                    <span id="spinnerTest" class="spinner-border spinner-border-sm me-1 d-none"
                          role="status"></span>
                    <i class="fa-solid fa-plug me-1" id="iconTest"></i>
                    Test Connection
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Section 2: Test result -->
<div id="testResult" class="d-none mb-4"></div>

<!-- Section 3: Run Netmiko SSE terminal -->
<div id="terminalSection" class="d-none mb-4">
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="fa-solid fa-terminal me-1"></i>
            Netmiko Output
            <span id="statusBadge" class="badge bg-secondary ms-1">Running&hellip;</span>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="btnClear">
                <i class="fa-solid fa-trash-can me-1"></i>Clear
            </button>
        </div>
        <div class="card-body p-0">
            <pre id="terminal"
                 style="background:#1e1e1e;color:#d4d4d4;margin:0;padding:1rem;
                        max-height:480px;overflow-y:auto;font-size:.82rem;
                        white-space:pre-wrap;word-break:break-all;"></pre>
        </div>
    </div>
</div>

<!-- Section 4: Interactive terminal -->
<div id="interactiveSection" class="d-none">
    <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="fa-solid fa-terminal me-1"></i>
            Interactive Terminal
            <code class="text-muted small ms-1" id="itHostLabel"></code>
            <span class="badge bg-success ms-1">Connected</span>
            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto me-1" id="btnItClear">
                <i class="fa-solid fa-trash-can me-1"></i>Clear
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger" id="btnDisconnect">
                <i class="fa-solid fa-plug-circle-xmark me-1"></i>Disconnect
            </button>
        </div>
        <div class="card-body p-0">
            <pre id="itOutput"
                 style="background:#1e1e1e;color:#d4d4d4;margin:0;padding:1rem;
                        min-height:200px;max-height:500px;overflow-y:auto;font-size:.82rem;
                        white-space:pre-wrap;word-break:break-all;"></pre>
        </div>
        <div class="card-footer p-2" style="background:#1e1e1e;border-top:1px solid #333;">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span style="color:#888;font-size:.78rem;white-space:nowrap;">Mode:</span>
                <div class="btn-group btn-group-sm" role="group">
                    <input type="radio" class="btn-check" name="termMode" id="modeExec" value="exec" autocomplete="off" checked>
                    <label class="btn btn-outline-success" for="modeExec" style="font-size:.75rem;padding:2px 10px;">
                        <i class="fa-solid fa-terminal me-1"></i>Exec&nbsp;#
                    </label>
                    <input type="radio" class="btn-check" name="termMode" id="modeConfig" value="config" autocomplete="off">
                    <label class="btn btn-outline-warning" for="modeConfig" style="font-size:.75rem;padding:2px 10px;">
                        <i class="fa-solid fa-gear me-1"></i>Config&nbsp;(config)#
                    </label>
                </div>
            </div>
            <div class="input-group input-group-sm">
                <span class="input-group-text font-monospace"
                      style="background:#2d2d2d;border-color:#555;color:#4ec9b0;"
                      id="itPrompt">host#</span>
                <input type="text" id="itCmd" class="form-control font-monospace"
                       style="background:#2d2d2d;color:#d4d4d4;border-color:#555;box-shadow:none;"
                       placeholder="show ip interface brief"
                       autocomplete="off" spellcheck="false">
                <button class="btn btn-success" id="btnSend" style="white-space:nowrap;">
                    <span id="sendSpinner" class="spinner-border spinner-border-sm me-1 d-none"
                          role="status"></span>
                    <i class="fa-solid fa-paper-plane me-1" id="sendIcon"></i>Send
                </button>
            </div>
            <div class="mt-1" style="color:#555;font-size:.75rem;">
                <kbd style="background:#2d2d2d;color:#aaa;border:1px solid #555;padding:1px 4px;">Enter</kbd> to send
                &nbsp;&bull;&nbsp;
                <kbd style="background:#2d2d2d;color:#aaa;border:1px solid #555;padding:1px 4px;">&uarr;</kbd>
                <kbd style="background:#2d2d2d;color:#aaa;border:1px solid #555;padding:1px 4px;">&darr;</kbd>
                for history
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    // ── Advanced settings collapse — auto-open if non-default values present ──
    (function () {
        const el      = document.getElementById('advancedSettings');
        const chevron = document.getElementById('advChevron');
        const py      = document.getElementById('inputPython');
        // Auto-open when Python field has a non-default value
        if (py && py.value !== 'python3' && py.value !== '') {
            el.classList.add('show');
        }
        el.addEventListener('show.bs.collapse',  () => chevron.classList.replace('fa-chevron-down', 'fa-chevron-up'));
        el.addEventListener('hide.bs.collapse',  () => chevron.classList.replace('fa-chevron-up',   'fa-chevron-down'));
    })();

    // ── Password show/hide toggles ────────────────────────────────────────────
    document.querySelectorAll('.toggle-pw').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            const icon  = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });
    });

    // ── Shared helper ─────────────────────────────────────────────────────────
    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ── Section 2 — test result area ──────────────────────────────────────────
    const testResult      = document.getElementById('testResult');
    const terminalSection = document.getElementById('terminalSection');
    const terminal        = document.getElementById('terminal');
    const statusBadge     = document.getElementById('statusBadge');

    let lastTestedHost = '';

    function showTestResult(ok, msg) {
        if (ok) {
            testResult.innerHTML =
                '<div class="alert alert-success d-flex align-items-center gap-2 mb-0 flex-wrap">' +
                '<i class="fa-solid fa-circle-check fa-lg flex-shrink-0"></i>' +
                '<span class="flex-grow-1">' + escHtml(msg) + ' — choose an action:</span>' +
                '<div class="d-flex gap-2 mt-2 w-100">' +
                '<button type="button" class="btn btn-success" id="btnRun" ' +
                        'title="Runs netm.py: automated fixed command set, output streamed live">' +
                    '<i class="fa-solid fa-play me-1"></i>Run Automated Script' +
                    '<small class="d-block fw-normal opacity-75" style="font-size:.72rem;">Runs netm.py &mdash; fixed commands, streamed</small>' +
                '</button>' +
                '<button type="button" class="btn btn-outline-success" id="btnOpenTerminal" ' +
                        'title="Interactive terminal: send commands one at a time">' +
                    '<i class="fa-solid fa-terminal me-1"></i>Open Terminal' +
                    '<small class="d-block fw-normal opacity-75" style="font-size:.72rem;">Interactive &mdash; one command at a time</small>' +
                '</button>' +
                '</div></div>';

            document.getElementById('btnRun').addEventListener('click', startRun);
            document.getElementById('btnOpenTerminal').addEventListener('click', () => openTerminal(lastTestedHost));
        } else {
            testResult.innerHTML =
                '<div class="alert alert-danger d-flex align-items-center gap-2 mb-0">' +
                '<i class="fa-solid fa-circle-xmark fa-lg"></i>' +
                '<span>' + escHtml(msg) + '</span></div>';
        }
        testResult.classList.remove('d-none');
    }

    function setStatus(state) {
        statusBadge.className = 'badge ms-1';
        if (state === 'success') {
            statusBadge.classList.add('bg-success');
            statusBadge.textContent = 'Completed ✓';
        } else if (state === 'error') {
            statusBadge.classList.add('bg-danger');
            statusBadge.textContent = 'Error ✗';
        } else {
            statusBadge.classList.add('bg-secondary');
            statusBadge.textContent = 'Running…';
        }
    }

    // ── Test connection button ─────────────────────────────────────────────────
    document.getElementById('btnTest').addEventListener('click', async () => {
        const btn     = document.getElementById('btnTest');
        const spinner = document.getElementById('spinnerTest');
        const icon    = document.getElementById('iconTest');

        btn.disabled = true;
        spinner.classList.remove('d-none');
        icon.classList.add('d-none');
        testResult.classList.add('d-none');

        try {
            const fd       = new FormData(document.getElementById('credForm'));
            lastTestedHost = (fd.get('host') ?? '').trim();
            const res      = await fetch('netmiko_test.php', { method: 'POST', body: fd });
            const json     = await res.json();
            showTestResult(json.ok, json.msg);
        } catch (err) {
            showTestResult(false, 'Request failed: ' + err.message);
        } finally {
            btn.disabled = false;
            spinner.classList.add('d-none');
            icon.classList.remove('d-none');
        }
    });

    // ── Run Netmiko — SSE stream ───────────────────────────────────────────────
    let activeSource = null;

    function startRun() {
        if (activeSource) {
            activeSource.close();
            activeSource = null;
        }

        terminal.textContent = '';
        setStatus('running');
        terminalSection.classList.remove('d-none');

        const btnRun = document.getElementById('btnRun');
        if (btnRun) btnRun.disabled = true;

        const es = new EventSource('netmiko_stream.php');
        activeSource = es;

        es.onmessage = function (e) {
            terminal.textContent += JSON.parse(e.data) + '\n';
            terminal.scrollTop = terminal.scrollHeight;
        };

        es.addEventListener('done', function (e) {
            es.close();
            activeSource = null;
            setStatus(parseInt(e.data, 10) === 0 ? 'success' : 'error');
            if (btnRun) btnRun.disabled = false;
        });

        es.addEventListener('run-error', function (e) {
            try { terminal.textContent += '[error] ' + JSON.parse(e.data) + '\n'; } catch (_) {}
            es.close();
            activeSource = null;
            setStatus('error');
            if (btnRun) btnRun.disabled = false;
        });

        es.onerror = function () {
            if (es.readyState === EventSource.CLOSED) return;
            es.close();
            activeSource = null;
            setStatus('error');
            if (btnRun) btnRun.disabled = false;
        };
    }

    document.getElementById('btnClear').addEventListener('click', () => {
        terminal.textContent = '';
        setStatus('running');
    });

    // ── Interactive terminal ───────────────────────────────────────────────────
    const interactiveSection = document.getElementById('interactiveSection');
    const itOutput           = document.getElementById('itOutput');
    const itCmd              = document.getElementById('itCmd');

    let cmdHistory    = [];
    let histIdx       = 0;
    let isBusy        = false;
    let currentPrompt = 'host#';

    function updatePrompt() {
        const isConfig = document.getElementById('modeConfig').checked;
        const host     = document.getElementById('itHostLabel').textContent;
        currentPrompt  = host + (isConfig ? '(config)#' : '#');
        document.getElementById('itPrompt').textContent = currentPrompt;
        itCmd.placeholder = isConfig
            ? 'interface GigabitEthernet0/0'
            : 'show ip interface brief';
    }

    document.getElementById('modeExec').addEventListener('change', updatePrompt);
    document.getElementById('modeConfig').addEventListener('change', updatePrompt);

    function openTerminal(host) {
        document.getElementById('itHostLabel').textContent = host;
        // Reset to exec mode on open
        document.getElementById('modeExec').checked = true;
        updatePrompt();
        itOutput.textContent = '-- Connected to ' + host + ' --\n\n';
        interactiveSection.classList.remove('d-none');
        itCmd.focus();
    }

    function appendToIT(text) {
        itOutput.textContent += text + '\n';
        itOutput.scrollTop = itOutput.scrollHeight;
    }

    function setBusy(busy) {
        isBusy = busy;
        itCmd.disabled = busy;
        document.getElementById('btnSend').disabled    = busy;
        document.getElementById('sendSpinner').classList.toggle('d-none', !busy);
        document.getElementById('sendIcon').classList.toggle('d-none', busy);
    }

    async function sendCommand() {
        const cmd = itCmd.value.trim();
        if (!cmd || isBusy) return;

        cmdHistory.push(cmd);
        histIdx = cmdHistory.length;

        appendToIT(currentPrompt + ' ' + cmd);
        itCmd.value = '';
        setBusy(true);

        try {
            const fd   = new FormData();
            const mode = document.querySelector('input[name="termMode"]:checked').value;
            fd.append('action', 'run');
            fd.append('command', cmd);
            fd.append('mode', mode);
            const t0   = Date.now();
            const res  = await fetch('netmiko_cmd.php', { method: 'POST', body: fd });
            const json = await res.json();
            const elapsed = ((Date.now() - t0) / 1000).toFixed(2);

            appendToIT(json.output !== '' ? json.output : '(no output)');
            // Surface DB logging failures — silent before, now shown in the terminal
            if (json.warning) {
                appendToIT('[warning] ' + json.warning);
            }
            // Separator line with elapsed time — helps distinguish slow devices from hung ones
            appendToIT('\u2500\u2500 ' + elapsed + 's \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500');

            if (!json.ok && res.status === 401) {
                appendToIT('\n[Session expired — please test the connection again.]');
                interactiveSection.classList.add('d-none');
            }
        } catch (err) {
            const elapsed = ((Date.now() - t0) / 1000).toFixed(2);
            appendToIT('[network error after ' + elapsed + 's] ' + err.message);
        } finally {
            setBusy(false);
            appendToIT('');     // blank line between commands for readability
            itCmd.focus();
        }
    }

    document.getElementById('btnSend').addEventListener('click', sendCommand);

    // Enter to send; ↑↓ for command history
    itCmd.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            sendCommand();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (histIdx > 0) {
                histIdx--;
                itCmd.value = cmdHistory[histIdx];
            }
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (histIdx < cmdHistory.length - 1) {
                histIdx++;
                itCmd.value = cmdHistory[histIdx];
            } else {
                histIdx = cmdHistory.length;
                itCmd.value = '';
            }
        }
    });

    document.getElementById('btnItClear').addEventListener('click', () => {
        itOutput.textContent = '-- ' + document.getElementById('itHostLabel').textContent + ' --\n\n';
    });

    document.getElementById('btnDisconnect').addEventListener('click', async () => {
        try {
            const fd = new FormData();
            fd.append('action', 'disconnect');
            await fetch('netmiko_cmd.php', { method: 'POST', body: fd });
        } catch (_) {}
        interactiveSection.classList.add('d-none');
        testResult.classList.add('d-none');
        itOutput.textContent = '';
        cmdHistory = [];
        histIdx    = 0;
    });

})();
</script>
