# academicai for PHP

A PHP client for the Academic AI API, the shared LLM service of the Austrian
academic sector (each university reaches its own backend): chat with the
service's models, Tailored AIs that answer from a knowledge base of your files
(RAG), the knowledge bases themselves, the model list with its prices, and the
cost report.

```sh
composer require mplx/academicai
```

PHP 8.4 or newer with the `curl` and `mbstring` extensions; no other packages.

| Page | About |
|---|---|
| [Setting up a client](client.md) | the service's URL, the credentials, deadlines, retries |
| [Chat](chat.md) | requests, instructions, conversations, reasoning effort, JSON answers |
| [Tailored AIs and knowledge bases](rag.md) | uploading files, ingestion, citations |
| [Models and costs](costs.md) | the model list, its prices, the cost report |
| [Errors](errors.md) | what fails how |
| [Not in this version](scope.md) | what the service does not offer |
| [Cheatsheet](cheatsheet.md) | every class and method |

## A first request

```php
use Mplx\Academicai\ChatRequest;
use Mplx\Academicai\Client;

$client = new Client(
    getenv('ACADEMICAI_URL'),
    getenv('ACADEMICAI_CLIENT_ID'),
    getenv('ACADEMICAI_CLIENT_SECRET'),
);
$request = new ChatRequest('gpt-4o')->addUserText('Name three Austrian universities.');
$reply = $client->chat($request);
echo $reply->text(), "\n";
echo $reply->usage()->totalTokens, " tokens\n";
```

The other pages' snippets assume this `client`.

## The same interface elsewhere

| Language | GitHub | Package | Install |
|---|---|---|---|
| PHP (this one) | [mplx/php-academicai](https://github.com/mplx/php-academicai) | [mplx/academicai](https://packagist.org/packages/mplx/academicai) | `composer require mplx/academicai` |
| Python | [mplx/python-academicai](https://github.com/mplx/python-academicai) | [academicai](https://pypi.org/project/academicai/) | `pip install academicai` |
| Jennifer | [mplx/deck-academicai](https://github.com/mplx/deck-academicai) | [@mplx/academicai](https://registry.jennifer-lang.dev/deck/mplx/academicai) | `jvc add @mplx/academicai` |

All three have the same operations, limits, retries and error messages.

## How much of this is confirmed

The package follows the API reference, and the service's own behaviour where that
is silent: the error envelope, the roles, which model takes which parameter, the
unit of the prices. Knowledge bases, Tailored AIs and the cost report follow the
reference only.

## Trademarks

OpenAI™ is a trademark of OpenAI OpCo, LLC; Mistral™ of Mistral AI; Gemini™ of
Google LLC; Claude™ of Anthropic, PBC. Other product and company names may be
trademarks of their respective owners. They are used only to identify the models
the service offers. This is an independent project, not affiliated with,
sponsored or endorsed by the service's operators or any of them.
