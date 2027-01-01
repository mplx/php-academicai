<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai;

use Mplx\Academicai\Exception\AcademicaiException;
use Mplx\Academicai\Exception\ExceptionInterface;
use Mplx\Academicai\Exception\NetException;
use Mplx\Academicai\Exception\TimeoutException;
use Mplx\Academicai\Internal\Http;
use Mplx\Academicai\Internal\Json;
use Mplx\Academicai\Internal\Response;
use Mplx\Academicai\Internal\Text;

/**
 * How to reach an Academic AI service, and who is asking.
 *
 * There is no default URL: give the service's root, which the API's paths (`/api/v1/...`) hang
 * below. The `with*` methods return a changed copy. Every method that sends a request throws an
 * `ExceptionInterface`.
 *
 *     $client = new Client(
 *         getenv('ACADEMICAI_URL'),
 *         getenv('ACADEMICAI_CLIENT_ID'),
 *         getenv('ACADEMICAI_CLIENT_SECRET'),
 *     );
 */
final readonly class Client
{
    /** The path every endpoint of this API version hangs below. */
    public const string API_PREFIX = '/api/v1';

    /** How long one attempt may take: 10 minutes, for a reasoning model's long answer. */
    public const int DEFAULT_TIMEOUT_MS = 600_000;

    /** How many times a failed attempt is retried. */
    public const int DEFAULT_RETRIES = 2;

    /** The largest reply read, in bytes: 32 MiB. */
    public const int DEFAULT_MAX_BYTES = 33_554_432;

    /** The roles a message may have: the service refuses any other, `system` included. */
    public const array ROLES = ['user', 'assistant'];

    /** The `reasoningEffort` levels the service knows; each model takes a subset. */
    public const array EFFORTS = ['none', 'minimal', 'low', 'medium', 'high', 'xhigh', 'max'];

    /** The largest file `uploadFile` sends: 50 MB, the service's limit. */
    public const int MAX_FILE_BYTES = 50_000_000;

    /** The states a knowledge base passes through. */
    public const array KNOWLEDGE_BASE_STATES = [
        'created',
        'enqueued',
        'preparing',
        'processing',
        'ready',
        'failed',
        'to_delete',
    ];

    /** The longest Tailored AI name, in characters. */
    public const int MAX_NAME_CHARS = 50;

    /** The longest Tailored AI summary, in characters. */
    public const int MAX_SUMMARY_CHARS = 100;

    /** The longest Tailored AI system prompt, in characters. */
    public const int MAX_PROMPT_CHARS = 2000;

    // a server asking to wait longer than this is not retried: the error is thrown
    private const int MAX_RETRY_WAIT_MS = 60_000;

    // http(s), a host, an optional port and plain path segments
    private const string URL_FORM = '#^(https?)://'
        . '(\[[0-9A-Fa-f:.]+\]|'
        . '[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?)*)'
        . '(?::([0-9]{1,5}))?((?:/[A-Za-z0-9._~-]+)*)$#D';

    // the headers the client sets, and those of the HTTP exchange
    private const array OWN_HEADERS = [
        'x-client-id',
        'x-client-secret',
        'content-type',
        'content-length',
        'host',
        'connection',
        'transfer-encoding',
        'expect',
    ];

    private const array LOOPBACK = ['127.0.0.1', 'localhost', '[::1]'];

    private const array FILE_TYPES = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain',
        'md' => 'text/markdown',
        'csv' => 'text/csv',
        'html' => 'text/html',
        'htm' => 'text/html',
        'json' => 'application/json',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** The service's root URL, without a trailing slash. */
    public string $baseUrl;

    /** @var array<string, string> */
    public array $headers;

    /**
     * @param string $baseUrl the service's root URL, such as `https://ai.example.org`
     * @param string $clientId the API client's id, sent as `X-Client-ID`
     * @param string $clientSecret one of the API client's secrets, sent as `X-Client-Secret`; not
     *   shown by `var_dump` and `print_r`
     * @param array<string, string> $headers more headers sent with every request
     * @param TlsOptions $tls certificate checks for an `https` URL
     * @param bool $allowPlainHttp whether plain `http` to another machine is allowed
     * @param int $timeoutMs how long one attempt may take
     * @param int $retries how many times a failed attempt is retried
     * @param int $maxBytes the largest reply read
     *
     * @throws AcademicaiException when a setting is malformed or out of range
     */
    public function __construct(
        string $baseUrl,
        public string $clientId,
        #[\SensitiveParameter]
        public string $clientSecret,
        array $headers = [],
        public TlsOptions $tls = new TlsOptions(),
        public bool $allowPlainHttp = false,
        public int $timeoutMs = self::DEFAULT_TIMEOUT_MS,
        public int $retries = self::DEFAULT_RETRIES,
        public int $maxBytes = self::DEFAULT_MAX_BYTES,
    ) {
        $this->baseUrl = self::baseOf($baseUrl);
        self::checkCredential($clientId, 'the client id');
        self::checkCredential($clientSecret, 'the client secret');
        $kept = [];
        foreach ($headers as $name => $value) {
            // PHP turns a numeric key into an int
            $name = (string) $name;
            self::checkHeader($name, $value);
            // one header per name: the same name in another case replaces it
            $kept = array_filter(
                $kept,
                static fn (string $k): bool => strcasecmp($k, $name) !== 0,
                \ARRAY_FILTER_USE_KEY,
            );
            $kept[$name] = $value;
        }
        $this->headers = $kept;
        Text::checkRange($timeoutMs, 1000, 86_400_000, 'the timeout');
        Text::checkRange($retries, 0, 10, 'the retries');
        Text::checkRange($maxBytes, 65_536, 1_073_741_824, 'the largest reply');
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'clientId' => $this->clientId,
            'clientSecret' => '***',
            'headers' => $this->headers,
            'tls' => $this->tls,
            'allowPlainHttp' => $this->allowPlainHttp,
            'timeoutMs' => $this->timeoutMs,
            'retries' => $this->retries,
            'maxBytes' => $this->maxBytes,
        ];
    }

    // --- settings

    /**
     * The client sending one more header with every request. The headers it sets itself are
     * refused, a name given again in any case replaces the earlier value, and `Accept` replaces
     * the client's own.
     */
    public function withHeader(string $name, string $value): self
    {
        self::checkHeader($name, $value);
        $headers = $this->headers;
        unset($headers[$name]);
        $headers[$name] = $value;
        return $this->with(headers: $headers);
    }

    /**
     * The client allowed to use plain `http` to another machine. The secret and every prompt then
     * cross the network in clear.
     */
    public function withPlainHttp(): self
    {
        return $this->with(allowPlainHttp: true);
    }

    /** The client with other certificate checks for `https`. */
    public function withTls(TlsOptions $tls): self
    {
        return $this->with(tls: $tls);
    }

    /** The client with another deadline for each attempt, 1000 to 86400000 milliseconds. */
    public function withTimeout(int $ms): self
    {
        return $this->with(timeoutMs: $ms);
    }

    /**
     * The client retrying a failed attempt another number of times, 0 to 10.
     *
     * `GET`, `PUT` and `DELETE` are retried on 408, 429 and 5xx; a `POST` or `PATCH` only on 429,
     * since a 5xx may come after the service carried it out. Either is retried on a network
     * failure before the request was sent.
     */
    public function withRetries(int $n): self
    {
        return $this->with(retries: $n);
    }

    /** The client with another cap on replies, 65536 to 1073741824 bytes. */
    public function withMaxBytes(int $most): self
    {
        return $this->with(maxBytes: $most);
    }

    // --- models, chat and the rest of the API

    /**
     * The models the service offers this client, in the service's order.
     *
     * @return list<Model>
     *
     * @throws ExceptionInterface
     */
    public function models(): array
    {
        $what = 'models';
        $data = Json::dataOf($this->send('GET', '/llm/models', null, '', $what), $what);
        $out = [];
        foreach (Json::listAt($data, '', $what) as $i => $model) {
            $out[] = self::modelOf($model, "/{$i}", $what);
        }
        return $out;
    }

    /**
     * Send a chat request and return the answer.
     *
     * A chat is billed, so it is retried only on 429 or a network failure before the request was
     * sent.
     *
     * @throws AcademicaiException when the request is malformed, the service refuses it, or the
     *   reply holds no answer
     * @throws ExceptionInterface
     */
    public function chat(ChatRequest $request): Reply
    {
        $body = $request->toWire();
        $what = 'chat ' . Text::shown($body['model']);
        $data = Json::dataOf($this->sendJson('POST', '/llm/chat', $body, $what), $what);
        if (!$data instanceof \stdClass) {
            throw Text::refusal("{$what}: the reply's data is not an object");
        }
        Json::textAt($data, '/content', $what);
        return new Reply($data);
    }

    /**
     * Any other request below `/api/v1`, such as an endpoint this package does not cover yet.
     *
     * @param string $method `GET`, `POST`, `PUT`, `PATCH` or `DELETE`
     * @param string $path the path below `/api/v1`, starting with `/`, with an optional query
     * @param array<array-key, mixed>|object|null $body the JSON body, null for none; an empty
     *   array is sent as `[]`, a `new \stdClass()` as `{}`
     *
     * @return mixed the whole reply decoded, its objects as arrays, envelope included; null when it
     *   has no body
     *
     * @throws ExceptionInterface
     */
    public function call(string $method, string $path, array|object|null $body = null): mixed
    {
        if (!\in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw Text::refusal(
                'call: the method is GET, POST, PUT, PATCH or DELETE, got ' . Text::shown($method),
            );
        }
        $bad = '#(?:^|/)(?:\.|%2[eE]){1,2}(?:/|$|\?)|[\x00-\x20\x7f\#\\\\]#D';
        if (!str_starts_with($path, '/') || str_starts_with($path, '//') || preg_match($bad, $path) === 1) {
            throw Text::refusal(
                'call: the path starts with one /, without . or .. segments (also as %2e), '
                . 'spaces, control characters, # or \\, got ' . Text::shown($path),
            );
        }
        if (!mb_check_encoding($path, 'ASCII')) {
            throw Text::refusal('call: the path is percent-encoded ASCII, got ' . Text::shown($path));
        }
        $what = "call {$method} " . Text::shown($path);
        $reply = $body === null
            ? $this->send($method, $path, null, '', $what)
            : $this->sendJson($method, $path, $body, $what);
        return Json::toArrays($reply);
    }

    // --- knowledge bases

    /**
     * The client's knowledge bases with their files, those marked for deletion left out.
     *
     * @return list<KnowledgeBase>
     *
     * @throws ExceptionInterface
     */
    public function knowledgeBases(): array
    {
        $what = 'knowledgeBases';
        $data = Json::dataOf($this->send('GET', '/knowledge-base/', null, '', $what), $what);
        $out = [];
        foreach (Json::listAt($data, '', $what) as $i => $kb) {
            $out[] = self::knowledgeBaseOf($kb, "/{$i}", $what);
        }
        return $out;
    }

    /**
     * Create an empty knowledge base. Upload files to it, then `ingest` it.
     *
     * @param string $name its name, 3 to 50 characters
     *
     * @throws ExceptionInterface
     */
    public function createKnowledgeBase(string $name): KnowledgeBase
    {
        $what = 'createKnowledgeBase';
        Text::checkUnicode($name, "{$what}: the name");
        $chars = mb_strlen($name, 'UTF-8');
        if ($chars < 3 || $chars > 50) {
            throw Text::refusal("{$what}: a name is 3 to 50 characters, got {$chars}");
        }
        if (Text::isBlank($name)) {
            throw Text::refusal("{$what}: the name is blank");
        }
        $reply = $this->sendJson('POST', '/knowledge-base/', ['name' => $name], $what);
        return self::knowledgeBaseOf(Json::dataOf($reply, $what), '', $what);
    }

    /**
     * One knowledge base with its files.
     *
     * @throws ExceptionInterface
     */
    public function knowledgeBase(string $id): KnowledgeBase
    {
        $path = '/knowledge-base/' . Text::idOf($id, 'a knowledge base id');
        $what = 'knowledgeBase ' . Text::shown($id);
        $reply = $this->send('GET', $path, null, '', $what);
        return self::knowledgeBaseOf(Json::dataOf($reply, $what), '', $what);
    }

    /**
     * Upload a file to a knowledge base. It is not searchable until the next `ingest`.
     *
     * @param string $fileName the file's name, without a directory: 1 to 255 characters. Its
     *   extension gives the `Content-Type`
     * @param string $data its content, at most `MAX_FILE_BYTES`
     *
     * @return Document the new document: its `id` and `name`, the rest unset
     *
     * @throws ExceptionInterface
     */
    public function uploadFile(string $knowledgeBaseId, string $fileName, string $data): Document
    {
        $path = '/knowledge-base/' . Text::idOf($knowledgeBaseId, 'a knowledge base id') . '/files';
        if (!mb_check_encoding($fileName, 'UTF-8') || Text::isBlank($fileName)
            || mb_strlen($fileName, 'UTF-8') > 255
            || preg_match('#[\x00-\x1f\x7f/\\\\"]#', $fileName) === 1) {
            throw Text::refusal(
                'uploadFile: a file name is 1 to 255 characters without a directory, '
                . 'quotes or control characters, got ' . Text::shown($fileName),
            );
        }
        if ($data === '') {
            throw Text::refusal('uploadFile: ' . Text::shown($fileName) . ' is empty');
        }
        $size = \strlen($data);
        if ($size > self::MAX_FILE_BYTES) {
            throw Text::refusal(
                'uploadFile: ' . Text::shown($fileName) . " is {$size} bytes, over the service's limit of "
                . self::MAX_FILE_BYTES,
            );
        }
        $extension = strtolower(pathinfo($fileName, \PATHINFO_EXTENSION));
        $type = self::FILE_TYPES[$extension] ?? 'application/octet-stream';
        $boundary = 'academicai-' . bin2hex(random_bytes(24));
        $body = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$fileName}\"\r\n"
            . "Content-Type: {$type}\r\n\r\n{$data}\r\n--{$boundary}--\r\n";
        $what = 'uploadFile ' . Text::shown($fileName);
        $reply = $this->send('POST', $path, $body, "multipart/form-data; boundary={$boundary}", $what);
        return self::documentOf(Json::dataOf($reply, $what), '', $what);
    }

    /**
     * Delete a file from a knowledge base. It stays searchable, and can be cited, until the next
     * `ingest`.
     *
     * @throws ExceptionInterface
     */
    public function deleteFile(string $knowledgeBaseId, string $documentId): void
    {
        $path = '/knowledge-base/' . Text::idOf($knowledgeBaseId, 'a knowledge base id')
            . '/files/' . Text::idOf($documentId, 'a document id');
        $this->send('DELETE', $path, null, '', 'deleteFile ' . Text::shown($documentId));
    }

    /**
     * Start indexing a knowledge base's new files and dropping its deleted ones, in the
     * background: follow it with `ingestStatus` or `waitIngest`.
     *
     * @throws ExceptionInterface
     */
    public function ingest(string $knowledgeBaseId): void
    {
        $path = '/knowledge-base/' . Text::idOf($knowledgeBaseId, 'a knowledge base id') . '/ingest';
        $this->send('POST', $path, null, '', 'ingest ' . Text::shown($knowledgeBaseId));
    }

    /**
     * Where a knowledge base's ingestion stands.
     *
     * @throws ExceptionInterface
     */
    public function ingestStatus(string $knowledgeBaseId): IngestStatus
    {
        return $this->pollIngest($knowledgeBaseId, $this->timeoutMs, $this->retries);
    }

    /**
     * Poll a knowledge base until its ingestion has ended.
     *
     * The wait keeps to `$timeoutMs`: a poll is not retried and gets only the time left, and one
     * the service answers with 408, 429 or 5xx, or that runs out of time, counts as not ended yet.
     *
     * @param int $pollMs the wait between polls, 1000 to 3600000 milliseconds
     * @param int $timeoutMs how long to wait in all, 1000 to 86400000 milliseconds
     *
     * @return IngestStatus the last status, its state `ready` or `failed`
     *
     * @throws AcademicaiException when a poll is refused otherwise, or the knowledge base is marked
     *   for deletion
     * @throws TimeoutException when the ingestion has not ended in time
     * @throws ExceptionInterface
     */
    public function waitIngest(string $knowledgeBaseId, int $pollMs, int $timeoutMs): IngestStatus
    {
        Text::checkRange($pollMs, 1000, 3_600_000, 'the poll interval');
        Text::checkRange($timeoutMs, 1000, 86_400_000, 'the timeout');
        $id = Text::shown(Text::idOf($knowledgeBaseId, 'a knowledge base id'));
        $end = hrtime(true) + $timeoutMs * 1_000_000;
        $left = static fn (): int => intdiv($end - hrtime(true), 1_000_000);
        $state = 'not polled';
        while (($ms = $left()) > 0) {
            try {
                $status = $this->pollIngest($knowledgeBaseId, min($this->timeoutMs, $ms), 0);
                if ($status->state === 'ready' || $status->state === 'failed') {
                    return $status;
                }
                if ($status->state === 'to_delete') {
                    throw Text::refusal("waitIngest: knowledge base {$id} is marked for deletion");
                }
                $state = $status->state;
            } catch (TimeoutException) {
                // not ended yet
            } catch (AcademicaiException $e) {
                if (!Http::retryable($e->status, true)) {
                    throw $e;
                }
            }
            self::sleepMs(max(0, min($pollMs, $left())));
        }
        throw new TimeoutException(
            "academicai: waitIngest: {$id} still " . Text::cleaned($state, 100) . " after {$timeoutMs} ms",
        );
    }

    /**
     * Delete a knowledge base with all its files. The service removes it in the background; it
     * cannot be undone.
     *
     * @throws ExceptionInterface
     */
    public function deleteKnowledgeBase(string $id): void
    {
        $path = '/knowledge-base/' . Text::idOf($id, 'a knowledge base id');
        $this->send('DELETE', $path, null, '', 'deleteKnowledgeBase ' . Text::shown($id));
    }

    // --- Tailored AIs

    /**
     * The client's Tailored AIs.
     *
     * @return list<TailoredAi>
     *
     * @throws ExceptionInterface
     */
    public function tailoredAis(): array
    {
        $what = 'tailoredAis';
        $data = Json::dataOf($this->send('GET', '/tailored-ai/', null, '', $what), $what);
        $out = [];
        foreach (Json::listAt($data, '', $what) as $i => $ai) {
            $out[] = self::tailoredAiOf($ai, "/{$i}", $what);
        }
        return $out;
    }

    /**
     * Create a Tailored AI. Connect a ready knowledge base with `connectKnowledgeBase`; chat with
     * it through `ChatRequest::withTailoredAi`.
     *
     * @param string $name its name, at most `MAX_NAME_CHARS` characters
     * @param string $summary what it is for, at most `MAX_SUMMARY_CHARS` characters
     * @param string $systemPrompt its instructions, at most `MAX_PROMPT_CHARS` characters
     *
     * @throws ExceptionInterface
     */
    public function createTailoredAi(string $name, string $summary, string $systemPrompt): TailoredAi
    {
        $what = 'createTailoredAi';
        Text::checkField($name, self::MAX_NAME_CHARS, "{$what}: the name");
        Text::checkField($summary, self::MAX_SUMMARY_CHARS, "{$what}: the summary");
        Text::checkField($systemPrompt, self::MAX_PROMPT_CHARS, "{$what}: the system prompt");
        $body = ['name' => $name, 'summary' => $summary, 'systemPrompt' => $systemPrompt];
        $reply = $this->sendJson('POST', '/tailored-ai/', $body, $what);
        return self::tailoredAiOf(Json::dataOf($reply, $what), '', $what);
    }

    /**
     * One Tailored AI.
     *
     * @throws ExceptionInterface
     */
    public function tailoredAi(string $id): TailoredAi
    {
        $path = '/tailored-ai/' . Text::idOf($id, 'a Tailored AI id');
        $what = 'tailoredAi ' . Text::shown($id);
        return self::tailoredAiOf(Json::dataOf($this->send('GET', $path, null, '', $what), $what), '', $what);
    }

    /**
     * Change the fields of a Tailored AI that are not '' in `$change`, and return it as it is now.
     *
     * @throws ExceptionInterface
     */
    public function updateTailoredAi(string $id, TailoredAiChange $change): TailoredAi
    {
        $path = '/tailored-ai/' . Text::idOf($id, 'a Tailored AI id');
        $body = [];
        foreach ([
            ['name', $change->name, self::MAX_NAME_CHARS, 'the name'],
            ['summary', $change->summary, self::MAX_SUMMARY_CHARS, 'the summary'],
            ['systemPrompt', $change->systemPrompt, self::MAX_PROMPT_CHARS, 'the system prompt'],
        ] as [$key, $value, $most, $field]) {
            if ($value !== '') {
                Text::checkField($value, $most, "updateTailoredAi: {$field}");
                $body[$key] = $value;
            }
        }
        if ($body === []) {
            throw Text::refusal('updateTailoredAi: the change sets no field');
        }
        $what = 'updateTailoredAi ' . Text::shown($id);
        return self::tailoredAiOf(Json::dataOf($this->sendJson('PUT', $path, $body, $what), $what), '', $what);
    }

    /**
     * Delete a Tailored AI for good. Its knowledge base stays.
     *
     * @throws ExceptionInterface
     */
    public function deleteTailoredAi(string $id): void
    {
        $path = '/tailored-ai/' . Text::idOf($id, 'a Tailored AI id');
        $this->send('DELETE', $path, null, '', 'deleteTailoredAi ' . Text::shown($id));
    }

    /**
     * Set the knowledge base a Tailored AI answers from, replacing the one it had. It must be
     * `ready`: one still ingesting makes its chats fail.
     *
     * @throws ExceptionInterface
     */
    public function connectKnowledgeBase(string $tailoredAiId, string $knowledgeBaseId): void
    {
        $path = '/tailored-ai/' . Text::idOf($tailoredAiId, 'a Tailored AI id') . '/knowledge-base';
        $body = ['knowledgeBaseId' => Text::idOf($knowledgeBaseId, 'a knowledge base id')];
        $this->sendJson('POST', $path, $body, 'connectKnowledgeBase ' . Text::shown($tailoredAiId));
    }

    /**
     * Take a Tailored AI's knowledge base away. Its system prompt still applies.
     *
     * @throws ExceptionInterface
     */
    public function disconnectKnowledgeBase(string $tailoredAiId): void
    {
        $path = '/tailored-ai/' . Text::idOf($tailoredAiId, 'a Tailored AI id') . '/knowledge-base';
        $what = 'disconnectKnowledgeBase ' . Text::shown($tailoredAiId);
        $this->sendJson('POST', $path, ['knowledgeBaseId' => null], $what);
    }

    // --- costs

    /**
     * The costs of the users and API clients the client may see. Needs the
     * `ACCESS_API_MONITOR_CREDIT` permission, which only administrators' API clients have.
     *
     * @param string $fromDate the first day, `yyyy-mm-dd`; '' for all history
     * @param string $toDate the last day, included whole; '' for today
     *
     * @throws ExceptionInterface
     */
    public function costs(string $fromDate = '', string $toDate = ''): CostReport
    {
        $what = 'costs';
        self::checkDate($fromDate, 'fromDate');
        self::checkDate($toDate, 'toDate');
        if ($fromDate !== '' && $toDate !== '' && strcmp($toDate, $fromDate) < 0) {
            throw Text::refusal("costs: toDate {$toDate} is before fromDate {$fromDate}");
        }
        $query = http_build_query(array_filter(
            ['fromDate' => $fromDate, 'toDate' => $toDate],
            static fn (string $day): bool => $day !== '',
        ));
        $reply = $this->send('GET', '/cost' . ($query === '' ? '' : "?{$query}"), null, '', $what);
        // the reference shows the report at the top level; every other reply
        // wraps its data in `data`, so either is read
        $data = Json::at($reply, '/data');
        $report = $data instanceof \stdClass ? $data : $reply;
        $entries = [];
        foreach (Json::listAt($report, '/costs', $what) as $i => $e) {
            if (!$e instanceof \stdClass) {
                throw Text::refusal("{$what}: the reply's cost entry {$i} is not an object");
            }
            $entries[] = new CostEntry(
                id: Json::textAt($e, '/id', $what),
                name: Json::textAt($e, '/name', $what),
                email: Json::textAt($e, '/email', $what),
                freeCredit: Json::floatAt($e, '/freeCredit', $what),
                totalCost: Json::floatAt($e, '/totalCost', $what),
                clientType: Json::textAt($e, '/clientType', $what),
            );
        }
        return new CostReport(
            entries: $entries,
            totalClients: Json::intAt($report, '/totalClients', $what),
            totalCost: Json::floatAt($report, '/totalCost', $what),
        );
    }

    // --- sending

    /**
     * @param array<string, string>|null $headers
     */
    private function with(
        ?array $headers = null,
        ?TlsOptions $tls = null,
        ?bool $allowPlainHttp = null,
        ?int $timeoutMs = null,
        ?int $retries = null,
        ?int $maxBytes = null,
    ): self {
        return new self(
            $this->baseUrl,
            $this->clientId,
            $this->clientSecret,
            $headers ?? $this->headers,
            $tls ?? $this->tls,
            $allowPlainHttp ?? $this->allowPlainHttp,
            $timeoutMs ?? $this->timeoutMs,
            $retries ?? $this->retries,
            $maxBytes ?? $this->maxBytes,
        );
    }

    private function pollIngest(string $knowledgeBaseId, int $timeoutMs, int $retries): IngestStatus
    {
        $path = '/knowledge-base/' . Text::idOf($knowledgeBaseId, 'a knowledge base id') . '/status';
        $what = 'ingestStatus ' . Text::shown($knowledgeBaseId);
        $data = Json::dataOf($this->send('GET', $path, null, '', $what, $timeoutMs, $retries), $what);
        if (!$data instanceof \stdClass) {
            throw Text::refusal("{$what}: the reply's data is not an object");
        }
        $state = Json::textAt($data, '/state', $what);
        if ($state === '') {
            throw Text::refusal("{$what}: the reply has no state");
        }
        $errors = [];
        foreach (Json::optionalListAt($data, '/errors', $what) as $e) {
            $errors[] = new IngestError(
                documentId: Json::textAt($e, '/documentId', $what),
                knowledgeBaseId: Json::textAt($e, '/knowledgeBaseId', $what),
                errorMessage: Json::textAt($e, '/errorMessage', $what),
            );
        }
        return new IngestStatus(
            id: Json::textAt($data, '/id', $what),
            name: Json::textAt($data, '/name', $what),
            state: $state,
            progress: Json::isUnset($data, '/progress') ? -1.0 : Json::floatAt($data, '/progress', $what),
            errors: $errors,
        );
    }

    /**
     * @param non-empty-string $method
     */
    private function sendJson(string $method, string $path, mixed $body, string $what): mixed
    {
        return $this->send($method, $path, Json::encode($body, $what), 'application/json', $what);
    }

    /**
     * Send a request below `/api/v1`, retry a failed attempt, and decode the reply. A failure after
     * the request was sent is never retried.
     *
     * @param non-empty-string $method
     */
    private function send(
        string $method,
        string $path,
        ?string $body,
        string $contentType,
        string $what,
        ?int $timeoutMs = null,
        ?int $retries = null,
    ): mixed {
        $this->checkScheme();
        $full = self::API_PREFIX . $path;
        $headers = $this->requestHeaders($contentType);
        $most = $retries ?? $this->retries;
        $repeatable = \in_array($method, ['GET', 'PUT', 'DELETE'], true);
        for ($attempt = 0; true; ++$attempt) {
            try {
                $r = Http::exchange(
                    $method,
                    $this->baseUrl . $full,
                    $headers,
                    $body,
                    $this->tls,
                    $timeoutMs ?? $this->timeoutMs,
                    $this->maxBytes,
                    $what,
                );
            } catch (NetException $e) {
                if ($e->sent || $attempt >= $most) {
                    throw $e;
                }
                self::sleepMs(Http::backoff($attempt));
                continue;
            }
            if ($r->status >= 200 && $r->status <= 299) {
                return self::replyOf($r, $what, $full, $this->clientSecret);
            }
            $wait = Http::namedWait($r->headers);
            if ($wait < 0) {
                $wait = Http::backoff($attempt);
            }
            if ($attempt >= $most || !Http::retryable($r->status, $repeatable)
                || $wait > self::MAX_RETRY_WAIT_MS) {
                throw self::errorOf($r, $what, $full, $this->clientSecret);
            }
            self::sleepMs($wait);
        }
    }

    private function checkScheme(): void
    {
        $host = strtolower((string) preg_replace('#^http://(\[[^]]*\]|[^:/]*).*$#Ds', '$1', $this->baseUrl));
        if (str_starts_with($this->baseUrl, 'http://') && !$this->allowPlainHttp
            && !\in_array($host, self::LOOPBACK, true)) {
            throw Text::refusal(
                'plain http to ' . Text::shown($host) . ' would send the secret and the prompts in clear: '
                . 'use https, or withPlainHttp',
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function requestHeaders(string $contentType): array
    {
        $headers = $this->headers;
        if (!\in_array('accept', array_map(strtolower(...), array_keys($headers)), true)) {
            $headers['Accept'] = 'application/json';
        }
        $headers['X-Client-ID'] = $this->clientId;
        $headers['X-Client-Secret'] = $this->clientSecret;
        if ($contentType !== '') {
            $headers['Content-Type'] = $contentType;
        }
        return $headers;
    }

    private static function sleepMs(int $ms): void
    {
        usleep($ms * 1000);
    }

    // --- checks of the arguments

    /** A base URL without trailing slashes. */
    private static function baseOf(string $url): string
    {
        $base = rtrim($url, '/');
        if (preg_match(self::URL_FORM, $base, $m, \PREG_UNMATCHED_AS_NULL) !== 1
            || preg_match('#/\.+(?:/|$)#D', $m[4]) === 1
            || ($m[3] !== null && ((int) $m[3] < 1 || (int) $m[3] > 65535))) {
            throw Text::refusal(
                'a base URL is http(s)://host[:port][/path], port 1 to 65535, the path plain segments, got '
                . Text::shown($url),
            );
        }
        if (preg_match('#/api/v[0-9]+$#D', $m[4]) === 1) {
            throw Text::refusal(
                "a base URL is the service's root, without /api/v1: got " . Text::shown($url),
            );
        }
        return $base;
    }

    private static function checkHeaderValue(#[\SensitiveParameter] string $value, string $what): void
    {
        // the value is not shown, it may be the secret
        Text::checkUnicode($value, $what);
        if (mb_strlen($value, 'UTF-8') > 4096 || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            throw Text::refusal("{$what} holds a control character or is over 4096 characters");
        }
    }

    private static function checkCredential(#[\SensitiveParameter] string $value, string $what): void
    {
        Text::checkUnicode($value, $what);
        if (Text::isBlank($value)) {
            throw Text::refusal("{$what} is blank");
        }
        if ($value !== mb_trim($value, encoding: 'UTF-8')) {
            throw Text::refusal("{$what} starts or ends with white space");
        }
        self::checkHeaderValue($value, $what);
    }

    private static function checkHeader(string $name, string $value): void
    {
        if (preg_match('/^[A-Za-z0-9!#$%&*+.^_`|~-]{1,64}$/D', $name) !== 1) {
            throw Text::refusal('a header name is 1 to 64 token characters, got ' . Text::shown($name));
        }
        if (\in_array(strtolower($name), self::OWN_HEADERS, true)) {
            throw Text::refusal('the client sets ' . Text::shown($name) . ' itself');
        }
        self::checkHeaderValue($value, 'the header ' . Text::shown($name));
    }

    private static function checkDate(string $value, string $what): void
    {
        if ($value === '' || (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
            return;
        }
        throw Text::refusal("costs: {$what} is a yyyy-mm-dd date, got " . Text::shown($value));
    }

    // --- reading the replies

    /**
     * A 2xx reply decoded; one whose envelope says `"success": false` is an error all the same.
     */
    private static function replyOf(
        Response $r,
        string $what,
        string $path,
        #[\SensitiveParameter]
        string $secret,
    ): mixed {
        if (!mb_check_encoding($r->body, 'UTF-8')) {
            throw Text::refusal("{$what}: the reply is not UTF-8");
        }
        if (Text::isBlank($r->body)) {
            return null;
        }
        try {
            $value = Json::decode($r->body);
        } catch (\JsonException) {
            throw Text::refusal(
                "{$what}: the reply is not JSON: " . Text::shown(Text::unsecret($r->body, $secret)),
            );
        }
        if (Json::at($value, '/success') === false) {
            throw self::errorOf($r, $what, $path, $secret);
        }
        return $value;
    }

    /**
     * The error a refused request carries. The API documents no error body, so the text is looked
     * for where such bodies usually put it; an HTML page gives only the status text.
     */
    private static function errorOf(
        Response $r,
        string $what,
        string $path,
        #[\SensitiveParameter]
        string $secret,
    ): AcademicaiException {
        $why = $r->reason;
        $code = '';
        $text = mb_check_encoding($r->body, 'UTF-8')
            ? Text::unsecret(mb_trim($r->body, encoding: 'UTF-8'), $secret)
            : '';
        if (str_starts_with($text, '{')) {
            try {
                $value = Json::decode($text);
                $said = self::errorText($value);
                $why = $said === '' ? $why : $said;
                $code = self::errorCode($value);
            } catch (\JsonException) {
                $why .= ": {$text}";
            }
        } elseif ($text !== '' && !str_starts_with($text, '<')) {
            $why = $text;
        }
        // masked again after decoding: an echo of the secret with JSON escapes
        // does not match the raw text
        $why = Text::unsecret($why, $secret);
        $code = Text::unsecret($code, $secret);
        $detail = "HTTP {$r->status}" . ($code === '' ? '' : ", code {$code}");
        return new AcademicaiException(
            "academicai: {$what}: " . Text::cleaned($why, 500) . " ({$detail})",
            $r->status,
            $code,
            $path,
            max(0, Http::namedWait($r->headers)),
        );
    }

    /** The explanation in a JSON error body, '' when it has none. */
    private static function errorText(mixed $value): string
    {
        foreach (['/error', '/error/message', '/detail'] as $pointer) {
            $found = Json::at($value, $pointer);
            if (\is_string($found)) {
                return $found;
            }
        }
        $detail = Json::at($value, '/detail');
        if (\is_array($detail)) {
            $said = array_map(static fn (mixed $d): mixed => Json::at($d, '/msg'), $detail);
            return implode('; ', \array_slice(array_filter($said, is_string(...)), 0, 10));
        }
        $message = Json::at($value, '/message');
        return \is_string($message) ? $message : '';
    }

    /** The code in a JSON error body, '' when it has none. */
    private static function errorCode(mixed $value): string
    {
        foreach (['/meta/error/internalErrorCode', '/code', '/errorCode', '/error/code'] as $pointer) {
            $found = Json::at($value, $pointer);
            if (\is_int($found) || (\is_string($found) && $found !== '')) {
                return Text::cleaned((string) $found, 100);
            }
        }
        return '';
    }

    private static function modelOf(mixed $m, string $where, string $what): Model
    {
        $costs = [];
        $lowest = [];
        foreach (Json::optionalListAt($m, '/costs', $what) as $k => $c) {
            $type = Json::textAt($c, '/costType', $what);
            if ($type === '') {
                throw Text::refusal(
                    "{$what}: the reply's cost at " . Text::shown("{$where}/costs/{$k}") . ' has no costType',
                );
            }
            $cost = Json::floatAt($c, '/cost', $what);
            $costs[] = new ModelCost($type, $cost);
            $lowest[$type] = min($lowest[$type] ?? $cost, $cost);
        }
        $id = Json::textAt($m, '/modelName', $what);
        if ($id === '') {
            throw Text::refusal("{$what}: the reply's model at " . Text::shown($where) . ' has no modelName');
        }
        return new Model(
            id: $id,
            contextWindow: Json::intAt($m, '/contextWindow', $what),
            outputTokenLimit: Json::intAt($m, '/outputTokenLimit', $what),
            inputCost: $lowest['input_tokens'] ?? 0.0,
            outputCost: $lowest['output_tokens'] ?? 0.0,
            costs: $costs,
        );
    }

    private static function documentOf(mixed $d, string $where, string $what): Document
    {
        Json::checkMap($d, $where, $what);
        $id = Json::textAt($d, '/id', $what);
        if ($id === '') {
            throw Text::refusal("{$what}: the reply's document at " . Text::shown($where) . ' has no id');
        }
        return new Document(
            id: $id,
            name: Json::textAt($d, '/name', $what),
            sizeBytes: Json::intAt($d, '/sizeBytes', $what),
            pageCount: Json::intAt($d, '/pageCount', $what),
            lastUpdated: Json::floatAt($d, '/lastUpdated', $what),
            indexed: Json::boolAt($d, '/indexed', $what),
        );
    }

    private static function knowledgeBaseOf(mixed $kb, string $where, string $what): KnowledgeBase
    {
        Json::checkMap($kb, $where, $what);
        $id = Json::textAt($kb, '/id', $what);
        if ($id === '') {
            throw Text::refusal("{$what}: the reply's knowledge base at " . Text::shown($where) . ' has no id');
        }
        $documents = [];
        foreach (Json::optionalListAt($kb, '/documents', $what) as $i => $d) {
            $documents[] = self::documentOf($d, "{$where}/documents/{$i}", $what);
        }
        return new KnowledgeBase(
            id: $id,
            name: Json::textAt($kb, '/name', $what),
            state: Json::textAt($kb, '/state', $what),
            documents: $documents,
        );
    }

    private static function tailoredAiOf(mixed $ai, string $where, string $what): TailoredAi
    {
        Json::checkMap($ai, $where, $what);
        $id = Json::textAt($ai, '/id', $what);
        if ($id === '') {
            throw Text::refusal("{$what}: the reply's Tailored AI at " . Text::shown($where) . ' has no id');
        }
        $ids = [];
        foreach (Json::optionalListAt($ai, '/knowledgeBases', $what) as $i => $kb) {
            // the reference shows only an empty list: an id, or an object with one
            $kbId = Json::textAt($kb, $kb instanceof \stdClass ? '/id' : '', $what);
            if ($kbId === '') {
                throw Text::refusal(
                    "{$what}: the reply's knowledge base at " . Text::shown("{$where}/knowledgeBases/{$i}")
                    . ' has no id',
                );
            }
            $ids[] = $kbId;
        }
        return new TailoredAi(
            id: $id,
            name: Json::textAt($ai, '/name', $what),
            summary: Json::textAt($ai, '/summary', $what),
            systemPrompt: Json::textAt($ai, '/systemPrompt', $what),
            knowledgeBaseIds: $ids,
            createdAt: Json::floatAt($ai, '/createdAt', $what),
            updatedAt: Json::floatAt($ai, '/updatedAt', $what),
        );
    }
}
