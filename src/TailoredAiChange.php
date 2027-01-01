<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A change to a Tailored AI: a field left '' stays as it is.
 */
final readonly class TailoredAiChange
{
    /**
     * @param string $name the new name, at most `Client::MAX_NAME_CHARS` characters
     * @param string $summary the new summary, at most `Client::MAX_SUMMARY_CHARS` characters
     * @param string $systemPrompt the new instructions, at most `Client::MAX_PROMPT_CHARS`
     *   characters
     */
    public function __construct(
        public string $name = '',
        public string $summary = '',
        public string $systemPrompt = '',
    ) {
    }
}
