<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Exception;

/**
 * The service cannot be reached, or the connection failed.
 */
final class NetException extends \RuntimeException implements ExceptionInterface
{
    /**
     * @param bool $sent whether the whole request had been sent, so the service may have carried
     *   it out
     * @param int $curlError the cURL error number
     */
    public function __construct(
        string $message,
        public readonly bool $sent,
        public readonly int $curlError,
    ) {
        parent::__construct($message);
    }

    public function kind(): string
    {
        return 'net';
    }
}
