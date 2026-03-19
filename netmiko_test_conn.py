"""
netmiko_test_conn.py — Test SSH connectivity to a network device via Netmiko.

Called by netmiko_test.php. All parameters arrive via environment variables.
Prints 'OK' on success, 'ERROR:<message>' on failure.

Environment variables:
  DEVICE_HOST, DEVICE_USER, DEVICE_PASS, DEVICE_SECRET (optional),
  DEVICE_TYPE (optional, default: cisco_ios),
  DEVICE_TIMEOUT (optional, default: 15)
"""
import os
import sys

try:
    from netmiko import ConnectHandler
except ImportError:
    print(
        'ERROR:netmiko not found in ' + sys.executable +
        '. Install it for that Python: pip install netmiko'
    )
    sys.exit(1)

try:
    conn = ConnectHandler(
        device_type=os.environ.get('DEVICE_TYPE', 'cisco_ios'),
        host=os.environ['DEVICE_HOST'],
        username=os.environ['DEVICE_USER'],
        password=os.environ['DEVICE_PASS'],
        secret=os.environ.get('DEVICE_SECRET', ''),
        timeout=int(os.environ.get('DEVICE_TIMEOUT', '15')),
    )
    conn.disconnect()
    print('OK')
except Exception as exc:
    print('ERROR:' + str(exc))
