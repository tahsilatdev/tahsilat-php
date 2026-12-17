<?php

declare(strict_types=1);

namespace Tahsilat\Exception;

/**
 * HTTP 400 / 422, or any answer that carries field errors
 *
 * @package Tahsilat\Exception
 */
class ValidationException extends ApiErrorException
{
}
