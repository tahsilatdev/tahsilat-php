<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use Tahsilat\Exception\ApiAuthenticationException;
use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\ConflictException;
use Tahsilat\Exception\NotFoundException;
use Tahsilat\Exception\PaymentException;
use Tahsilat\Exception\RateLimitException;
use Tahsilat\Exception\ValidationException;
use Tahsilat\HttpClient\ResponseParser;

class ResponseParserTest extends TestCase
{
    private function parseError(int $status, string $body, ?string $retryAfter = null): ApiErrorException
    {
        try {
            ResponseParser::parse($status, $body, $retryAfter);
        } catch (ApiErrorException $exception) {
            return $exception;
        }

        $this->fail('An ApiErrorException was expected.');
    }

    public function testEachStatusHasItsOwnExceptionType(): void
    {
        $types = [
            400 => ValidationException::class,
            401 => ApiAuthenticationException::class,
            402 => PaymentException::class,
            403 => ApiAuthenticationException::class,
            404 => NotFoundException::class,
            409 => ConflictException::class,
            422 => ValidationException::class,
            429 => RateLimitException::class,
            500 => ApiErrorException::class,
            503 => ApiErrorException::class,
        ];

        foreach ($types as $status => $type) {
            foreach (['{"status":false,"message":"no"}', '', '<html>error</html>'] as $body) {
                $exception = $this->parseError($status, $body);

                $this->assertSame($type, get_class($exception), "HTTP {$status} with body '{$body}'");
                $this->assertSame($status, $exception->getHttpStatus());
            }
        }
    }

    public function testFieldErrorsAreExposed(): void
    {
        $exception = $this->parseError(
            422,
            '{"status":false,"message":"Invalid","error_code":901,"errors":{"price":["is required"],"name":"is short"}}'
        );

        $this->assertSame('Invalid price: is required name: is short', $exception->getMessage());
        $this->assertSame(['price' => ['is required'], 'name' => 'is short'], $exception->getValidationErrors());
        $this->assertTrue($exception->isValidationError());
        $this->assertSame(901, $exception->getErrorCode());
        $this->assertSame(901, $exception->getCode());
    }

    public function testFailedEnvelopeOnHttp200IsAnError(): void
    {
        $this->assertSame(ApiErrorException::class, get_class($this->parseError(200, '{"status":false,"message":"no"}')));
        $this->assertInstanceOf(ValidationException::class, $this->parseError(200, '{"status":false,"error_code":"901"}'));
    }

    public function testInvalidJsonNeverLeaksTheBody(): void
    {
        foreach (['<html>secret-value</html>', '"secret-value"'] as $body) {
            $exception = $this->parseError(200, $body);

            $this->assertStringNotContainsString('secret-value', $exception->getMessage());
            $this->assertNull($exception->getResponseData());
        }
    }

    public function testRetryAfterFormats(): void
    {
        $body = '{"status":false,"message":"slow down"}';
        $read = function (?string $header) use ($body): ?int {
            $exception = $this->parseError(429, $body, $header);
            $this->assertInstanceOf(RateLimitException::class, $exception);

            return $exception->getRetryAfter();
        };

        $this->assertSame(30, $read('30'));
        $this->assertNull($read(null));
        $this->assertNull($read('soon?'));
        $this->assertSame(0, $read('Wed, 21 Oct 2015 07:28:00 GMT'));
        $this->assertEqualsWithDelta(60, $read(gmdate('D, d M Y H:i:s', time() + 60) . ' GMT'), 2);
    }

    public function testSuccessfulResponseIsReturned(): void
    {
        $this->assertSame(['status' => true, 'data' => null], ResponseParser::parse(200, '{"status":true,"data":null}'));
    }
}
