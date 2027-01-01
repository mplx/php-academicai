<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * Files a Tailored AI answers from.
 */
final readonly class KnowledgeBase
{
    /**
     * @param string $id its id
     * @param string $name its name
     * @param string $state where its ingestion stands, one of `Client::KNOWLEDGE_BASE_STATES`
     * @param list<Document> $documents its files; empty when the reply lists none
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $state,
        public array $documents,
    ) {
    }
}
