<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

use Mplx\Academicai\ChatRequest;
use Mplx\Academicai\Exception\LimitException;
use Mplx\Academicai\Reply;
use Mplx\Academicai\Usage;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Building a chat request, sending it, and reading the reply.
 */
final class ChatTest extends TestCase
{
    private const string CHAT = 'POST /api/v1/llm/chat';

    private function sent(ChatRequest $request): mixed
    {
        $f = $this->fake([self::CHAT => self::fixture('chat')]);
        $f->client()->chat($request);
        return $f->seen()[0]->json();
    }

    private static function refused(ChatRequest $request): string
    {
        $e = self::refusal(static fn () => self::local()->chat($request));
        self::assertSame(0, $e->status);
        return $e->getMessage();
    }

    public function testTheBuilders(): void
    {
        $bare = new ChatRequest('gpt-4o');
        $r = $bare->addUserText('Hi')
            ->addMessage('assistant', 'Hello')
            ->withTailoredAi('a1b2c3d4')
            ->withEffort('none');
        self::assertSame([
            'model' => 'gpt-4o',
            'messages' => [['role' => 'user', 'content' => 'Hi'], ['role' => 'assistant', 'content' => 'Hello']],
            'tailoredAiId' => 'a1b2c3d4',
            'reasoningEffort' => 'none',
        ], $r->toArray());
        self::assertSame(['type' => 'json_object'], $r->withJsonOutput()->toArray()['responseFormat']);
        self::assertSame(5, $r->withField('maxTokens', 5)->toArray()['maxTokens']);
        self::assertSame(['model' => 'gpt-4o', 'messages' => []], $bare->toArray());
        self::assertEquals($r, ChatRequest::fromArray($r->toArray()));
    }

    /**
     * @return list<array{\Closure(ChatRequest): ChatRequest}>
     */
    public static function refusedBuilds(): array
    {
        return [
            [static fn (ChatRequest $r) => $r->addMessage('system', 'x')],
            [static fn (ChatRequest $r) => $r->addMessage('', 'x')],
            [static fn (ChatRequest $r) => new ChatRequest('  ')],
            [static fn (ChatRequest $r) => $r->withEffort('extreme')],
            [static fn (ChatRequest $r) => $r->withTailoredAi('')],
            [static fn (ChatRequest $r) => $r->withSystem(" \n")],
            [static fn (ChatRequest $r) => $r->withField('messages', [])],
            [static fn (ChatRequest $r) => ChatRequest::fromArray(['model' => 'm'])],
            [static fn (ChatRequest $r) => ChatRequest::fromArray(['model' => 'm', 'messages' => ['a' => 1]])],
        ];
    }

    /**
     * @param \Closure(ChatRequest): ChatRequest $build
     */
    #[DataProvider('refusedBuilds')]
    public function testTheBuildersRefuseWhatTheServiceWould(\Closure $build): void
    {
        self::assertSame(0, self::refusal(static fn () => $build(new ChatRequest('gpt-4o')))->status);
    }

    public function testChat(): void
    {
        $f = $this->fake([self::CHAT => self::fixture('chat')]);
        $reply = $f->client()->chat(new ChatRequest('gpt-4o')->addUserText("Gr\u{fc}\u{df} dich"));
        self::assertSame(['OK', 'stop', ''], [$reply->text(), $reply->finishReason(), $reply->warning()]);
        self::assertEquals(new Usage(195, 5, 200), $reply->usage());
        self::assertSame([], $reply->citations());
        self::assertSame('gpt-6.1-terra', $reply->toArray()['model']);
        self::assertSame(
            "{\"model\":\"gpt-4o\",\"messages\":[{\"role\":\"user\",\"content\":\"Gr\u{fc}\u{df} dich\"}]}",
            $f->seen()[0]->body,
        );
    }

    public function testTheInstructionsGoBeforeTheFirstUserMessage(): void
    {
        $r = new ChatRequest('m')->withSystem('Be brief.')->addUserText('Hi');
        self::assertSame(
            ['model' => 'm', 'messages' => [['role' => 'user', 'content' => "Be brief.\n\nHi"]]],
            $this->sent($r),
        );
        self::assertSame('Be brief.', $r->toArray()['system']);
        $opens = new ChatRequest('m')->addMessage('assistant', 'Hello')->withSystem('Be brief.');
        self::assertSame([
            'model' => 'm',
            'messages' => [
                ['role' => 'user', 'content' => 'Be brief.'],
                ['role' => 'assistant', 'content' => 'Hello'],
            ],
        ], $this->sent($opens));
    }

    public function testWithSystemReplacesAndRemoves(): void
    {
        $r = new ChatRequest('m')->withSystem('a')->withSystem('b');
        self::assertSame('b', $r->toArray()['system']);
        self::assertEquals(new ChatRequest('m'), $r->withSystem(''));
    }

