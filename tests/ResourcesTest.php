<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\TimeoutException;
use Mplx\Academicai\KnowledgeBase;
use Mplx\Academicai\TailoredAiChange;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Knowledge bases, Tailored AIs and the cost report.
 */
final class ResourcesTest extends TestCase
{
    private const string KB = '/api/v1/knowledge-base/';
    private const string AI = '/api/v1/tailored-ai/';

    private static function statusReply(string $state, string $progress = 'null', string $errors = '[]'): string
    {
        return "{\"data\": {\"errors\": {$errors}, \"id\": \"kb-1\", \"name\": \"Docs\", "
            . "\"progress\": {$progress}, \"state\": \"{$state}\"}, \"success\": true}";
    }

    public function testKnowledgeBases(): void
    {
        $f = $this->fake([
            'GET ' . self::KB => self::fixture('kb_list'),
            'POST ' . self::KB => ['status' => 201, 'body' => self::fixture('kb_created')],
            'GET ' . self::KB . 'kb-uuid-1' => self::fixture('kb_one'),
        ]);
        $c = $f->client();
        self::assertEquals([
            new KnowledgeBase('kb-uuid-1', 'Product Documentation', 'ready', []),
            new KnowledgeBase('kb-uuid-2', 'Internal Policies', 'processing', []),
        ], $c->knowledgeBases());
        self::assertSame('created', $c->createKnowledgeBase("B\u{fc}cher")->state);
        self::assertSame(['name' => "B\u{fc}cher"], $f->seen()[1]->json());
        [$d] = $c->knowledgeBase('kb-uuid-1')->documents;
        self::assertSame(['doc-uuid-1', 'manual.pdf', 1024000], [$d->id, $d->name, $d->sizeBytes]);
        self::assertSame([50, 1700000000.0, true], [$d->pageCount, $d->lastUpdated, $d->indexed]);
    }

    public function testUploadFileSendsAForm(): void
    {
        $f = $this->fake([
            'POST ' . self::KB . 'kb-1/files' => ['status' => 201, 'body' => self::fixture('kb_uploaded')],
        ]);
        $d = $f->client()->uploadFile('kb-1', "\u{dc}bung 1.PDF", "\x00\xff--\r\n");
        self::assertSame(['new-document-uuid', 'notes.txt', 0, false], [$d->id, $d->name, $d->sizeBytes, $d->indexed]);
        [$seen] = $f->seen();
        [$type, $boundary] = explode('; boundary=', $seen->headers['Content-Type']);
        self::assertSame('multipart/form-data', $type);
        self::assertSame(
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"\u{dc}bung 1.PDF\"\r\n"
            . "Content-Type: application/pdf\r\n\r\n\x00\xff--\r\n\r\n--{$boundary}--\r\n",
            $seen->body,
        );
    }

    public function testTheTypeComesFromTheExtension(): void
    {
        foreach (['a.md' => 'text/markdown', 'a.docx' => 'wordprocessingml', 'a' => 'octet-stream'] as $name => $type) {
            $f = $this->fake(['POST ' . self::KB . 'kb-1/files' => self::fixture('kb_uploaded')]);
            $f->client()->uploadFile('kb-1', $name, 'x');
            self::assertStringContainsString($type, $f->seen()[0]->body);
        }
    }

    public function testALargeUploadArrivesWhole(): void
    {
        $f = $this->fake(['POST ' . self::KB . 'kb-1/files' => self::fixture('kb_uploaded')]);
        $f->client()->uploadFile('kb-1', 'a.txt', str_repeat('x', 5_000_000));
        self::assertGreaterThanOrEqual(5_000_000, substr_count($f->seen()[0]->body, 'x'));
    }

