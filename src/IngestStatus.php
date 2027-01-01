<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * Where a knowledge base's ingestion stands.
 */
final readonly class IngestStatus
{
    /**
     * @param string $id the knowledge base's id
     * @param string $name its name
     * @param string $state one of `Client::KNOWLEDGE_BASE_STATES`
     * @param float $progress 0.0 to 1.0; -1.0 when the service reports none
     * @param list<IngestError> $errors the files that failed
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $state,
        public float $progress,
        public array $errors,
    ) {
    }
}
