<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

/**
 * A request the fake service recorded.
 */
final readonly class Seen
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $method,
        public string $target,
        public array $headers,
        public string $body,
    ) {
    }

    public function json(): mixed
    {
        return json_decode($this->body, true, flags: \JSON_THROW_ON_ERROR);
    }
}
