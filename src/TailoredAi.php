<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A system prompt the service applies to every chat that names it, and at most one knowledge
 * base it answers from.
 */
final readonly class TailoredAi
{
    /**
     * @param string $id its id
     * @param string $name its name
     * @param string $summary what it is for
     * @param string $systemPrompt its instructions; '' when a list reply leaves them out
     * @param list<string> $knowledgeBaseIds the knowledge base it uses, empty for none
     * @param float $createdAt when it was made, Unix seconds; 0.0 when not given
     * @param float $updatedAt when it last changed, Unix seconds; 0.0 when not given
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $summary,
        public string $systemPrompt,
        public array $knowledgeBaseIds,
        public float $createdAt,
        public float $updatedAt,
    ) {
    }
}
