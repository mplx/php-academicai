<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * The tokens a request used.
 */
final readonly class Usage
{
    /**
     * @param int $inputTokens the prompt's tokens
     * @param int $outputTokens the tokens generated
     * @param int $totalTokens the service's total; the sum when it sends none
     * @param int $cachedTokens always 0: the service does not report them
     * @param int $reasoningTokens always 0: the service does not report them
     */
    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
        public int $totalTokens,
        public int $cachedTokens = 0,
        public int $reasoningTokens = 0,
    ) {
    }
}
