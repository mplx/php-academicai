<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Exception;

/**
 * The service closed the connection before the reply was complete.
 */
final class ClosedException extends \RuntimeException implements ExceptionInterface
{
    public function kind(): string
    {
        return 'closed';
    }
}
