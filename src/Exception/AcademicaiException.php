<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Exception;

/**
 * A request the service refused, a reply that is not what the API sends, or an argument
 * refused before sending. The message is `academicai: <request>: <why>`, with `(HTTP nnn)`
 * when the service answered.
 */
final class AcademicaiException extends \RuntimeException implements ExceptionInterface
{
    /**
     * @param int $status the HTTP status, 0 when no service answered or the request was refused
     *   locally
     * @param string $errorCode the error code the service sent, such as `603`; '' for none
     * @param string $path the request's path, such as `/api/v1/llm/chat`; '' when refused locally
     * @param int $retryAfterMs how long the service asked to wait, in milliseconds; 0 when it
     *   named no wait
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = '',
        public readonly string $path = '',
        public readonly int $retryAfterMs = 0,
    ) {
        parent::__construct($message);
    }

    public function kind(): string
    {
        return 'academicai';
    }
}
