<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\AcademicaiException;
use Mplx\Academicai\Exception\ClosedException;
use Mplx\Academicai\Exception\ExceptionInterface;
use Mplx\Academicai\Exception\LimitException;
use Mplx\Academicai\Exception\NetException;
use Mplx\Academicai\Exception\TimeoutException;
use Mplx\Academicai\Internal\Http;
use Mplx\Academicai\TlsOptions;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The client's settings, the HTTP exchange, retries and errors.
 */
final class ClientTest extends TestCase
{
    public function testTheRootUrlLosesItsTrailingSlash(): void
    {
        $c = new Client('https://ai.example.org/', self::ID, self::SECRET);
        self::assertSame('https://ai.example.org', $c->baseUrl);
        self::assertSame(
            'https://example.org/ai',
            new Client('https://example.org/ai//', self::ID, self::SECRET)->baseUrl,
        );
        self::assertSame([600_000, 2, 33_554_432], [$c->timeoutMs, $c->retries, $c->maxBytes]);
    }

    /**
     * @return list<array{string}>
     */
    public static function malformedUrls(): array
    {
        return [
            [''],
            ['ai.example.org'],
            ['ftp://ai.example.org'],
            ['https://ai.example.org?x=1'],
            ['https://ai.example.org:0'],
            ['https://ai.example.org:65536'],
            ['https://ai.example.org/../x'],
            ['https://exa mple.org'],
            ['https://user:pw@example.org'],
            ["https://ai.example.org\n"],
        ];
    }

    #[DataProvider('malformedUrls')]
    public function testAMalformedUrlIsRefused(string $url): void
    {
        $e = self::refusal(static fn () => new Client($url, self::ID, self::SECRET));
        self::assertStringContainsString('a base URL is', $e->getMessage());
        self::assertSame(['academicai', 0], [$e->kind(), $e->status]);
    }

    public function testTheVersionPrefixIsRefused(): void
    {
        foreach (['/api/v1', '/api/v1/', '/x/api/v2'] as $path) {
            $e = self::refusal(static fn () => new Client("https://a.org{$path}", self::ID, self::SECRET));
            self::assertStringContainsString('without /api/v1', $e->getMessage());
        }
        foreach (['http://api', 'http://api:8080', 'https://x.org/api', 'https://x.org/v1/api'] as $url) {
            self::assertSame($url, new Client($url, self::ID, self::SECRET)->baseUrl);
        }
    }

    /**
     * @return list<array{string, string, string}>
     */
    public static function badCredentials(): array
    {
        return [
            ['', self::SECRET, 'the client id is blank'],
            [self::ID, '   ', 'the client secret is blank'],
            [self::ID, ' s3cret ', 'white space'],
            [self::ID, "s3cret\nX-Evil: 1", 'control character'],
            [self::ID, str_repeat('s3cret', 1000), 'over 4096'],
            [self::ID, "s3cret\xff", 'not valid UTF-8'],
        ];
    }

    #[DataProvider('badCredentials')]
    public function testBadCredentialsAreRefusedWithoutShowingThem(string $id, string $secret, string $why): void
    {
        $e = self::refusal(static fn () => new Client('https://a.org', $id, $secret));
        self::assertStringContainsString($why, $e->getMessage());
        self::assertStringNotContainsString('s3cret', $e->getMessage());
    }

    public function testTheSecretIsNotDumped(): void
    {
        self::assertStringNotContainsString(self::SECRET, print_r(self::local(), true));
    }

    public function testTheClientsOwnAndMalformedHeadersAreRefused(): void
    {
        foreach (['X-Client-Secret', 'x-client-id', 'Content-Type', 'HOST', 'Connection', 'a b', ''] as $name) {
            self::refusal(static fn () => self::local()->withHeader($name, 'x'));
        }
        $c = self::local()->withHeader('X-Trace', 'a')->withHeader('x-trace', 'b');
        self::assertSame(['x-trace' => 'b'], $c->headers);
        self::assertSame(['X-Trace' => 'c'], $c->withHeader('X-Trace', 'c')->headers);
    }

