<?php

namespace App\Services;

use RuntimeException;

class MegaBridgeClient
{
    /** @return array<string, mixed> */
    public function call(array $payload, int $timeout = 30): array
    {
        $socketPath = (string) config('backup.mega_socket');
        if ($socketPath === '' || ! is_file($socketPath) && ! file_exists($socketPath)) {
            throw new RuntimeException('mega_unavailable');
        }
        $socket = @stream_socket_client('unix://'.$socketPath, $errno, $error, 5);
        if ($socket === false) {
            throw new RuntimeException('mega_unavailable');
        }
        stream_set_timeout($socket, $timeout);
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            if (strlen($body) > 4096) {
                throw new RuntimeException('mega_request_too_large');
            }
            $request = "POST / HTTP/1.0\r\nHost: localhost\r\nContent-Type: application/json\r\nContent-Length: ".strlen($body)."\r\n\r\n".$body;
            while ($request !== '') {
                $written = fwrite($socket, $request);
                if ($written === false || $written === 0) {
                    throw new RuntimeException('mega_unavailable');
                }
                $request = substr($request, $written);
            }
            $response = stream_get_contents($socket, 8192);
            if ($response === false || stream_get_meta_data($socket)['timed_out']) {
                throw new RuntimeException('mega_timeout');
            }
        } finally {
            fclose($socket);
        }
        $separator = strpos($response, "\r\n\r\n");
        if ($separator === false) {
            throw new RuntimeException('mega_invalid_response');
        }
        $result = json_decode(substr($response, $separator + 4), true);
        if (! is_array($result)) {
            throw new RuntimeException('mega_invalid_response');
        }
        if (($result['ok'] ?? false) !== true) {
            $code = $result['error'] ?? 'mega_command_failed';
            throw new RuntimeException(is_string($code) && preg_match('/\A[a-z_]{3,80}\z/D', $code) ? $code : 'mega_command_failed');
        }

        return is_array($result['data'] ?? null) ? $result['data'] : [];
    }
}
