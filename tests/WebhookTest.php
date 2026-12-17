<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\SignatureVerificationException;
use Tahsilat\Util\Webhook;

class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test';

    private const PAYLOAD = '{"transaction_id":78810412652494}';

    private function header(string $payload, int $timestamp, string $secret = self::SECRET): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    public function testValidSignatureReturnsTheEvent(): void
    {
        $event = Webhook::constructEvent(self::PAYLOAD, $this->header(self::PAYLOAD, time()), self::SECRET);

        $this->assertSame(78810412652494, $event->get('transaction_id'));
    }

    public function testForgedOrStaleEventsAreRejected(): void
    {
        $now = time();
        $cases = [
            'wrong secret' => [self::PAYLOAD, $this->header(self::PAYLOAD, $now, 'other')],
            'changed payload' => ['{"transaction_id":1}', $this->header(self::PAYLOAD, $now)],
            'too old' => [self::PAYLOAD, $this->header(self::PAYLOAD, $now - 301)],
            'missing header' => [self::PAYLOAD, ''],
            'malformed header' => [self::PAYLOAD, 'abc'],
            'empty payload' => ['', $this->header('', $now)],
            'not an object' => ['"text"', $this->header('"text"', $now)],
        ];

        foreach ($cases as $name => [$payload, $header]) {
            try {
                Webhook::constructEvent($payload, $header, self::SECRET);
                $this->fail("Accepted: {$name}");
            } catch (SignatureVerificationException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }
}
