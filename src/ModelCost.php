<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * One price entry of a model, as the service lists it.
 */
final readonly class ModelCost
{
    /**
     * @param string $costType what is priced: `input_tokens`, `output_tokens`, `per_tool_call`,
     *   ...
     * @param float $cost the price, in the unit the service uses
     */
    public function __construct(
        public string $costType,
        public float $cost,
    ) {
    }
}
