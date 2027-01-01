<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Exception;

/**
 * What every exception of this package implements, so one `catch` takes them all.
 */
interface ExceptionInterface extends \Throwable
{
    /**
     * @return string `academicai`, `timeout`, `limit`, `closed` or `net`
     */
    public function kind(): string;
}
