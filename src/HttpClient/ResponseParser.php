<?php

declare(strict_types=1);

namespace Tahsilat\HttpClient;

use Tahsilat\Exception\ApiAuthenticationException;
use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\ConflictException;
use Tahsilat\Exception\NotFoundException;
use Tahsilat\Exception\PaymentException;
use Tahsilat\Exception\RateLimitException;
use Tahsilat\Exception\ValidationException;
use Tahsilat\Util\ErrorCode;

/**
 * Turns a raw HTTP response into response data or a typed exception
 *
 * @package Tahsilat\HttpClient
 */
final class ResponseParser
{
    /**
     * @var array<int, class-string<ApiErrorException>>
     */
    private const EXCEPTIONS = [
        400 => ValidationException::class,
        401 => ApiAuthenticationException::class,
        402 => PaymentException::class,
        403 => ApiAuthenticationException::class,
        404 => NotFoundException::class,
        409 => ConflictException::class,
        422 => ValidationException::class,
        429 => RateLimitException::class,
    ];

    /**
     * Parse a response
     *
     * @param int $httpStatus HTTP status code
     * @param string $body Response body
     * @param string|null $retryAfter Retry-After header value
     * @return array<string, mixed> Response data
     * @throws ApiErrorException When the API returned an error
     */
    public static function parse(int $httpStatus, string $body, ?string $retryAfter = null): array
    {
        if (trim($body) === '') {
            throw self::createException('Empty response from API', $httpStatus, null, null, $retryAfter);
        }

        $data = json_decode($body, true);

        if (!is_array($data)) {
            throw self::createException(
                sprintf('The Tahsilat API returned a response that is not valid JSON (HTTP %d)', $httpStatus),
                $httpStatus,
                null,
                null,
                $retryAfter
            );
        }

        if ($httpStatus >= 400 || (isset($data['status']) && $data['status'] === false)) {
            throw self::createException(
                self::formatMessage($data),
                $httpStatus,
                $data['error_code'] ?? null,
                $data,
                $retryAfter
            );
        }

        return $data;
    }

    /**
     * Create the exception that matches the HTTP status
     *
     * @param string $message Error message
     * @param int $httpStatus HTTP status code
     * @param int|string|null $errorCode API error code
     * @param array<string, mixed>|null $data Response data
     * @param string|null $retryAfter Retry-After header value
     * @return ApiErrorException
     */
    private static function createException(
        string $message,
        int $httpStatus,
        $errorCode,
        ?array $data,
        ?string $retryAfter
    ): ApiErrorException {
        $hasFieldErrors = !empty($data['errors']) || (int) $errorCode === ErrorCode::VALIDATION;
        $class = self::EXCEPTIONS[$httpStatus]
            ?? ($hasFieldErrors ? ValidationException::class : ApiErrorException::class);

        $exception = new $class($message, $errorCode !== null ? (int) $errorCode : $httpStatus, $errorCode, $data);
        $exception->setHttpStatus($httpStatus);

        if ($exception instanceof RateLimitException) {
            $exception->setRetryAfter(self::parseRetryAfter($retryAfter));
        }

        return $exception;
    }

    /**
     * Build the error message, field errors included
     *
     * @param array<string, mixed> $data Response data
     * @return string
     */
    private static function formatMessage(array $data): string
    {
        $message = isset($data['message']) && is_string($data['message'])
            ? $data['message']
            : 'Unknown error occurred';

        if (empty($data['errors']) || !is_array($data['errors'])) {
            return $message;
        }

        foreach ($data['errors'] as $field => $fieldMessages) {
            foreach ((array) $fieldMessages as $fieldMessage) {
                if (is_scalar($fieldMessage)) {
                    $message .= ' ' . $field . ': ' . $fieldMessage;
                }
            }
        }

        return $message;
    }

    /**
     * Read the Retry-After header, sent either as seconds or as an HTTP date
     *
     * @param string|null $value Header value
     * @return int|null Seconds to wait
     */
    private static function parseRetryAfter(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : max(0, $timestamp - time());
    }

    /**
     * Prevent instantiation
     */
    private function __construct()
    {
    }
}
