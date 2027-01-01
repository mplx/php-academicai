#!/usr/bin/env php
<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// Print the cost report for a range of days:
//
//   php examples/costs.php 2026-12-01 2026-12-31
//
// Needs the ACCESS_API_MONITOR_CREDIT permission (administrators' API clients).
// ACADEMICAI_URL is the service's root URL, ACADEMICAI_CLIENT_ID and
// ACADEMICAI_CLIENT_SECRET the API client's credentials.
// Without dates, the whole history up to today.

use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\ExceptionInterface;

require __DIR__ . '/../vendor/autoload.php';

/** @var list<string> $argv */
$argv = $_SERVER['argv'];
if (count($argv) > 3) {
    fwrite(\STDERR, "usage: costs.php [FROM [TO]]\n");
    exit(1);
}
try {
    $client = new Client(
        (string) getenv('ACADEMICAI_URL'),
        (string) getenv('ACADEMICAI_CLIENT_ID'),
        (string) getenv('ACADEMICAI_CLIENT_SECRET'),
    );
    $report = $client->costs($argv[1] ?? '', $argv[2] ?? '');
    foreach ($report->entries as $e) {
        echo "{$e->name} ({$e->clientType}): {$e->totalCost} of {$e->freeCredit}\n";
    }
    echo "{$report->totalClients} in all, {$report->totalCost} together\n";
} catch (ExceptionInterface $e) {
    fwrite(\STDERR, $e->getMessage() . "\n");
    exit(1);
}