    public function testTheSettingsCheckTheirRangesAndCopy(): void
    {
        $c = self::local();
        self::assertSame(1000, $c->withTimeout(1000)->timeoutMs);
        self::assertSame(0, $c->withRetries(0)->retries);
        self::assertSame(65536, $c->withMaxBytes(65536)->maxBytes);
        self::assertTrue($c->withPlainHttp()->allowPlainHttp);
        self::assertTrue($c->withTls(new TlsOptions(skipVerify: true))->tls->skipVerify);
        self::assertFalse($c->allowPlainHttp);
        foreach ([
            static fn () => $c->withTimeout(999),
            static fn () => $c->withTimeout(86_400_001),
            static fn () => $c->withRetries(-1),
            static fn () => $c->withRetries(11),
            static fn () => $c->withMaxBytes(65535),
        ] as $act) {
            self::assertStringContainsString('must be', self::refusal($act)->getMessage());
        }
    }

    public function testPlainHttpToAnotherMachineIsRefused(): void
    {
        $c = new Client('http://ai.example.org', self::ID, self::SECRET);
        $e = self::refusal(static fn () => $c->call('GET', '/llm/models'));
        self::assertStringContainsString('"ai.example.org" would send', $e->getMessage());
        self::assertSame(0, $e->status);
    }

    public function testModels(): void
    {
        $f = $this->fake(['GET /api/v1/llm/models' => self::fixture('models')]);
        [$first, $second] = $f->client()->models();
        self::assertSame('gpt-5-large', $first->id);
        self::assertSame([200000, 100000], [$first->contextWindow, $first->outputTokenLimit]);
        self::assertSame([0.00125, 0.01], [$first->inputCost, $first->outputCost]);
        self::assertCount(4, $first->costs);
        self::assertSame(['per_tool_call', 0.005], [$first->costs[3]->costType, $first->costs[3]->cost]);
        self::assertSame(['mistral-large-2411', 0.0, []], [$second->id, $second->inputCost, $second->costs]);
        [$seen] = $f->seen();
        self::assertSame('application/json', $seen->headers['Accept']);
        self::assertSame(self::ID, $seen->headers['X-Client-ID']);
        self::assertSame(self::SECRET, $seen->headers['X-Client-Secret']);
        self::assertArrayNotHasKey('Content-Type', $seen->headers);
    }

    /**
     * @return list<array{string}>
     */
    public static function malformedModels(): array
    {
        return [
            ['{"success": true}'],
            ['{"data": {}}'],
            ['{"data": {"modelName": "x"}}'],
            ['{"data": [{"contextWindow": 1}]}'],
            ['{"data": [{"modelName": "x", "contextWindow": "big"}]}'],
            ['{"data": [{"modelName": "x", "contextWindow": true}]}'],
            ['{"data": [{"modelName": "x", "costs": {}}]}'],
            ['{"data": [{"modelName": "x", "costs": [{"costType": "input_tokens", "cost": "1"}]}]}'],
            ['not json'],
            ["\"\xff\""],
        ];
    }

    #[DataProvider('malformedModels')]
    public function testAMalformedModelListIsRefused(string $body): void
    {
        $raw = "HTTP/1.1 200 OK\r\nContent-Length: " . \strlen($body) . "\r\n\r\n{$body}";
        $answer = mb_check_encoding($body, 'UTF-8') ? ['raw' => [$raw]] : ['body' => '{"data": 1}'];
        $f = $this->fake(['GET /api/v1/llm/models' => $answer]);
        self::assertSame('academicai', self::refusal(static fn () => $f->client()->models())->kind());
    }

