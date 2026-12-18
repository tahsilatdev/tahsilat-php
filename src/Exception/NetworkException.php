<?php

declare(strict_types=1);

namespace Tahsilat\Exception;

use Throwable;

/**
 * The API could not be reached, or the connection broke before a full answer arrived
 *
 * @package Tahsilat\Exception
 */
class NetworkException extends TahsilatException
{
    private bool $requestSent = true;

    private bool $timeout = false;

    /**
     * Create an exception that carries the state of the failed request
     *
     * @param string $message Error message
     * @param bool $requestSent Whether the request may have reached the API
     * @param bool $timeout Whether the request timed out
     * @param Throwable|null $previous Previous exception
     * @return self
     */
    public static function forRequest(
        string $message,
        bool $requestSent,
        bool $timeout = false,
        ?Throwable $previous = null
    ): self {
        $exception = new self($message, 0, null, null, $previous);
        $exception->requestSent = $requestSent;
        $exception->timeout = $timeout;

        return $exception;
    }

    /**
     * Whether the request may have reached the API
     *
     * When true, a payment or refund may have been processed although no answer arrived:
     * check the transaction before sending the request again.
     *
     * @return bool
     */
    public function isRequestSent(): bool
    {
        return $this->requestSent;
    }

    /**
     * Whether the request timed out
     *
     * @return bool
     */
    public function isTimeout(): bool
    {
        return $this->timeout;
    }
}
