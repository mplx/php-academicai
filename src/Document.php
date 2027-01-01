<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A file in a knowledge base.
 */
final readonly class Document
{
    /**
     * @param string $id the document's id
     * @param string $name its file name
     * @param int $sizeBytes its size; 0 when not given
     * @param int $pageCount its pages; 0 when not given
     * @param float $lastUpdated when it last changed, Unix seconds; 0.0 when not given
     * @param bool $indexed whether an ingestion has indexed it, so chats can find it
     */
    public function __construct(
        public string $id,
        public string $name,
        public int $sizeBytes,
        public int $pageCount,
        public float $lastUpdated,
        public bool $indexed,
    ) {
    }
}
