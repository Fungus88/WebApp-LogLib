# Netmiko Log Viewer

A self-contained PHP web application for running [Netmiko](https://github.com/ktbyers/netmiko) SSH automation scripts against network devices and viewing the resulting logs in a filterable, exportable dashboard.

---

## Table of Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Usage](#usage)
- [File Structure](#file-structure)
- [Database Schema](#database-schema)
- [Architecture & Data Flow](#architecture--data-flow)
- [Supported Device Types](#supported-device-types)
- [Troubleshooting](#troubleshooting)
- [Security Notes](#security-notes)

---

## Overview

Netmiko Log Viewer bridges the gap between Python network automation and a browser-based interface. You log in with your own MariaDB credentials, fill in device connection details, and click **Run Netmiko** — the Python script runs on the server, streams its output live to your browser via Server-Sent Events (SSE), and logs all results to a MariaDB database. The Dashboard and Logs tabs let you review, filter, and export everything that was recorded.

No app-level user accounts exist. Authentication is entirely database-credential-based: if your MariaDB user can connect, you're in.

---

## Features

### Run Netmiko
- Enter device credentials (host, username, password, enable secret)
- Real-time output streaming via Server-Sent Events — you see each line as it arrives
- **Advanced settings**: choose the Python executable (full path supported), device type, and SSH timeout
- Status badge shows **Completed ✓** or **Error ✗** when the script finishes
- Supports 8 device types with appropriate commands per platform (see [Supported Device Types](#supported-device-types))

### Dashboard
- Total log entries, distinct devices, total errors, latest timestamp — stat cards
- Per-device breakdown table: event count, error count, command count, last seen
- Event-type breakdown with proportional progress bars

### Log Viewer
- Filter by device host, event type, and date range
- Client-side DataTables: pagination, column sorting, quick search
- Up to 5,000 rows loaded at once
- One-click CSV export (UTF-8 BOM included for Excel compatibility) — filters carry over to the export

### Diagnostics (`diag.php`)
- Auto-refreshing page (every 30 seconds, with pause/resume)
- Shows which Python binaries PHP's process can see
- Tests whether each Python can import netmiko
- Tests the session-stored Python executable specifically
- Displays PHP version, exec() availability, and session device settings

---

## Requirements

### Server
| Component | Minimum | Recommended |
|-----------|---------|-------------|
| PHP | 7.4 | 8.1+ |
| Web server | Apache / nginx / XAMPP | Any |
| MariaDB / MySQL | 10.x / 5.7 | MariaDB 10.6+ |
| Python | 3.8 | 3.10+ |

### PHP Extensions
- `mysqli` — database connectivity
- `session` — credential storage between requests
- `proc_open` / `exec` — spawning the Python process (must not be in `disable_functions`)

### Python Packages
| Package | Required | Purpose |
|---------|----------|---------|
| `netmiko` | **Yes** | SSH connectivity to network devices |
| `mysql-connector-python` | No | Python-side DB logging; app still works without it |

Install with:
```bash
pip install netmiko
pip install mysql-connector-python   # optional
```

If you are on a Linux distribution that enforces PEP 668 (Arch, Ubuntu 23.04+, Debian 12+), install inside a virtual environment:
```bash
python3 -m venv /home/youruser/.venv
source /home/youruser/.venv/bin/activate
pip install netmiko mysql-connector-python
```
Then enter the full path (e.g. `/home/youruser/.venv/bin/python3`) in the **Python Executable** field under Advanced settings.

---

## Installation

1. **Deploy files** — copy the contents of `WWW/` to your web server's document root or a subdirectory.

2. **Verify PHP extensions** — confirm `mysqli` is enabled:
   ```bash
   php -m | grep mysqli
   ```

3. **Ensure Python is accessible** — test from the same user/context the web server runs as:
   ```bash
   # Linux with system Python
   python3 -c "import netmiko; print(netmiko.__version__)"

   # Linux with venv
   /home/youruser/.venv/bin/python3 -c "import netmiko; print(netmiko.__version__)"

   # Windows
   python -c "import netmiko; print(netmiko.__version__)"
   ```

4. **Open the app** in a browser and log in with your MariaDB credentials. The database (`netm_logs_db`) and table (`netm_logs`) are created automatically on first login if they do not exist.

### Windows / XAMPP Notes
- Use `python` (not `python3`) in the Python Executable field — or leave it as the default which is automatically `python` on Windows.
- Make sure Python was installed with **"Add Python to PATH"** checked — otherwise enter the full path (e.g. `C:\Python312\python.exe`).
- The XAMPP Apache service reads the Windows **System** environment variables, so packages installed with a regular `pip install` (no venv) are accessible to it automatically.

---

## Configuration

All configuration is done through the web interface — there are no config files to edit.

### MariaDB Login (`login.php`)
| Field | Description |
|-------|-------------|
| Host | MariaDB server hostname or IP (default: `localhost`) |
| Username | MariaDB user with `CREATE`, `INSERT`, `SELECT` privileges |
| Password | MariaDB password (can be blank) |

The app will create the database and table automatically using these credentials.

### Device Credentials (Run Netmiko page)
| Field | Description |
|-------|-------------|
| Host / IP | IP address or hostname of the network device |
| Username | SSH login username |
| Password | SSH login password |
| Enable Secret | Cisco enable password (leave blank if not needed) |

### Advanced Settings (Run Netmiko page)
| Field | Default | Description |
|-------|---------|-------------|
| Python Executable | `python3` | Path or name of the Python binary that has netmiko installed. Use a full absolute path when netmiko is in a virtual environment (e.g. `/home/user/.venv/bin/python3`) |
| Device Type | `cisco_ios` | Netmiko device driver — determines both the SSH handshake method and which commands are run |
| Timeout | `15` | SSH connection timeout in seconds (5–120) |

All credential and settings values are stored in the PHP session and pre-filled on the next visit.

---

## Usage

### Running Netmiko

1. Navigate to **Run Netmiko** in the sidebar.
2. Fill in the device credentials.
3. If needed, expand **Advanced settings** and set the Python executable, device type, and timeout.
4. Click **Run Netmiko**.
5. Output streams line-by-line into the terminal panel below the form.
6. The status badge updates to **Completed ✓** (exit code 0) or **Error ✗** (non-zero exit).
7. All output is logged to the database and visible in the **Logs** tab.

### Viewing Logs

1. Navigate to **Logs**.
2. Use the filter bar to narrow by device host, event type, or date range.
3. Use the DataTables search box for a quick full-text search across visible rows.
4. Click **CSV** to download the current filtered view.

### Dashboard

The **Dashboard** refreshes automatically on page load and shows aggregate stats across all logged runs.

### Diagnostics

Navigate to `diag.php` (directly in the browser, e.g. `http://localhost/diag.php`) while logged in to see the environment diagnostic table. It auto-refreshes every 30 seconds. Use it to confirm that PHP can find the correct Python and that netmiko is importable from the web server's process context.

---

## File Structure

```
WWW/
├── index.php               Main entry point — session guard, routing, layout shell
├── login.php               MariaDB credential form + connection test
├── logout.php              session_destroy() + redirect to login
├── netmiko_save.php        AJAX endpoint — saves device credentials to $_SESSION
├── netmiko_stream.php      SSE endpoint — spawns netm.py, streams output to browser
├── netm.py                 Python automation script — SSH connect, run commands, log to DB
├── diag.php                Environment diagnostic page (auto-refreshing)
│
├── inc/
│   └── db.php              MySQLi connect using session credentials;
│                           auto-creates netm_logs_db and netm_logs table
│
└── pages/
    ├── dashboard.php       Stat cards + per-device table + event-type breakdown
    ├── logs.php            Filterable log table + DataTables + CSV export link
    ├── export_csv.php      Streams filtered rows as a CSV download
    └── netmiko.php         Run Netmiko UI — credential form + SSE terminal
```

---

## Database Schema

Database name: **`netm_logs_db`** (created automatically)

### `netm_logs`

| Column | Type | Description |
|--------|------|-------------|
| `id` | `INT AUTO_INCREMENT` | Primary key |
| `logged_at` | `DATETIME` | Timestamp of the event (set by Python) |
| `device_host` | `VARCHAR(100)` | IP / hostname of the target device |
| `event_type` | `VARCHAR(20)` | `INFO`, `COMMAND`, `OUTPUT`, `ERROR` |
| `command` | `VARCHAR(255)` | The CLI command that was sent (nullable) |
| `message` | `TEXT` | Full command output or status message |
| `created_at` | `TIMESTAMP` | Row insertion time (set by MariaDB) |

---

## Architecture & Data Flow

```
Browser
  │
  │  1. POST credentials → netmiko_save.php
  │     └─ saves to $_SESSION, returns {ok:true}
  │
  │  2. GET netmiko_stream.php (EventSource / SSE)
  │     │
  │     └─ PHP reads session, builds env vars
  │        │
  │        └─ proc_open(python netm.py)
  │              │
  │              ├─ SSH connect (Netmiko)
  │              ├─ run device commands
  │              ├─ write to ios_readonly.log (flat file fallback)
  │              └─ INSERT into netm_logs (mysql-connector-python, optional)
  │
  │  3. Each stdout/stderr line → SSE "data:" event → terminal panel
  │  4. Process exits → SSE "done:" event → status badge updates
  │
  │  5. Dashboard / Logs tabs query netm_logs via PHP MySQLi
  └─────────────────────────────────────────────────────────────────
```

**Key design decisions:**
- **No credentials in URLs** — device credentials are stored only in `$_SESSION` and passed to Python exclusively via environment variables.
- **Session lock released before blocking calls** — `session_write_close()` is called before `proc_open()` so other browser tabs are not frozen while the script runs.
- **`set_time_limit(0)`** — PHP's default 30-second execution timeout is disabled for the SSE endpoint so long-running scripts (e.g. `show running-config` on a slow device) complete normally.
- **SSE keepalive** — a comment line is sent every 15 seconds to prevent the browser from closing an idle connection during the SSH handshake.
- **DB logging is optional** — if `mysql-connector-python` is not installed, `netm.py` continues running and streams output; only the Python-side DB writes are skipped.

---

## Supported Device Types

| Device Type | Platform | enable() called | Commands run |
|-------------|----------|----------------|--------------|
| `cisco_ios` | Cisco IOS / IOS-XE | Yes | show ip interface brief, show version, show running-config, show logging |
| `cisco_xr` | Cisco IOS-XR | Yes | show interfaces brief, show version, show running-config, show logging |
| `cisco_nxos` | Cisco NX-OS | Yes | show interface brief, show version, show running-config, show logging |
| `cisco_asa` | Cisco ASA | Yes | show interface, show version, show running-config, show logging |
| `juniper_junos` | Juniper JunOS | No | show interfaces terse, show version, show configuration, show log messages |
| `arista_eos` | Arista EOS | Yes | show ip interface brief, show version, show running-config, show logging |
| `hp_procurve` | HP ProCurve | Yes | show interfaces brief, show version, show running-config |
| `linux` | Linux servers | No | ip addr show, uname -a, uptime, df -h |

> **Note:** For unknown device types, netm.py falls back to `show version` and `show interfaces`.

---

## Troubleshooting

### "netmiko is not installed" error
The Python binary being called by PHP does not have netmiko in its environment. This is the most common issue on Linux when netmiko is installed inside a virtual environment.

1. In your terminal (with the venv active), run:
   ```bash
   python3 -c "import sys; print(sys.executable)"
   ```
2. Copy the printed path (e.g. `/home/youruser/.venv/bin/python3`).
3. Paste it into the **Python Executable** field under Advanced settings.
4. Check `diag.php` — the **session python → import netmiko** row should now show **OK**.

### "Failed to start Python" error
PHP cannot find or execute the Python binary at the specified path.
- Verify the path is correct and the file is executable: `ls -la /path/to/python3`
- On Windows, confirm Python is in the system PATH or use the full path like `C:\Python312\python.exe`

### Run Netmiko starts but no output appears / status stays "Running…"
- Check that `proc_open` and `exec` are not in PHP's `disable_functions` (`diag.php` will show this).
- If using nginx, ensure `fastcgi_buffering off` is set for the SSE endpoint, or that `X-Accel-Buffering: no` is respected.
- Check `ios_readonly.log` in the `WWW/` directory — if it has content, the script ran but the SSE stream had a buffering issue.

### MariaDB "privileges" error after login
The MariaDB user needs `CREATE` privilege to auto-create the database and table on first use. Grant it:
```sql
GRANT CREATE, INSERT, SELECT ON netm_logs_db.* TO 'youruser'@'localhost';
FLUSH PRIVILEGES;
```

### SSH connection timeout
Increase the **Timeout** field in Advanced settings. Default is 15 seconds; some devices (especially over WAN or VPN) may need 30–60 seconds.

### `show running-config` cuts off / incomplete output
Netmiko's `send_command()` uses prompt detection to know when output is complete. If the device prompt is non-standard, the command may time out early. This is a Netmiko configuration issue outside the scope of this app.

---

## Security Notes

- **Credentials never appear in URLs** — device and database credentials are stored in PHP sessions and passed to Python only via OS-level environment variables.
- **No shell injection risk** — the Python script path is passed through `escapeshellarg()`; device credentials are injected purely via environment variables with no string interpolation.
- **`diag.php` is login-protected** but does expose server internals (Python paths, PHP version, environment PATH). Do not run this app on a public-facing server without additional access controls.
- **Session-based auth** means that stealing a session cookie gives full access. Use HTTPS in any non-localhost deployment.
- **Database queries** in the log viewer use `mysqli_real_escape_string()` for filter parameters and cast numeric IDs directly — no raw user input reaches SQL.
