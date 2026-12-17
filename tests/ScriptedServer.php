<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use RuntimeException;

/**
 * Starts the raw TCP fixture server and reads back the requests it received.
 */
class ScriptedServer
{
    private const START_ATTEMPTS = 50;

    /** @var resource */
    private $process;

    private string $address;

    private string $logFile;

    public function __construct()
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'tahsilat');
        $this->process = proc_open(
            [PHP_BINARY, __DIR__ . '/fixtures/scripted-server.php', $this->address, $this->logFile],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );

        for ($attempt = 0; $attempt < self::START_ATTEMPTS; $attempt++) {
            $connection = @stream_socket_client('tcp://' . $this->address);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100000);
        }

        throw new RuntimeException('The scripted server did not start.');
    }

    /**
     * @param string $path
     * @param string $scheme
     * @return string
     */
    public function url(string $path = '', string $scheme = 'http'): string
    {
        return $scheme . '://' . $this->address . $path;
    }

    /**
     * @return array<int, array{method: string, uri: string, headers: array<string, string>, body: string}>
     */
    public function requests(): array
    {
        $lines = file($this->logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_map(static fn (string $line): array => json_decode($line, true), $lines);
    }

    /**
     * @return void
     */
    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        @unlink($this->logFile);
    }
}
