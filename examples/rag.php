#!/usr/bin/env php
<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// Answer a question from your files:
//
//   php examples/rag.php "What do the notes say about indexing?" notes1.pdf notes2.pdf
//
// Creates a knowledge base from the files, ingests it, creates a Tailored AI over it, asks the
// question and prints the answer with its citations; then deletes both again. Needs the API
// client's Tailored AI permission.
// ACADEMICAI_URL is the service's root URL, ACADEMICAI_CLIENT_ID and
// ACADEMICAI_CLIENT_SECRET the API client's credentials, ACADEMICAI_MODEL
// the model (gpt-4o by default).

use Mplx\Academicai\ChatRequest;
use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\ExceptionInterface;

require __DIR__ . '/../vendor/autoload.php';

/**
 * @param list<string> $files
 */
function ask(Client $client, string $question, array $files): bool
{
    $kb = $client->createKnowledgeBase('rag.php example');
    try {
        foreach ($files as $file) {
            $document = $client->uploadFile($kb->id, basename($file), (string) file_get_contents($file));
            echo "uploaded {$file} as {$document->id}\n";
        }
        $client->ingest($kb->id);
        $status = $client->waitIngest($kb->id, pollMs: 5000, timeoutMs: 900_000);
        if ($status->state === 'failed') {
            foreach ($status->errors as $e) {
                fwrite(\STDERR, "{$e->documentId}: {$e->errorMessage}\n");
            }
            return false;
        }
        $ai = $client->createTailoredAi(
            'rag.php example',
            'Answers from the files given to rag.php.',
            'Answer from the knowledge base only, and say when it does not cover the question.',
        );
        try {
            $client->connectKnowledgeBase($ai->id, $kb->id);
            $request = new ChatRequest(getenv('ACADEMICAI_MODEL') ?: 'gpt-4o')
                ->withTailoredAi($ai->id)
                ->addUserText($question);
            $reply = $client->chat($request);
            echo "\n{$reply->text()}\n\n";
            foreach ($reply->citations() as $c) {
                echo "[{$c->index}] {$c->documentName}, page {$c->pageNumber}\n";
            }
        } finally {
            $client->deleteTailoredAi($ai->id);
        }
    } finally {
        $client->deleteKnowledgeBase($kb->id);
    }
    return true;
}

/** @var list<string> $argv */
$argv = $_SERVER['argv'];
if (count($argv) < 3) {
    fwrite(\STDERR, "usage: rag.php QUESTION FILE...\n");
    exit(1);
}
try {
    $client = new Client(
        (string) getenv('ACADEMICAI_URL'),
        (string) getenv('ACADEMICAI_CLIENT_ID'),
        (string) getenv('ACADEMICAI_CLIENT_SECRET'),
    );
    exit(ask($client, $argv[1], array_slice($argv, 2)) ? 0 : 1);
} catch (ExceptionInterface $e) {
    fwrite(\STDERR, $e->getMessage() . "\n");
    exit(1);
}
