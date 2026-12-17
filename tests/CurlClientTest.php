<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\HttpClient\CurlClient;

class CurlClientTest extends TestCase
{
    private const START_ATTEMPTS = 50;

    /** @var resource */
    private $server;

    private string $address;

    protected function setUp(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $this->server = proc_open(
            [PHP_BINARY, '-S', $this->address, __DIR__ . '/fixtures/echo-server.php'],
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

        $this->fail('The echo server did not start.');
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server);
        proc_close($this->server);
    }

    public function testRequestDoesNotCarryThePreviousBody(): void
    {
        $client = new CurlClient();
        $url = 'http://' . $this->address . '/v1/products';

        $created = $client->request('post', $url, [], ['price' => 100])['data'];
        $retrieved = $client->request('get', $url, [], ['page' => 1])['data'];
        $deleted = $client->request('delete', $url)['data'];

        $this->assertSame('price=100', $created['body']);
        $this->assertSame(['method' => 'GET', 'uri' => '/v1/products?page=1', 'body' => ''], $retrieved);
        $this->assertSame(['method' => 'DELETE', 'uri' => '/v1/products', 'body' => ''], $deleted);
    }
}
