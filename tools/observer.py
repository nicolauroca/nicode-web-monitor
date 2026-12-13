"""Run on ANOTHER host. Exit 0 means Central and its scheduler responded recently.

Credential: environment NWM_OBSERVER_TOKEN; never a command-line argument.
Schedule externally; the host's monitoring system must deliver failed-exit alerts.
"""
import argparse
import http.client
import ipaddress
import json
import os
import re
import socket
import ssl
import time
from urllib.parse import urlsplit


def observe(url, token):
    parsed = urlsplit(url)
    if (parsed.scheme != 'https' or not parsed.hostname or parsed.username or parsed.password
            or parsed.query or parsed.fragment or '\\' in url or re.search(r'[\x00-\x20\x7f]', url)
            or not re.fullmatch(r'[a-f0-9]{64}', token)):
        raise ValueError('Invalid observer configuration')
    # Validate every answer before selecting and pinning one. HTTPS verifies the hostname.
    answers = socket.getaddrinfo(parsed.hostname, parsed.port or 443, type=socket.SOCK_STREAM)
    addresses = sorted({entry[4][0] for entry in answers})
    if not addresses or any(not ipaddress.ip_address(a).is_global for a in addresses):
        raise ValueError('Public destination required')

    class PinnedTLS(http.client.HTTPSConnection):
        def connect(self):
            self.sock = socket.create_connection((addresses[0], self.port), timeout=5)
            self.sock = self._context.wrap_socket(self.sock, server_hostname=self.host)

    connection = PinnedTLS(parsed.hostname, parsed.port or 443, timeout=5, context=ssl.create_default_context())
    try:
        connection.request('GET', parsed.path.rstrip('/') + '/index.php?option=com_nicodewebmonitor&task=health',
                           headers={'Authorization': 'Bearer ' + token, 'Accept': 'application/json'})
        response = connection.getresponse()
        body = response.read(4097)
        if response.status != 200 or len(body) > 4096:
            return False
        data = json.loads(body)
        return (data.get('ok') is True and data.get('schema') == 1 and data.get('scheduler') == 'running'
                and isinstance(data.get('observed_at'), int) and abs(time.time() - data['observed_at']) < 120)
    finally:
        connection.close()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--url', required=True)
    args = parser.parse_args()
    try:
        healthy = observe(args.url, os.environ.get('NWM_OBSERVER_TOKEN', ''))
    except Exception:
        healthy = False
    print(json.dumps({'central_observer': 'healthy' if healthy else 'attention_required'}))
    raise SystemExit(0 if healthy else 1)
