<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

// An HTTPS service answering `{}` to everything: `php tls-service.php PEM` prints its port.

/** @var array{string, string} $args */
$args = $_SERVER['argv'];
$context = stream_context_create(['ssl' => ['local_cert' => $args[1]]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $why, context: $context);
if ($server === false) {
    exit(1);
}
fwrite(\STDOUT, substr((string) stream_socket_get_name($server, false), strlen('127.0.0.1:')) . "\n");
while (($conn = stream_socket_accept($server, 600)) !== false) {
    if (@stream_socket_enable_crypto($conn, true, \STREAM_CRYPTO_METHOD_TLS_SERVER) === true) {
        while (($line = fgets($conn)) !== false && trim($line) !== '') {
        }
        fwrite($conn, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\n\r\n{}");
    }
    fclose($conn);
}
