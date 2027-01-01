<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * The cost report.
 */
final readonly class CostReport
{
    /**
     * @param list<CostEntry> $entries the users and API clients
     * @param int $totalClients how many there are
     * @param float $totalCost what they used together, as far as visible
     */
    public function __construct(
        public array $entries,
        public int $totalClients,
        public float $totalCost,
    ) {
    }
}
