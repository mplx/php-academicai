<?php

// SPDX-License-Identifier: LGPL-3.0-only
// SPDX-FileCopyrightText: Copyright (C) 2027 mplx <mplx@jennifer-lang.dev>

declare(strict_types=1);

namespace Mplx\Academicai\Tests;

use Mplx\Academicai\Client;
use Mplx\Academicai\Exception\AcademicaiException;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    // credentials for the fake: never real ones
    public const string ID = '00000000-0000-0000-0000-000000000001';
    public const string SECRET = 'test-secret-0123456789abcdefghijklmnopqrstuv';

    /** Headers asking for a retry at once. */
    protected const array NOW = ['Retry-After-Ms' => '1'];

    /** @var list<Fake> */
    private array $fakes = [];

    protected function tearDown(): void
    {
        foreach ($this->fakes as $fake) {
            $fake->stop();
        }
    }

    /**
     * @param array<string, string|array<string, mixed>> $answers
     */
    protected function fake(array $answers): Fake
    {
        return $this->fakes[] = new Fake($answers);
    }

    protected static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/fixtures/{$name}.json");
    }

    /** A client of a machine that is never reached. */
    protected static function local(): Client
    {
        return new Client('https://a.org', self::ID, self::SECRET);
    }

    /** Runs `$act` and returns the refusal it must throw. */
    protected static function refusal(\Closure $act): AcademicaiException
    {
        try {
            $act();
        } catch (AcademicaiException $e) {
            return $e;
        }
        self::fail('nothing was refused');
    }

    protected static function seconds(\Closure $act): float
    {
        $began = microtime(true);
        $act();
        return microtime(true) - $began;
    }
}
