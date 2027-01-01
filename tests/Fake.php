<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

use Mplx\Academicai\Client;

/**
 * A running `fake-service.php`.
 */
final class Fake
{
    public readonly string $url;

    /** @var resource */
    private $process;

    private readonly string $answers;

    private readonly string $log;

    /**
     * @param array<string, string|array<string, mixed>> $answers a string is the body of a 200
     */
    public function __construct(array $answers)
    {
        $all = array_map(static fn (mixed $a): mixed => \is_string($a) ? ['body' => $a] : $a, $answers);
        $this->answers = (string) tempnam(sys_get_temp_dir(), 'fake');
        $this->log = (string) tempnam(sys_get_temp_dir(), 'fake');
        file_put_contents($this->answers, json_encode($all, \JSON_THROW_ON_ERROR));
        $command = [\PHP_BINARY, __DIR__ . '/fake-service.php', $this->answers, $this->log];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('cannot start the fake service');
        }
        $this->process = $process;
        $this->url = 'http://127.0.0.1:' . trim((string) fgets($pipes[1]));
    }

    public function client(): Client
    {
        return new Client($this->url, TestCase::ID, TestCase::SECRET);
    }

    /**
     * @return list<Seen>
     */
    public function seen(): array
    {
        $seen = [];
        foreach (file($this->log, \FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            /** @var array{method: string, target: string, headers: array<string, string>, body: string} $r */
            $r = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
            $seen[] = new Seen($r['method'], $r['target'], $r['headers'], (string) base64_decode($r['body'], true));
        }
        return $seen;
    }

    public function stop(): void
    {
        proc_terminate($this->process, 9);
        proc_close($this->process);
        unlink($this->answers);
        unlink($this->log);
    }
}
