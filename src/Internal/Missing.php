<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Internal;

/**
 * What a JSON pointer that names nothing gives.
 *
 * @internal
 */
enum Missing
{
    case Value;
}
