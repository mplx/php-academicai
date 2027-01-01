#!/usr/bin/env php
<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// List the models the service offers, with their prices:
//
//   php examples/models.php
//
// ACADEMICAI_URL is the service's root URL, ACADEMICAI_CLIENT_ID and
// ACADEMICAI_CLIENT_SECRET the API client's credentials.

use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\ExceptionInterface;

require __DIR__ . '/../vendor/autoload.php';

try {
    $client = new Client(
        (string) getenv('ACADEMICAI_URL'),
        (string) getenv('ACADEMICAI_CLIENT_ID'),
        (string) getenv('ACADEMICAI_CLIENT_SECRET'),
    );
    foreach ($client->models() as $m) {
        echo "{$m->id}: {$m->contextWindow} tokens in, {$m->outputTokenLimit} out, ",
        "prices {$m->inputCost} in, {$m->outputCost} out\n";
    }
} catch (ExceptionInterface $e) {
    fwrite(\STDERR, $e->getMessage() . "\n");
    exit(1);
}