    public function testSuccessFalseOnA2xxIsAnError(): void
    {
        $f = $this->fake(['GET /api/v1/llm/models' => self::fixture('kb_unavailable')]);
        $e = self::refusal(static fn () => $f->client()->call('GET', '/llm/models'));
        self::assertSame([200, '603', '/api/v1/llm/models'], [$e->status, $e->errorCode, $e->path]);
        self::assertSame(
            'academicai: call GET "/llm/models": Knowledge base is not ready (HTTP 200, code 603)',
            $e->getMessage(),
        );
    }

    /**
     * @return list<array{int, string, non-empty-string, string}>
     */
    public static function errorBodies(): array
    {
        return [
            [400, self::fixture('validation'), 'messages: Field required (HTTP 400, code 404)', '404'],
            [422, self::fixture('fastapi_detail'), 'Field required; Field required (HTTP 422)', ''],
            [401, 'Invalid client credentials', 'Invalid client credentials (HTTP 401)', ''],
            [403, '<html><body>No</body></html>', ': Forbidden (HTTP 403)', ''],
            [
                404,
                '{"error": {"message": "Not found", "code": "NOT_FOUND"}}',
                'Not found (HTTP 404, code NOT_FOUND)',
                'NOT_FOUND',
            ],
            [400, '{"error": "toDate is early"}', 'toDate is early (HTTP 400)', ''],
            [400, '{"message": "a\u001b[31m\u202eb"}', 'a?[31m?b (HTTP 400)', ''],
            [302, '', '(HTTP 302)', ''],
        ];
    }

    /**
     * @param non-empty-string $said
     */
    #[DataProvider('errorBodies')]
    public function testErrorBodiesOfEveryShape(int $status, string $body, string $said, string $code): void
    {
        $f = $this->fake(['GET /api/v1/a' => [
            'status' => $status,
            'body' => $body,
            'headers' => $status === 302 ? ['Location' => 'http://127.0.0.1:1/'] : [],
        ]]);
        $e = self::refusal(static fn () => $f->client()->call('GET', '/a'));
        self::assertStringEndsWith($said, $e->getMessage());
        self::assertSame([$status, $code], [$e->status, $e->errorCode]);
    }

    public function testAnEchoedSecretIsMasked(): void
    {
        foreach ([self::SECRET, 'ab"cd\ef-0123456789', "s\u{e9}cret-0123456789"] as $secret) {
            $f = $this->fake([
                'GET /api/v1/a' => ['status' => 401, 'body' => json_encode(['message' => "secret {$secret} revoked"])],
                'GET /api/v1/b' => ['status' => 401, 'body' => json_encode(['message' => 'no', 'code' => $secret])],
                'GET /api/v1/c' => "echo {$secret}",
            ]);
            $c = new Client($f->url, self::ID, $secret);
            $message = static fn (string $path): string
                => self::refusal(static fn () => $c->call('GET', $path))->getMessage();
            self::assertStringContainsString('secret *** revoked', $message('/a'));
            self::assertStringEndsWith('code ***)', $message('/b'));
            self::assertStringNotContainsString($secret, $message('/c'));
            self::assertSame($secret, $f->seen()[0]->headers['X-Client-Secret']);
        }
    }

    public function testARepeatableRequestIsRetried(): void
    {
        $f = $this->fake([
            'GET /api/v1/llm/models#1' => ['status' => 503, 'headers' => self::NOW],
            'GET /api/v1/llm/models#2' => ['status' => 408, 'headers' => self::NOW],
            'GET /api/v1/llm/models' => self::fixture('models'),
        ]);
        self::assertCount(2, $f->client()->models());
        self::assertCount(3, $f->seen());
    }

