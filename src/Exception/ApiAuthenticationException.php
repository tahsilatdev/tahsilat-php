<?php

declare(strict_types=1);

namespace Tahsilat\Exception;

/**
 * HTTP 401 / 403: the API rejected the credentials or the permission
 *
 * @package Tahsilat\Exception
 */
class ApiAuthenticationException extends ApiErrorException
{
}
