# academicai for PHP

[![test](https://github.com/mplx/php-academicai/actions/workflows/test.yml/badge.svg)](https://github.com/mplx/php-academicai/actions/workflows/test.yml)
[![Documentation](https://img.shields.io/badge/docs-github%20pages-blue)](https://mplx.github.io/php-academicai/)
[![Packagist](https://img.shields.io/packagist/v/mplx/academicai)](https://packagist.org/packages/mplx/academicai)

A PHP client for the Academic AI API, the shared LLM service of the Austrian
academic sector: chat with the service's models, Tailored AIs that answer from a
knowledge base of your files (RAG), the knowledge bases themselves, the model
list with its prices, and the cost report.

**[Documentation](https://mplx.github.io/php-academicai/)**

## Install

```sh
composer require mplx/academicai
```

PHP 8.4 or newer with the `curl` and `mbstring` extensions. No other packages.

## Usage

```php
use Mplx\Academicai\ChatRequest;
use Mplx\Academicai\Client;

$client = new Client(
    getenv('ACADEMICAI_URL'),
    getenv('ACADEMICAI_CLIENT_ID'),
    getenv('ACADEMICAI_CLIENT_SECRET'),
);
$request = new ChatRequest('gpt-4o')->addUserText('Name three Austrian universities.');
echo $client->chat($request)->text();
```

You need an API client of an Academic AI service: its URL, client id and secret,
from the service's administrators. The programs in
[`examples/`](https://github.com/mplx/php-academicai/tree/main/examples) read them from
the environment variables above.

The same interface exists for [Python](https://github.com/mplx/python-academicai) and for
[Jennifer](https://github.com/mplx/deck-academicai).

## The same interface elsewhere

| Language | GitHub | Package | Install |
|---|---|---|---|
| PHP (this one) | [mplx/php-academicai](https://github.com/mplx/php-academicai) | [mplx/academicai](https://packagist.org/packages/mplx/academicai) | `composer require mplx/academicai` |
| Python | [mplx/python-academicai](https://github.com/mplx/python-academicai) | [academicai](https://pypi.org/project/academicai/) | `pip install academicai` |
| Jennifer | [mplx/deck-academicai](https://github.com/mplx/deck-academicai) | [@mplx/academicai](https://registry.jennifer-lang.dev/deck/mplx/academicai) | `jvc add @mplx/academicai` |

All three have the same operations, limits, retries and error messages.

## Development

```sh
composer install
composer check      # PSR-2 style, static analysis, tests
```

The tests run against a fake service on 127.0.0.1 and need no credentials. The
documentation in `docs/` is built with
[Grimoire](https://grimoire.jennifer-lang.dev/).

## Releasing

1. Describe the release in `CHANGELOG.md`.
2. Push the tag, `MAJOR.MINOR.PATCH` without a `v`. Packagist takes the version
   from it; `release.yml` runs the tests, creates the GitHub release and
   publishes the documentation.

Once, before the first release: submit the repository at
<https://packagist.org/packages/submit> (its GitHub hook then reports new tags),
and set Settings > Pages > Source to "GitHub Actions".

## Licence

LGPL-3.0-only, see [LICENSE](https://github.com/mplx/php-academicai/blob/main/LICENSE).
Copyright (C) 2027 mplx &lt;mplx@jennifer-lang.dev&gt;. An independent project, not
affiliated with or endorsed by the service's operators.
