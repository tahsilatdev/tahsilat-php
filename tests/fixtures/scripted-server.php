<?php

/**
 * Raw TCP server: the request path decides how the connection is (mis)handled.
 * Usage: php scripted-server.php <address> <log file>
 */

[, $address, $logFile] = $argv;

$respond = static function (int $status, string $body, array $headers = []): string {
    $lines = array_merge(
        ["HTTP/1.1 {$status} Test", 'Content-Type: application/json', 'Content-Length: ' . strlen($body)],
        $headers
    );

    return implode("\r\n", $lines) . "\r\n\r\n" . $body;
};

$server = stream_socket_server('tcp://' . $address);
$connections = [];
$buffers = [];

while (true) {
    $readable = array_merge([$server], $connections);
    $write = $except = null;

    if (!stream_select($readable, $write, $except, null)) {
        continue;
    }

    foreach ($readable as $stream) {
        if ($stream === $server) {
            $connection = stream_socket_accept($server);
            $connections[(int) $connection] = $connection;
            $buffers[(int) $connection] = '';
            continue;
        }

        $id = (int) $stream;
        $chunk = fread($stream, 65536);

        if ($chunk === '' || $chunk === false) {
            fclose($stream);
            unset($connections[$id], $buffers[$id]);
            continue;
        }

        $buffers[$id] .= $chunk;
        $parts = explode("\r\n\r\n", $buffers[$id], 2);

        if (count($parts) < 2) {
            continue;
        }

        $length = preg_match('/^Content-Length: (\d+)/mi', $parts[0], $match) ? (int) $match[1] : 0;

        if (strlen($parts[1]) < $length) {
            continue;
        }

        [$method, $uri] = explode(' ', $parts[0]);
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $headers = [];

        foreach (array_slice(explode("\r\n", $parts[0]), 1) as $line) {
            [$name, $value] = explode(': ', $line, 2) + [1 => ''];
            $headers[strtolower($name)] = $value;
        }

        file_put_contents(
            $logFile,
            json_encode(['method' => $method, 'uri' => $uri, 'headers' => $headers, 'body' => $parts[1]]) . "\n",
            FILE_APPEND
        );
        $buffers[$id] = '';

        if (strpos($path, '/hang') !== false) {
            continue;
        }

        if (strpos($path, '/drop') !== false) {
            fclose($stream);
            unset($connections[$id], $buffers[$id]);
        } elseif (strpos($path, '/truncated') !== false) {
            fwrite($stream, "HTTP/1.1 200 OK\r\nContent-Length: 1000\r\n\r\n{\"status\":true");
            fclose($stream);
            unset($connections[$id], $buffers[$id]);
        } elseif (strpos($path, '/too-large') !== false) {
            @fwrite($stream, $respond(200, '"' . str_repeat('a', 11 * 1024 * 1024) . '"'));
        } elseif (strpos($path, '/token/get-token') !== false) {
            fwrite($stream, $respond(200, json_encode(['status' => true, 'data' => ['access_token' => 'tok_' . substr($headers['authorization'], -4)]])));
        } elseif (preg_match('~/status/(\d+)~', $path, $match)) {
            fwrite($stream, $respond((int) $match[1], '{"status":false,"message":"rejected","error_code":7}', ['Retry-After: 12']));
        } else {
            fwrite($stream, $respond(200, '{"status":true,"message":"ok","data":{"id":1}}'));
        }
    }
}
