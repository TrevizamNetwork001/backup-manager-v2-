"""One-shot FiberHome Telnet credential probe called by the web app."""

import json
import sys

from contexts import ProbeContext
from drivers.fiberhome_telnet import FiberHomeTelnetDriver
from errors import BackupError


def main():
    try:
        data = json.load(sys.stdin)
        if data['vendor'].strip().casefold() != 'fiberhome' or data['platform'] != 'olt':
            raise BackupError('UNSUPPORTED_POLICY')
        context = ProbeContext(
            device_id=int(data['device_id']), host=data['host'], port=int(data['port']),
            username=data['username'], vendor=data['vendor'], platform=data['platform'],
            metadata={'__secret': data['secret']},
        )
        result = FiberHomeTelnetDriver().probe(context)
        output = {'success': result.success, 'code': result.code, 'latency_ms': result.latency_ms}
    except BackupError as error:
        output = {'success': False, 'code': error.code}
    except Exception:
        output = {'success': False, 'code': 'ENGINE_FAILED'}
    sys.stdout.write(json.dumps(output))


if __name__ == '__main__':
    main()
