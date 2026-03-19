"""
netm.py — Connect to a network device via Netmiko, run show commands, log output.

Device and DB credentials are injected entirely via environment variables by
netmiko_stream.php — nothing is hard-coded here.

Configuring which commands to run
----------------------------------
Set the SHOW_COMMANDS environment variable to a comma-separated list:

    SHOW_COMMANDS="show ip interface brief,show version"

If the variable is absent or empty, the default four commands are used.
"""
import os
import sys
from datetime import datetime

try:
    import mysql.connector
    _mysql_available = True
except ImportError:
    _mysql_available = False

try:
    from netmiko import ConnectHandler
except ImportError:
    print("[ERROR] netmiko is not installed. Run: pip install netmiko", flush=True)
    sys.exit(1)

# ── Warn early if DB logging will be silently skipped ────────────────────────
if not _mysql_available:
    print(
        "[WARNING] mysql-connector-python is not installed — output will not be "
        "saved to the database. Run: pip install mysql-connector-python",
        flush=True,
    )

# ── Script-relative flat-file log (fallback when DB is unavailable) ──────────
SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
log_file   = os.path.join(SCRIPT_DIR, "ios_readonly.log")

# ── Device credentials (injected by netmiko_stream.php) ─────────────────────
device = {
    "device_type": os.environ.get("DEVICE_TYPE",    "cisco_ios"),
    "host":        os.environ.get("DEVICE_HOST",    "192.168.1.1"),
    "username":    os.environ.get("DEVICE_USER",    "admin"),
    "password":    os.environ.get("DEVICE_PASS",    "password"),
    "secret":      os.environ.get("DEVICE_SECRET",  ""),
    "timeout":     int(os.environ.get("DEVICE_TIMEOUT", "15")),
}

# ── DB credentials (injected by netmiko_stream.php) ─────────────────────────
DB_CONFIG = {
    "host":     os.environ.get("DB_HOST", "localhost"),
    "user":     os.environ.get("DB_USER", "root"),
    "password": os.environ.get("DB_PASS", ""),
    "database": os.environ.get("DB_NAME", "netm_logs_db"),
}

# ── Configurable command list ────────────────────────────────────────────────
_DEFAULT_COMMANDS = [
    "show ip interface brief",
    "show running-config",
    "show version",
    "show logging",
]

_env_cmds     = os.environ.get("SHOW_COMMANDS", "").strip()
show_commands = (
    [c.strip() for c in _env_cmds.split(",") if c.strip()]
    if _env_cmds
    else _DEFAULT_COMMANDS
)


def write_log(message):
    """Append a timestamped line to the local flat log."""
    with open(log_file, "a") as f:
        f.write(f"{datetime.now()} - {message}\n")


def db_connect():
    if not _mysql_available:
        return None
    try:
        return mysql.connector.connect(**DB_CONFIG)
    except mysql.connector.Error as e:
        write_log(f"DB connection failed: {e}")
        return None


def db_log(conn, cursor, event_type, message, command=None):
    if conn is None or cursor is None:
        return
    sql = (
        "INSERT INTO netm_logs (logged_at, device_host, event_type, command, message) "
        "VALUES (%s, %s, %s, %s, %s)"
    )
    cursor.execute(sql, (datetime.now(), device["host"], event_type, command, message))
    conn.commit()


conn   = db_connect()
cursor = conn.cursor() if conn else None

connection = None

try:
    print(f"Connecting to {device['host']}...", flush=True)
    connection = ConnectHandler(**device)
    connection.enable()

    write_log("Sikeres csatlakozás")
    db_log(conn, cursor, "INFO", "Sikeres csatlakozás")
    print("Connected.", flush=True)

    for cmd in show_commands:
        write_log(f"Parancs futtatva: {cmd}")
        db_log(conn, cursor, "COMMAND", f"Parancs futtatva: {cmd}", command=cmd)
        print(f"\n--- {cmd} ---", flush=True)

        output = connection.send_command(cmd)
        write_log(output)
        db_log(conn, cursor, "OUTPUT", output, command=cmd)
        print(output, flush=True)

    connection.disconnect()
    connection = None

    write_log("Kapcsolat bontva")
    db_log(conn, cursor, "INFO", "Kapcsolat bontva")
    print("\nSession closed.", flush=True)

except Exception as e:
    error_msg = f"Hiba történt: {str(e)}"
    write_log(error_msg)
    db_log(conn, cursor, "ERROR", error_msg)
    print(f"[ERROR] {e}", flush=True)
    sys.exit(1)

finally:
    if connection:
        try:
            connection.disconnect()
        except Exception:
            pass
    if cursor:
        cursor.close()
    if conn:
        conn.close()
