<?php

declare(strict_types=1);

namespace Tahsilat\Exception;

/**
 * HTTP 429: too many requests
 *
 * @package Tahsilat\Exception
 */
class RateLimitException extends ApiErrorException
{
    private ?int $retryAfter = null;

    /**
     * Set the number of seconds the API asked to wait
     *
     * @param int|null $retryAfter
     * @return void
     */
    public function setRetryAfter(?int $retryAfter): void
    {
        $this->retryAfter = $retryAfter;
    }

    /**
     * Get the number of seconds to wait before the next request
     *
     * @return int|null Null when the API did not send a Retry-After header
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
