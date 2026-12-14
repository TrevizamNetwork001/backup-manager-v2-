<?php

namespace App\Services;

use App\Models\Device;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class TelnetCredentialProbe
{
    public function test(Device $device, string $username, string $secret, int $port): array
    {
        $process = new Process(['/opt/engine-venv/bin/python', '/engine/probe_telnet.py']);
        $process->setInput(json_encode([
            'device_id' => $device->id,
            'host' => $device->management_ip,
            'vendor' => $device->vendor,
            'platform' => $device->platform ?? 'network',
            'port' => $port,
            'username' => $username,
            'secret' => $secret,
        ], JSON_THROW_ON_ERROR));
        $process->setTimeout(70);

        try {
            $process->run();
            $result = $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
        } catch (ProcessTimedOutException) {
            $result = ['success' => false, 'code' => 'TELNET_TIMEOUT'];
        } catch (\Throwable) {
            $result = ['success' => false, 'code' => 'ENGINE_FAILED'];
        }

        if (! is_array($result) || ! is_bool($result['success'] ?? null)) {
            $result = ['success' => false, 'code' => 'ENGINE_FAILED'];
        }

        return [
            'success' => $result['success'],
            'code' => $result['success'] ? 'ok' : $result['code'] ?? 'ENGINE_FAILED',
            'latency_ms' => $result['latency_ms'] ?? null,
        ];
    }
}
