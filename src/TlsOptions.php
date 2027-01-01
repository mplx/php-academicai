<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

/**
 * Certificate checks for an `https` URL.
 */
final readonly class TlsOptions
{
    /**
     * @param string $caCert the certificates to trust instead of the system's, as PEM text, for a
     *   service with a certificate from a private CA; '' for the system's
     * @param bool $skipVerify accept any certificate; the connection can then be intercepted, so
     *   for tests only
     */
    public function __construct(
        public string $caCert = '',
        public bool $skipVerify = false,
    ) {
    }
}
