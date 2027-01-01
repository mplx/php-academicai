#!/usr/bin/env php
<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// Ask a model a question and a follow-up:
//
//   php examples/chat.php "What is retrieval-augmented generation?"
//
// ACADEMICAI_URL is the service's root URL, ACADEMICAI_CLIENT_ID and
// ACADEMICAI_CLIENT_SECRET the API client's credentials, ACADEMICAI_MODEL
// the model (gpt-4o by default). Prints both answers and the tokens used.

use Mplx\Academicai\ChatRequest;
use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\ExceptionInterface;

require __DIR__ . '/../vendor/autoload.php';

/** @var list<string> $argv */
$argv = $_SERVER['argv'];
$question = $argv[1] ?? null;
if ($question === null) {
    fwrite(\STDERR, "usage: chat.php QUESTION\n");
    exit(1);
}
try {
    $client = new Client(
        (string) getenv('ACADEMICAI_URL'),
        (string) getenv('ACADEMICAI_CLIENT_ID'),
        (string) getenv('ACADEMICAI_CLIENT_SECRET'),
    );
    $request = new ChatRequest(getenv('ACADEMICAI_MODEL') ?: 'gpt-4o')
        ->withSystem('Answer in at most three sentences.')
        ->addUserText($question);
    $reply = $client->chat($request);
    echo $reply->text(), "\n\n";
    // the service keeps no history: the next request carries the whole conversation
    $again = $client->chat($request->addReply($reply)->addUserText('Now the same in German.'));
    echo $again->text(), "\n\n";
    echo "tokens: {$reply->usage()->totalTokens}, then {$again->usage()->totalTokens}\n";
} catch (ExceptionInterface $e) {
    fwrite(\STDERR, $e->getMessage() . "\n");
    exit(1);
}
