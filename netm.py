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

# Script-relative log file path
SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
log_file = os.path.join(SCRIPT_DIR, "ios_readonly.log")

# Device credentials via env vars (injected by netmiko_stream.php)
device = {
    "device_type": os.environ.get("DEVICE_TYPE",    "cisco_ios"),
    "host":        os.environ.get("DEVICE_HOST",    "192.168.1.1"),
    "username":    os.environ.get("DEVICE_USER",    "admin"),
    "password":    os.environ.get("DEVICE_PASS",    "password"),
    "secret":      os.environ.get("DEVICE_SECRET",  ""),
    "timeout":     int(os.environ.get("DEVICE_TIMEOUT", "15")),
}

# DB credentials via env vars (injected by netmiko_stream.php from the web session)
DB_CONFIG = {
    "host":     os.environ.get("DB_HOST", "localhost"),
    "user":     os.environ.get("DB_USER", "root"),
    "password": os.environ.get("DB_PASS", ""),
    "database": os.environ.get("DB_NAME", "netm_logs_db"),
}


def write_log(message):
    """Write a timestamped line to the local flat log (fallback)."""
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


# Commands to run per device type
SHOW_COMMANDS = {
    'cisco_ios':     ['show ip interface brief', 'show version', 'show running-config', 'show logging'],
    'cisco_xr':      ['show interfaces brief',   'show version', 'show running-config', 'show logging'],
    'cisco_nxos':    ['show interface brief',     'show version', 'show running-config', 'show logging'],
    'cisco_asa':     ['show interface',           'show version', 'show running-config', 'show logging'],
    'juniper_junos': ['show interfaces terse',    'show version', 'show configuration',  'show log messages'],
    'arista_eos':    ['show ip interface brief',  'show version', 'show running-config', 'show logging'],
    'hp_procurve':   ['show interfaces brief',    'show version', 'show running-config'],
    'linux':         ['ip addr show', 'uname -a', 'uptime', 'df -h'],
}

# Devices that do not use an enable/privilege-exec mode
NO_ENABLE = {'linux', 'juniper_junos'}

conn   = db_connect()
cursor = conn.cursor() if conn else None

# Initialise to None so the finally block can safely check whether a
# connection was ever established before trying to close it.
connection = None

try:
    print(f"Connecting to {device['host']} ({device['device_type']})...", flush=True)
    connection = ConnectHandler(**device)

    if device['device_type'] not in NO_ENABLE:
        try:
            connection.enable()
        except Exception:
            pass  # Device may not require enable mode

    db_log(conn, cursor, "INFO", "Connected successfully")
    print("Connected.", flush=True)

    show_commands = SHOW_COMMANDS.get(
        device['device_type'],
        ['show version', 'show interfaces']   # fallback for unknown types
    )

    for cmd in show_commands:
        db_log(conn, cursor, "COMMAND", f"Running: {cmd}", command=cmd)
        print(f"\n--- {cmd} ---", flush=True)

        output = connection.send_command(cmd)
        write_log(output)
        db_log(conn, cursor, "OUTPUT", output, command=cmd)
        print(output, flush=True)

    # Clean disconnect — set to None so the finally block skips it
    connection.disconnect()
    connection = None

    db_log(conn, cursor, "INFO", "Session closed")
    print("\nSession closed.", flush=True)

except Exception as e:
    error_msg = f"Error: {str(e)}"
    write_log(error_msg)
    db_log(conn, cursor, "ERROR", error_msg)
    print(f"[ERROR] {e}", flush=True)
    sys.exit(1)

finally:
    # If an exception occurred after the SSH connection was established,
    # connection is still set — close it to avoid leaving the session open.
    if connection:
        try:
            connection.disconnect()
        except Exception:
            pass
    if cursor:
        cursor.close()
    if conn:
        conn.close()