    public function testAddReplyContinuesTheConversation(): void
    {
        $r = new ChatRequest('m')->addUserText('Hi')->addReply(new Reply(['content' => 'Hello']));
        self::assertSame([
            ['role' => 'user', 'content' => 'Hi'],
            ['role' => 'assistant', 'content' => 'Hello'],
        ], $r->toArray()['messages']);
    }

    public function testChatRefusesWhatTheServiceWould(): void
    {
        $request = static fn (array $fields): ChatRequest
            => ChatRequest::fromArray($fields + ['model' => 'm', 'messages' => []]);
        $user = static fn (mixed $content): array => [['role' => 'user', 'content' => $content]];
        self::assertStringContainsString('names no model', self::refused($request(['model' => ''])));
        self::assertStringContainsString(
            'the role "system"',
            self::refused($request(['messages' => [['role' => 'system', 'content' => 'x']]])),
        );
        self::assertStringContainsString('not text', self::refused($request(['messages' => $user([['a' => 1]])])));
        self::assertStringContainsString('has the role', self::refused($request(['messages' => ['x']])));
        self::assertStringContainsString('system is not text', self::refused($request(['system' => 1])));
    }

    public function testJsonOutputMustBeAskedFor(): void
    {
        $r = new ChatRequest('m')->withJsonOutput();
        self::assertStringContainsString('must say "JSON"', self::refused($r->addUserText('Vienna?')));
        $this->sent($r->addUserText('Vienna, as json'));
        $this->sent($r->addUserText('Vienna?')->withSystem('Answer in JSON.'));
    }

    public function testParsed(): void
    {
        $reply = new Reply(['content' => '{"a": [1], "b": {}}', 'finishReason' => 'stop']);
        self::assertSame(['a' => [1], 'b' => []], $reply->parsed());
        foreach (['length', 'MAX_TOKENS', 'max_tokens'] as $reason) {
            $cut = new Reply(['content' => '{}', 'finishReason' => $reason]);
            self::assertStringContainsString('ran out of tokens', self::refusal($cut->parsed(...))->getMessage());
        }
        $chatty = new Reply(['content' => 'Sure! {}']);
        self::assertStringContainsString('not JSON', self::refusal($chatty->parsed(...))->getMessage());
        $this->expectException(LimitException::class);
        new Reply(['content' => str_repeat('[', 2000)])->parsed();
    }

    public function testAChatIsNotRetriedOn5xxButOn429(): void
    {
        $r = new ChatRequest('m')->addUserText('Hi');
        $starved = '{"meta": {"error": {"internalErrorCode": 600}}}';
        $f = $this->fake([self::CHAT => ['status' => 500, 'body' => $starved, 'headers' => self::NOW]]);
        $e = self::refusal(static fn () => $f->client()->chat($r));
        self::assertSame([500, '600'], [$e->status, $e->errorCode]);
        self::assertCount(1, $f->seen());
        $f = $this->fake([
            self::CHAT . '#1' => ['status' => 429, 'headers' => self::NOW],
            self::CHAT => self::fixture('chat'),
        ]);
        self::assertSame('OK', $f->client()->chat($r)->text());
    }

    public function testTheCitationsOfARagReply(): void
    {
        $f = $this->fake([self::CHAT => self::fixture('rag')]);
        $reply = $f->client()->chat(new ChatRequest('m')->addUserText('Hi'));
        [$c] = $reply->citations();
        self::assertSame([1, 'document', 2], [$c->index, $c->sourceType, $c->pageNumber]);
        self::assertSame('Document Name.pdf', $c->documentName);
        self::assertSame('00000000-0000-4000-8000-000000000003', $c->knowledgeBaseId);
        // a stored reply reads the same
        self::assertEquals([$c], new Reply($reply->toArray())->citations());
    }

    public function testUsageSumsUpWhenThereIsNoTotal(): void
    {
        $usage = new Reply(['usage' => ['promptTokens' => 2, 'completionTokens' => 3]])->usage();
        self::assertSame(5, $usage->totalTokens);
        self::assertEquals(new Usage(0, 0, 0), new Reply([])->usage());
    }

    public function testAMalformedAnswerIsRefused(): void
    {
        foreach (['[]', '"x"', 'null', '{"content": 1}'] as $data) {
            $f = $this->fake([self::CHAT => "{\"success\": true, \"data\": {$data}}"]);
            self::refusal(static fn () => $f->client()->chat(new ChatRequest('m')->addUserText('Hi')));
        }
        foreach ([
            new Reply(['citations' => ['a' => 1]])->citations(...),
            new Reply(['citations' => ['x']])->citations(...),
            new Reply(['citations' => [['index' => '1']]])->citations(...),
            new Reply(['usage' => ['promptTokens' => 1.5]])->usage(...),
            new Reply(['finishReason' => 1])->finishReason(...),
        ] as $read) {
            self::assertSame(0, self::refusal($read)->status);
        }
    }
}
