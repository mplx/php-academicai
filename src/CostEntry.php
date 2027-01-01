<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * One user's or API client's costs.
 */
final readonly class CostEntry
{
    /**
     * @param string $id its id
     * @param string $name its name
     * @param string $email its email; '' for an API client
     * @param float $freeCredit the credit it was given
     * @param float $totalCost what it used in the range; 0.0 also when the service hides users'
     *   costs
     * @param string $clientType `USER` or `API_CLIENT`
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public float $freeCredit,
        public float $totalCost,
        public string $clientType,
    ) {
    }
}
