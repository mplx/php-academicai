<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * A model the service offers. Prices are as the service reports them: the API reference says
 * US dollars per token, the service sends them per 1,000 tokens.
 */
final readonly class Model
{
    /**
     * @param string $id the name a request's `model` takes (the API's `modelName`)
     * @param int $contextWindow the most tokens one request may hold; 0 when not given
     * @param int $outputTokenLimit the most tokens one answer may have; 0 when not given
     * @param float $inputCost the lowest `input_tokens` price; 0.0 when there is none
     * @param float $outputCost the lowest `output_tokens` price; 0.0 when there is none
     * @param list<ModelCost> $costs every price entry, in the service's order
     */
    public function __construct(
        public string $id,
        public int $contextWindow,
        public int $outputTokenLimit,
        public float $inputCost,
        public float $outputCost,
        public array $costs,
    ) {
    }
}
