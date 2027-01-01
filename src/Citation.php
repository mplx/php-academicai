<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A passage of a knowledge base the answer drew on.
 */
final readonly class Citation
{
    /**
     * @param int $index the number the answer refers to it by
     * @param string $sourceType what the source is, such as `document`
     * @param string $documentId the document's id
     * @param string $documentName the document's file name
     * @param string $knowledgeBaseId the knowledge base it belongs to
     * @param string $pageContent the passage's text
     * @param int $pageNumber the page it is on; 0 when not given
     */
    public function __construct(
        public int $index,
        public string $sourceType,
        public string $documentId,
        public string $documentName,
        public string $knowledgeBaseId,
        public string $pageContent,
        public int $pageNumber,
    ) {
    }
}
