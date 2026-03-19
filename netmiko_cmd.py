"""
netmiko_cmd.py — Run a single command on a network device via Netmiko.

Called by netmiko_cmd.php. All parameters arrive via environment variables
so there is no shell-injection risk from the command string or credentials.

Environment variables (all required unless marked optional):
  DEVICE_HOST     — device IP / hostname
  DEVICE_USER     — SSH username
  DEVICE_PASS     — SSH password
  DEVICE_SECRET   — enable secret (optional, default: '')
  DEVICE_TYPE     — Netmiko device_type (optional, default: cisco_ios)
  DEVICE_TIMEOUT  — SSH timeout in seconds (optional, default: 15)
  DEVICE_CMD      — the command to run
  DEVICE_MODE     — 'exec' or 'config' (optional, default: exec)
"""
import os
import sys

try:
    from netmiko import ConnectHandler
except ImportError:
    print(
        'ERROR:netmiko is not installed for ' + sys.executable +
        '. Run: pip install netmiko',
        file=sys.stderr,
    )
    sys.exit(1)

device = {
    'device_type': os.environ.get('DEVICE_TYPE', 'cisco_ios'),
    'host':        os.environ['DEVICE_HOST'],
    'username':    os.environ['DEVICE_USER'],
    'password':    os.environ['DEVICE_PASS'],
    'secret':      os.environ.get('DEVICE_SECRET', ''),
    'timeout':     int(os.environ.get('DEVICE_TIMEOUT', '15')),
}

try:
    conn = ConnectHandler(**device)
    conn.enable()

    cmd  = os.environ['DEVICE_CMD']
    mode = os.environ.get('DEVICE_MODE', 'exec')

    if mode == 'config':
        # send_config_set enters conf t, sends the line, then exits
        output = conn.send_config_set([cmd])
    else:
        output = conn.send_command(cmd, read_timeout=30)

    conn.disconnect()
    print(output)

except Exception as exc:
    print('ERROR:' + str(exc), file=sys.stderr)
    sys.exit(1)