    public function testAPostIsRetriedOnlyOn429(): void
    {
        $f = $this->fake([
            'POST /api/v1/x#1' => ['status' => 429, 'headers' => self::NOW],
            'POST /api/v1/x' => '{"success": true}',
            'POST /api/v1/y' => ['status' => 503, 'headers' => self::NOW],
            'PATCH /api/v1/y' => ['status' => 503, 'headers' => self::NOW],
        ]);
        $c = $f->client();
        self::assertSame(['success' => true], $c->call('POST', '/x', ['a' => 1.0]));
        self::assertSame(503, self::refusal(static fn () => $c->call('POST', '/y'))->status);
        self::assertSame(503, self::refusal(static fn () => $c->call('PATCH', '/y'))->status);
        $seen = $f->seen();
        self::assertSame(['POST', 'POST', 'POST', 'PATCH'], array_map(static fn (Seen $s) => $s->method, $seen));
        self::assertSame('{"a":1.0}', $seen[0]->body);
        self::assertSame('application/json', $seen[0]->headers['Content-Type']);
        self::assertArrayNotHasKey('Content-Type', $seen[2]->headers);
        self::assertSame('0', $seen[2]->headers['Content-Length']);
    }

    public function testALongRetryAfterIsNotWaitedFor(): void
    {
        $f = $this->fake(['GET /api/v1/a' => ['status' => 429, 'headers' => ['Retry-After' => '120']]]);
        $e = self::refusal(static fn () => $f->client()->call('GET', '/a'));
        self::assertSame([429, 120_000], [$e->status, $e->retryAfterMs]);
        self::assertCount(1, $f->seen());
    }

    public function testNoRetriesLeftGivesTheLastError(): void
    {
        $f = $this->fake(['GET /api/v1/a' => ['status' => 500, 'headers' => self::NOW]]);
        $c = $f->client()->withRetries(1);
        self::assertSame(500, self::refusal(static fn () => $c->call('GET', '/a'))->status);
        self::assertCount(2, $f->seen());
    }

    public function testTheWaitAReplyNames(): void
    {
        self::assertSame(-1, Http::namedWait([]));
        self::assertSame(1, Http::namedWait(['retry-after-ms' => '00000000000001']));
        self::assertSame(1500, Http::namedWait(['retry-after-ms' => 'x', 'retry-after' => '1.5']));
        self::assertSame(1_000_000_000_000, Http::namedWait(['retry-after' => '99999999999999999999']));
        self::assertSame(0, Http::namedWait(['retry-after' => 'Wed, 21 Oct 2015 07:28:00 GMT']));
        self::assertSame(-1, Http::namedWait(['retry-after' => 'Tue, 31 Feb 2015 07:28:00 GMT']));
        self::assertSame(-1, Http::namedWait(['retry-after' => '-1']));
        $soon = Http::namedWait(['retry-after' => gmdate('D, d M Y H:i:s', time() + 30) . ' GMT']);
        self::assertGreaterThan(25_000, $soon);
        self::assertLessThanOrEqual(30_000, $soon);
        self::assertSame([500, 1000, 8000, 8000, 8000], array_map(Http::backoff(...), [0, 1, 4, 5, 9]));
    }

    public function testADeadlineIsATimeout(): void
    {
        $f = $this->fake(['GET /api/v1/slow' => ['sleep' => 1.5]]);
        try {
            $f->client()->withTimeout(1000)->call('GET', '/slow');
            self::fail('no timeout');
        } catch (TimeoutException $e) {
            self::assertStringContainsString('no reply within 1000 ms', $e->getMessage());
            self::assertSame('timeout', $e->kind());
        }
        self::assertCount(1, $f->seen());
    }

    public function testAReplyThatTricklesInMeetsTheDeadlineToo(): void
    {
        foreach (["HTTP/1.1 200 OK\r\nX-Slow: ", "HTTP/1.1 200 OK\r\nContent-Length: 100\r\n\r\n"] as $head) {
            $f = $this->fake(['GET /api/v1/drip' => ['raw' => [$head, ...array_fill(0, 30, 'x')], 'pause' => 0.1]]);
            $took = self::seconds(static function () use ($f): void {
                try {
                    $f->client()->withTimeout(1000)->call('GET', '/drip');
                    self::fail('no timeout');
                } catch (TimeoutException) {
                }
            });
            self::assertGreaterThan(0.9, $took);
            self::assertLessThan(1.6, $took);
        }
    }

