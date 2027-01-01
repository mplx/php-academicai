<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// A fake Academic AI service: `php fake-service.php ANSWERS LOG` listens on a free port of
// 127.0.0.1, prints it, and serves one request after the other.
//
// ANSWERS is a JSON file of answers by `METHOD target#n` (the n-th time, from 1) or
// `METHOD target`: {status, body, headers, sleep, raw, pause, reset}. LOG gets each request as a
// line of JSON, its body in base64. A request with no answer gets a 404.

/** @var array{string, string, string} $args */
$args = $_SERVER['argv'];
[, $answersFile, $logFile] = $args;
/**
 * @var array<string, array{status?: int, body?: string, headers?: array<string, string>,
 *   sleep?: float, raw?: list<string>, pause?: float, reset?: bool}> $answers
 */
$answers = json_decode((string) file_get_contents($answersFile), true, flags: \JSON_THROW_ON_ERROR);
$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) {
    exit(1);
}
fwrite(\STDOUT, substr((string) stream_socket_get_name($server, false), strlen('127.0.0.1:')) . "\n");

$count = [];
while (($conn = stream_socket_accept($server, 600)) !== false) {
    // peeked first: closing with the request unread resets the connection
    $peeked = (string) stream_socket_recvfrom($conn, 65536, \STREAM_PEEK);
    if (preg_match('#^([A-Z]+ \S+) #', $peeked, $m) !== 1) {
        fclose($conn);
        continue;
    }
    $key = $m[1];
    $n = $count[$key] = ($count[$key] ?? 0) + 1;
    $a = $answers["{$key}#{$n}"] ?? $answers[$key]
        ?? ['status' => 404, 'body' => '{"success": false, "message": "no answer"}'];
    $reset = $a['reset'] ?? false;
    $headers = [];
    $body = '';
    if (!$reset) {
        fgets($conn);
        while (($line = trim((string) fgets($conn))) !== '') {
            [$name, $value] = explode(':', $line, 2);
            $headers[$name] = trim($value);
        }
        $length = (int) ($headers['Content-Length'] ?? 0);
        $body = $length > 0 ? (string) stream_get_contents($conn, $length) : '';
    }
    [$method, $target] = explode(' ', $key);
    $seen = ['method' => $method, 'target' => $target, 'headers' => $headers, 'body' => base64_encode($body)];
    file_put_contents($logFile, json_encode($seen, \JSON_THROW_ON_ERROR) . "\n", \FILE_APPEND);
    usleep((int) (($a['sleep'] ?? 0) * 1_000_000));
    if (!$reset) {
        $status = $a['status'] ?? 200;
        $text = $a['body'] ?? '';
        $reason = [401 => 'Unauthorized', 403 => 'Forbidden', 503 => 'Service Unavailable'][$status] ?? 'Status';
        $out = "HTTP/1.1 {$status} {$reason}\r\n";
        $all = ['Content-Type' => 'application/json', 'Content-Length' => strlen($text)] + ($a['headers'] ?? []);
        foreach ($all as $name => $value) {
            $out .= "{$name}: {$value}\r\n";
        }
        foreach ($a['raw'] ?? [$out . "\r\n" . $text] as $part) {
            if ($part !== '' && @fwrite($conn, $part) === false) {
                break; // the client has gone
            }
            usleep((int) (($a['pause'] ?? 0) * 1_000_000));
        }
    }
    fclose($conn);
}
