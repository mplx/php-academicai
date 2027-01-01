<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Exception;

/**
 * No reply within the client's deadline, or `waitIngest` past its own.
 */
final class TimeoutException extends \RuntimeException implements ExceptionInterface
{
    public function kind(): string
    {
        return 'timeout';
    }
}