    public function testAReplyOverTheCapIsALimit(): void
    {
        $big = '{"data": "' . str_repeat('x', 70000) . '"}';
        $chunked = dechex(\strlen($big)) . "\r\n{$big}\r\n0\r\n\r\n";
        $f = $this->fake([
            'GET /api/v1/big' => $big,
            'GET /api/v1/chunked' => ['raw' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n", $chunked]],
        ]);
        foreach (['/big', '/chunked'] as $path) {
            self::assertSame(json_decode($big, true), $f->client()->call('GET', $path));
            try {
                $f->client()->withMaxBytes(65536)->call('GET', $path);
                self::fail('no limit');
            } catch (LimitException $e) {
                self::assertStringContainsString('over 65536 bytes', $e->getMessage());
            }
        }
    }

    public function testJsonNestedTooDeepIsALimit(): void
    {
        $f = $this->fake(['GET /api/v1/deep' => str_repeat('[', 2000) . str_repeat(']', 2000)]);
        $this->expectException(LimitException::class);
        $f->client()->call('GET', '/deep');
    }

    /**
     * @return list<array{string}>
     */
    public static function cutOff(): array
    {
        return [
            [''],
            ["HTTP/1.1 200 OK\r\nContent-Length: 10\r\n\r\n{}"],
            ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n5\r\n{}"],
        ];
    }

    #[DataProvider('cutOff')]
    public function testAReplyCutOffIsClosed(string $raw): void
    {
        $f = $this->fake(['GET /api/v1/cut' => ['raw' => [$raw]]]);
        try {
            $f->client()->call('GET', '/cut');
            self::fail('not closed');
        } catch (ClosedException $e) {
            self::assertSame('closed', $e->kind());
        }
        self::assertCount(1, $f->seen());
    }

    public function testAReplyThatIsNotHttpIsRefused(): void
    {
        $f = $this->fake(['GET /api/v1/a' => ['raw' => ["SSH-2.0-OpenSSH_10\r\n\r\n"]]]);
        $e = self::refusal(static fn () => $f->client()->call('GET', '/a'));
        self::assertStringContainsString('sent no valid reply', $e->getMessage());
    }

    public function testAConnectionResetAfterSendingIsNotRetried(): void
    {
        $f = $this->fake(['GET /api/v1/a' => ['reset' => true], 'POST /api/v1/a' => ['reset' => true]]);
        foreach (['GET' => null, 'POST' => ['a' => 1]] as $method => $body) {
            try {
                $f->client()->call($method, '/a', $body);
                self::fail('no error');
            } catch (NetException $e) {
                self::assertTrue($e->sent);
            }
        }
        self::assertCount(2, $f->seen());
    }

    public function testANetworkFailureBeforeSendingIsRetried(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($server);
        $c = new Client('http://' . stream_socket_get_name($server, false), self::ID, self::SECRET);
        fclose($server);
        foreach ([[0, 0.0, 0.4], [1, 0.5, 2.0]] as [$retries, $least, $most]) {
            $took = self::seconds(static function () use ($c, $retries): void {
                try {
                    $c->withRetries($retries)->call('GET', '/llm/models');
                    self::fail('no error');
                } catch (NetException $e) {
                    self::assertSame(['net', false], [$e->kind(), $e->sent]);
                    self::assertSame(\CURLE_COULDNT_CONNECT, $e->curlError);
                }
            });
            self::assertGreaterThanOrEqual($least, $took);
            self::assertLessThan($most, $took);
        }
    }

    public function testCallChecksTheMethodAndPath(): void
    {
        $c = self::local();
        $message = static fn (string $method, string $path, mixed $body = null): string
            => self::refusal(static fn () => $c->call($method, $path, \is_array($body) ? $body : null))->getMessage();
        self::assertStringContainsString('the method is', $message('HEAD', '/x'));
        foreach (['x', '//x', '/a/../b', '/a/%2e%2E/b', '/a b', '/a#b', '/a\b', '/..?x', "/a\r\nb"] as $path) {
            self::assertStringContainsString('the path starts with', $message('GET', $path));
        }
        self::assertStringContainsString('ASCII', $message('GET', "/\u{e9}"));
        self::assertStringContainsString('cannot be written as JSON', $message('POST', '/x', ['a' => \NAN]));
        self::assertStringContainsString('cannot be written as JSON', $message('POST', '/x', ['a' => "\xff"]));
    }

    public function testCallReturnsTheWholeReply(): void
    {
        $f = $this->fake(['GET /api/v1/a?b=c' => self::fixture('models'), 'DELETE /api/v1/a' => '']);
        $reply = $f->client()->call('GET', '/a?b=c');
        self::assertIsArray($reply);
        self::assertSame('Models list retrieved successfully', $reply['message']);
        self::assertNull($f->client()->call('DELETE', '/a'));
    }

    public function testEveryExceptionSharesAnInterface(): void
    {
        foreach ([
            new AcademicaiException('x'),
            new TimeoutException('x'),
            new LimitException('x'),
            new ClosedException('x'),
            new NetException('x', false, 7),
        ] as $e) {
            self::assertInstanceOf(ExceptionInterface::class, $e);
        }
    }

    public function testTlsVerifiesTheCertificate(): void
    {
        if (!\extension_loaded('openssl')) {
            self::markTestSkipped('needs ext-openssl');
        }
        $dir = sys_get_temp_dir() . '/academicai-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents("{$dir}/cnf", "[req]\ndistinguished_name=dn\n[dn]\n[v3]\nsubjectAltName=DNS:localhost\n");
        $options = ['config' => "{$dir}/cnf", 'x509_extensions' => 'v3', 'private_key_bits' => 2048];
        $key = openssl_pkey_new($options);
        self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        $made = $key;
        $csr = openssl_csr_new(['commonName' => 'localhost'], $made, $options);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $csr);
        $cert = openssl_csr_sign($csr, null, $key, 2, $options);
        self::assertNotFalse($cert);
        openssl_x509_export($cert, $pem);
        openssl_pkey_export($key, $keyPem, null, $options);
        self::assertIsString($pem);
        self::assertIsString($keyPem);
        file_put_contents("{$dir}/both.pem", $pem . $keyPem);
        $command = [\PHP_BINARY, __DIR__ . '/tls-service.php', "{$dir}/both.pem"];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        self::assertNotFalse($process);
        $port = trim((string) fgets($pipes[1]));
        try {
            $c = new Client("https://localhost:{$port}", self::ID, self::SECRET, retries: 0);
            $trusting = new TlsOptions(caCert: $pem);
            self::assertSame([], $c->withTls($trusting)->call('GET', '/a'));
            self::assertSame([], $c->withTls(new TlsOptions(skipVerify: true))->call('GET', '/a'));
            $otherName = new Client("https://127.0.0.1:{$port}", self::ID, self::SECRET, tls: $trusting, retries: 0);
            foreach ([$c, $otherName] as $refused) {
                try {
                    $refused->call('GET', '/a');
                    self::fail('the certificate was accepted');
                } catch (NetException $e) {
                    self::assertSame(\CURLE_SSL_PEER_CERTIFICATE, $e->curlError);
                    self::assertFalse($e->sent);
                }
            }
            $bad = $c->withTls(new TlsOptions(caCert: 'nonsense'));
            self::assertStringContainsString(
                'not a PEM certificate',
                self::refusal(static fn () => $bad->call('GET', '/a'))->getMessage(),
            );
        } finally {
            proc_terminate($process, 9);
            proc_close($process);
            array_map(unlink(...), glob("{$dir}/*") ?: []);
            rmdir($dir);
        }
    }
}
