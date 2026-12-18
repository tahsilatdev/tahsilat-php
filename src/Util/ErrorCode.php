<?php

declare(strict_types=1);

namespace Tahsilat\Util;

/**
 * Error codes returned by the API
 *
 * @package Tahsilat\Util
 */
final class ErrorCode
{
    public const RATE_LIMITED = 100;
    public const VALIDATION = 901;
    public const INVALID_TOKEN = 1002;
    public const TRANSACTION_NOT_FOUND = 2004;

    /**
     * Prevent instantiation
     */
    private function __construct()
    {
    }
}
