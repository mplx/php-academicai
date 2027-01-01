<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A file an ingestion could not index.
 */
final readonly class IngestError
{
    /**
     * @param string $documentId the file's id
     * @param string $knowledgeBaseId its knowledge base
     * @param string $errorMessage what went wrong
     */
    public function __construct(
        public string $documentId,
        public string $knowledgeBaseId,
        public string $errorMessage,
    ) {
    }
}