    /**
     * @return list<array{\Closure(Client): mixed}>
     */
    public static function badArguments(): array
    {
        return [
            [static fn (Client $c) => $c->uploadFile('kb-1', '', 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', 'a/b.txt', 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', 'a".txt', 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', "a\r\nb.txt", 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', "a\xff.txt", 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', str_repeat('a', 256), 'x')],
            [static fn (Client $c) => $c->uploadFile('kb-1', 'a.txt', '')],
            [static fn (Client $c) => $c->uploadFile('kb-1', 'a.txt', str_repeat('x', Client::MAX_FILE_BYTES + 1))],
            [static fn (Client $c) => $c->createKnowledgeBase('ab')],
            [static fn (Client $c) => $c->createKnowledgeBase(str_repeat('a', 51))],
            [static fn (Client $c) => $c->createKnowledgeBase('    ')],
            [static fn (Client $c) => $c->knowledgeBase('../cost')],
            [static fn (Client $c) => $c->knowledgeBase("kb-1\n")],
            [static fn (Client $c) => $c->deleteFile('kb-1', 'a/b')],
            [static fn (Client $c) => $c->tailoredAi('')],
            [static fn (Client $c) => $c->createTailoredAi('', 's', 'p')],
            [static fn (Client $c) => $c->createTailoredAi(str_repeat('n', 51), 's', 'p')],
            [static fn (Client $c) => $c->createTailoredAi('n', str_repeat('s', 101), 'p')],
            [static fn (Client $c) => $c->createTailoredAi('n', 's', str_repeat('p', 2001))],
            [static fn (Client $c) => $c->updateTailoredAi('ai-1', new TailoredAiChange())],
            [static fn (Client $c) => $c->updateTailoredAi('ai-1', new TailoredAiChange(name: ' '))],
            [static fn (Client $c) => $c->costs('2026-02-30')],
            [static fn (Client $c) => $c->costs('1.1.2026')],
            [static fn (Client $c) => $c->costs('2026-02-02', '2026-02-01')],
            [static fn (Client $c) => $c->waitIngest('kb-1', 999, 1000)],
            [static fn (Client $c) => $c->waitIngest('kb-1', 1000, 999)],
        ];
    }

    /**
     * @param \Closure(Client): mixed $act
     */
    #[DataProvider('badArguments')]
    public function testBadArgumentsAreRefusedBeforeSending(\Closure $act): void
    {
        self::assertSame(0, self::refusal(static fn () => $act(self::local()))->status);
    }

    public function testDeletesAndIngest(): void
    {
        $f = $this->fake([
            'DELETE ' . self::KB . 'kb-1/files/doc-1' => self::fixture('kb_deleted'),
            'POST ' . self::KB . 'kb-1/ingest' => ['status' => 202, 'body' => self::fixture('kb_ingesting')],
            'DELETE ' . self::KB . 'kb-1' => self::fixture('kb_deleted'),
            'DELETE ' . self::AI . 'ai-1' => self::fixture('kb_deleted'),
        ]);
        $f->client()->deleteFile('kb-1', 'doc-1');
        $f->client()->ingest('kb-1');
        $f->client()->deleteKnowledgeBase('kb-1');
        $f->client()->deleteTailoredAi('ai-1');
        self::assertSame(['', '', '', ''], array_map(static fn (Seen $s) => $s->body, $f->seen()));
    }

    public function testIngestStatus(): void
    {
        $failed = '[{"documentId": "d", "knowledgeBaseId": "kb-1", "errorMessage": "no text"}]';
        $f = $this->fake([
            'GET ' . self::KB . 'a/status' => self::statusReply('processing', '0.5'),
            'GET ' . self::KB . 'b/status' => self::statusReply('failed', errors: $failed),
            'GET ' . self::KB . 'c/status' => '{"data": {"id": "c"}}',
        ]);
        self::assertSame(0.5, $f->client()->ingestStatus('a')->progress);
        $b = $f->client()->ingestStatus('b');
        self::assertSame([-1.0, 'no text'], [$b->progress, $b->errors[0]->errorMessage]);
        $e = self::refusal(static fn () => $f->client()->ingestStatus('c'));
        self::assertStringContainsString('no state', $e->getMessage());
    }

    public function testWaitIngestRidesOutATransientFailure(): void
    {
        $f = $this->fake([
            'GET ' . self::KB . 'kb-1/status#1' => ['status' => 503],
            'GET ' . self::KB . 'kb-1/status#2' => self::statusReply('processing'),
            'GET ' . self::KB . 'kb-1/status' => self::statusReply('ready', '1'),
        ]);
        self::assertSame('ready', $f->client()->waitIngest('kb-1', 1000, 10_000)->state);
        self::assertCount(3, $f->seen());
    }

    public function testWaitIngestEndsOnFailureDeletionOrARefusal(): void
    {
        $f = $this->fake([
            'GET ' . self::KB . 'a/status' => self::statusReply('failed'),
            'GET ' . self::KB . 'b/status' => self::statusReply('to_delete'),
        ]);
        $c = $f->client();
        self::assertSame('failed', $c->waitIngest('a', 1000, 1000)->state);
        $e = self::refusal(static fn () => $c->waitIngest('b', 1000, 1000));
        self::assertStringContainsString('marked for deletion', $e->getMessage());
        self::assertSame(404, self::refusal(static fn () => $c->waitIngest('c', 1000, 1000))->status);
    }

    public function testWaitIngestKeepsToItsDeadline(): void
    {
        $f = $this->fake([
            'GET ' . self::KB . 'a/status' => self::statusReply('processing'),
            'GET ' . self::KB . 'b/status' => ['sleep' => 3.0],
        ]);
        foreach (['a' => 'processing', 'b' => 'not polled'] as $id => $state) {
            $took = self::seconds(static function () use ($f, $id, $state): void {
                try {
                    $f->client()->waitIngest($id, 1000, 1200);
                    self::fail('no timeout');
                } catch (TimeoutException $e) {
                    self::assertStringContainsString("still {$state} after 1200 ms", $e->getMessage());
                }
            });
            self::assertLessThan(2.0, $took);
        }
    }

    public function testTailoredAis(): void
    {
        $f = $this->fake([
            'POST ' . self::AI => ['status' => 201, 'body' => self::fixture('tai_created')],
            'GET ' . self::AI => self::fixture('tai_list'),
            'GET ' . self::AI . 'a1b2c3d4' => self::fixture('tai_one'),
            'PUT ' . self::AI . 'a1b2c3d4' => self::fixture('tai_one'),
            'POST ' . self::AI . 'a1b2c3d4/knowledge-base' => '{"success": true}',
        ]);
        $c = $f->client();
        $made = $c->createTailoredAi('Helper', 'Helps.', 'Be kind.');
        self::assertSame([1765184807.56, []], [$made->createdAt, $made->knowledgeBaseIds]);
        [$first, $second] = $c->tailoredAis();
        self::assertSame(['', []], [$first->systemPrompt, $first->knowledgeBaseIds]);
        self::assertSame(['kb-uuid-1'], $second->knowledgeBaseIds);
        $one = $c->tailoredAi('a1b2c3d4');
        self::assertSame([['kb-uuid-1'], 1765184807.0], [$one->knowledgeBaseIds, $one->createdAt]);
        $c->updateTailoredAi('a1b2c3d4', new TailoredAiChange(systemPrompt: 'Answer in German.'));
        $c->connectKnowledgeBase('a1b2c3d4', 'kb-uuid-1');
        $c->disconnectKnowledgeBase('a1b2c3d4');
        $seen = $f->seen();
        self::assertSame(['name' => 'Helper', 'summary' => 'Helps.', 'systemPrompt' => 'Be kind.'], $seen[0]->json());
        self::assertSame(['systemPrompt' => 'Answer in German.'], $seen[3]->json());
        self::assertSame(['knowledgeBaseId' => 'kb-uuid-1'], $seen[4]->json());
        self::assertSame(['knowledgeBaseId' => null], $seen[5]->json());
    }

    public function testCosts(): void
    {
        $report = self::fixture('cost_report');
        $f = $this->fake([
            'GET /api/v1/cost' => $report,
            'GET /api/v1/cost?fromDate=2026-01-01' => "{\"data\": {$report}}",
            'GET /api/v1/cost?fromDate=2026-01-01&toDate=2026-01-31' => $report,
            'GET /api/v1/cost?toDate=2026-01-31' => ['status' => 403, 'body' => '{"message": "no permission"}'],
        ]);
        $c = $f->client();
        $r = $c->costs();
        self::assertSame([2, 57.25], [$r->totalClients, $r->totalCost]);
        self::assertSame(['', 5000.0, 'API_CLIENT'], [
            $r->entries[1]->email,
            $r->entries[1]->freeCredit,
            $r->entries[1]->clientType,
        ]);
        self::assertEquals($r, $c->costs('2026-01-01'));
        self::assertEquals($r, $c->costs('2026-01-01', '2026-01-31'));
        self::assertSame(403, self::refusal(static fn () => $c->costs(toDate: '2026-01-31'))->status);
    }

    public function testMalformedRepliesAreRefused(): void
    {
        foreach ([
            '{"data": {}}',
            '{"data": {"id": ""}}',
            '{"data": []}',
            '{"data": {"id": "x", "documents": {}, "knowledgeBases": {}}}',
            '{"data": {"id": "x", "documents": [{"name": "a"}], "knowledgeBases": [{}]}}',
        ] as $body) {
            $f = $this->fake([
                'GET ' . self::KB . 'x' => $body,
                'GET ' . self::AI . 'x' => $body,
                'GET /api/v1/cost' => $body,
            ]);
            $c = $f->client();
            self::refusal(static fn () => $c->knowledgeBase('x'));
            self::refusal(static fn () => $c->tailoredAi('x'));
            self::assertSame(0, self::refusal(static fn () => $c->costs())->status);
        }
    }

    public function testACreateIsNotRetriedOn5xx(): void
    {
        $down = ['status' => 503, 'headers' => self::NOW];
        $f = $this->fake([
            'POST ' . self::KB => $down,
            'POST ' . self::KB . 'x/files' => $down,
            'POST ' . self::KB . 'x/ingest' => $down,
            'POST ' . self::AI => $down,
        ]);
        $c = $f->client();
        self::refusal(static fn () => $c->createKnowledgeBase('abc'));
        self::refusal(static fn () => $c->uploadFile('x', 'a.txt', 'x'));
        self::refusal(static fn () => $c->ingest('x'));
        self::refusal(static fn () => $c->createTailoredAi('n', 's', 'p'));
        self::assertCount(4, $f->seen());
    }
}
