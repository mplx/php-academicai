<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Internal;

use Mplx\Academicai\Exception\ClosedException;
use Mplx\Academicai\Exception\LimitException;
use Mplx\Academicai\Exception\NetException;
use Mplx\Academicai\Exception\TimeoutException;
use Mplx\Academicai\TlsOptions;

/**
 * One HTTP exchange with a deadline over all of it and a cap on the reply, and
 * the rules of a retry.
 *
 * @internal
 */
final class Http
{
    // the first retry's wait without a retry-after, doubled each time
    private const int BACKOFF_MS = 500;
    private const int MAX_BACKOFF_MS = 8000;

    // the longest wait a retry header is read as, about 31 years
    private const int MAX_NAMED_WAIT_MS = 1_000_000_000_000;

    /**
     * Send one attempt of a request and read the reply.
     *
     * @param non-empty-string $method
     * @param non-empty-string $url
     * @param array<string, string> $headers
     * @param string|null $body null for none
     *
     * @throws NetException `sent` is false when the service cannot have acted on the request, so
     *   another attempt is safe
     */
    public static function exchange(
        string $method,
        string $url,
        #[\SensitiveParameter]
        array $headers,
        ?string $body,
        TlsOptions $tls,
        int $timeoutMs,
        int $maxBytes,
        string $what,
    ): Response {
        $lines = ['Expect:', 'Connection: close'];
        if ($body === null && \in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $lines[] = 'Content-Length: 0';
        }
        foreach ($headers as $name => $value) {
            // cURL drops a header written `Name:`, and sends `Name;` with an empty value
            $lines[] = $value === '' ? "{$name};" : "{$name}: {$value}";
        }

        $reason = '';
        $received = [];
        $content = '';
        $over = false;
        $options = [
            \CURLOPT_URL => $url,
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_HTTP_VERSION => \CURL_HTTP_VERSION_1_1,
            \CURLOPT_PROTOCOLS_STR => 'http,https',
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROXY => '',
            \CURLOPT_NOSIGNAL => true,
            \CURLOPT_FRESH_CONNECT => true,
            \CURLOPT_FORBID_REUSE => true,
            \CURLOPT_TIMEOUT_MS => $timeoutMs,
            \CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            \CURLOPT_SSL_VERIFYPEER => !$tls->skipVerify,
            \CURLOPT_SSL_VERIFYHOST => $tls->skipVerify ? 0 : 2,
            \CURLOPT_HEADERFUNCTION => static function (
                \CurlHandle $_,
                string $line,
            ) use (
                &$reason,
                &$received,
                &$over,
                $maxBytes,
            ): int {
                if (preg_match('#^HTTP/\S+ [0-9]{3} ?(.*?)\s*$#D', $line, $m) === 1) {
                    // the headers of an interim reply (100) are dropped
                    $reason = $m[1];
                    $received = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower($name)] = trim($value);
                }
                $over = $over || (float) ($received['content-length'] ?? 0) > $maxBytes;
                return $over ? 0 : \strlen($line);
            },
            \CURLOPT_WRITEFUNCTION => static function (
                \CurlHandle $_,
                string $chunk,
            ) use (
                &$content,
                &$over,
                $maxBytes,
            ): int {
                $over = \strlen($content) + \strlen($chunk) > $maxBytes;
                if ($over) {
                    return 0;
                }
                $content .= $chunk;
                return \strlen($chunk);
            },
        ];
        if ($body !== null) {
            $options[\CURLOPT_POSTFIELDS] = $body;
        }
        if ($tls->caCert !== '') {
            $options[\CURLOPT_CAINFO_BLOB] = $tls->caCert;
            // the system's directory of certificates would be trusted beside it
            $options[\CURLOPT_CAPATH] = '/dev/null';
        }

        $curl = curl_init();
        curl_setopt_array($curl, $options);
        if (curl_exec($curl) !== false) {
            return new Response(curl_getinfo($curl, \CURLINFO_RESPONSE_CODE), $reason, $received, $content);
        }

        $error = curl_errno($curl);
        $why = Text::cleaned(curl_error($curl), 300);
        $root = Text::shown((string) preg_replace('#^(https?://[^/]+).*$#Ds', '$1', $url));
        $sent = curl_getinfo($curl, \CURLINFO_REQUEST_SIZE) > 0
            && curl_getinfo($curl, \CURLINFO_SIZE_UPLOAD_T) >= \strlen($body ?? '');
        if ($over) {
            throw new LimitException("academicai: {$what}: the reply is over {$maxBytes} bytes");
        }
        if ($error === \CURLE_OPERATION_TIMEOUTED) {
            throw new TimeoutException("academicai: {$what}: no reply within {$timeoutMs} ms");
        }
        if ($error === \CURLE_SSL_CACERT_BADFILE && $tls->caCert !== '') {
            throw Text::refusal("the caCert is not a PEM certificate: {$why}");
        }
        if ($sent && \in_array($error, [\CURLE_PARTIAL_FILE, \CURLE_GOT_NOTHING], true)) {
            throw new ClosedException("academicai: {$what}: the service closed the connection: {$why}");
        }
        if ($sent && \in_array($error, [\CURLE_UNSUPPORTED_PROTOCOL, \CURLE_WEIRD_SERVER_REPLY], true)) {
            throw Text::refusal("{$what}: {$root} sent no valid reply: {$why}");
        }
        throw new NetException("academicai: {$what}: cannot reach {$root}: {$why}", $sent, $error);
    }

    /**
     * Whether a refused request is worth another attempt: a 429, or for a repeatable request a 408
     * or 5xx.
     */
    public static function retryable(int $status, bool $repeatable): bool
    {
        return $status === 429
            || ($repeatable && ($status === 408 || ($status >= 500 && $status <= 599)));
    }

    /** The wait before a retry the service named none for, in milliseconds. */
    public static function backoff(int $attempt): int
    {
        return min(self::BACKOFF_MS * 2 ** min($attempt, 10), self::MAX_BACKOFF_MS);
    }

    /**
     * The wait a response names, in milliseconds: `retry-after-ms`, else `retry-after` in seconds
     * or as an HTTP date; -1 for none or a malformed one.
     *
     * @param array<string, string> $headers
     */
    public static function namedWait(array $headers): int
    {
        $asked = self::waitOf($headers['retry-after-ms'] ?? '', 1);
        if ($asked < 0) {
            $value = $headers['retry-after'] ?? '';
            $asked = self::waitOf($value, 1000);
            if ($asked < 0) {
                $asked = self::dateWait($value);
            }
        }
        return $asked;
    }

    private static function waitOf(string $value, int $unit): int
    {
        if (preg_match('/^([0-9]+)(\.[0-9]+)?$/D', trim($value), $m) !== 1) {
            return -1;
        }
        if (\strlen(ltrim($m[1], '0')) > 13) {
            return self::MAX_NAMED_WAIT_MS;
        }
        return min((int) ((float) $m[0] * $unit), self::MAX_NAMED_WAIT_MS);
    }

    private static function dateWait(string $value): int
    {
        $format = 'D, d M Y H:i:s \G\M\T';
        $then = \DateTimeImmutable::createFromFormat('!' . $format, trim($value), new \DateTimeZone('UTC'));
        if ($then === false || $then->format($format) !== trim($value)) {
            return -1;
        }
        $wait = (int) (((float) $then->getTimestamp() - microtime(true)) * 1000);
        return max(0, min($wait, self::MAX_NAMED_WAIT_MS));
    }
}
