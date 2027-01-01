# Chat

A `ChatRequest` holds the request in the API's own camelCase fields. Its methods
return a changed copy, so a request can be kept as a template. A field without a
method of its own is set with `withField`.

```php
$request = new ChatRequest('gpt-4o')
    ->withSystem('Answer in one sentence.')
    ->addUserText('What is retrieval-augmented generation?')
    ->withField('maxTokens', 300);
$reply = $client->chat($request);
echo $reply->text(), "\n";
```

| `Reply` | Returns |
|---|---|
| `text()` | the answer |
| `finishReason()` | `stop`, or `length` / `MAX_TOKENS` when the model ran out of tokens |
| `usage()` | `Usage`: `inputTokens`, `outputTokens`, `totalTokens` |
| `warning()` | a warning the service attached, `''` for none |
| `citations()` | the knowledge-base passages used (see [Tailored AIs](rag.md)) |
| `parsed()` | the answer of a JSON request, decoded |
| `toArray()` | the reply's `data` as the service sent it |

## Instructions

The service has no system role: it refuses a `system` message and takes `user`
and `assistant` messages only. `withSystem` keeps the instructions apart in the
request (its `system` field, which is never sent), and `chat` puts them before
the first user message's text, a blank line between. When the conversation does
not start with a user message, they go out as a user message of their own. Called
again, it replaces the text; `''` removes it.

A Tailored AI's system prompt is kept on the service and applied to every chat
that names it (`withTailoredAi`); `withSystem` comes on top of it.

## Conversations

The service keeps no history: every request carries the whole conversation. Add
the answer and the next question, then send the request again.

```php
$request = $request->addReply($reply)->addUserText('And in German?');
$reply = $client->chat($request);
```

Keeping the users' conversations apart is the program's job. Messages are plain
text; `chat` refuses content parts such as images, as the service does.

To store a conversation, encode the request and restore it with `fromArray`:

```php
file_put_contents('chat.json', json_encode($request));
$request = ChatRequest::fromArray(json_decode(file_get_contents('chat.json'), true));
```

## Reasoning effort

`withEffort` sets `reasoningEffort`, one of
`Client::EFFORTS`.
Each model takes a subset, and some none; the service refuses the rest with a 400.

A reasoning model's hidden reasoning counts against `maxTokens`: a small cap
starves it, and the service answers with a 500 (internal code 600 or 605). Give
reasoning models at least a few hundred tokens.

## JSON answers

`withJsonOutput` asks for a JSON object. One of the messages, or the
`withSystem` text, must say "JSON"; `chat` refuses the request otherwise.
`parsed` decodes the answer, and refuses one cut off by the token limit even
when the part that arrived parses.

```php
$request = new ChatRequest('gpt-4o')
    ->withJsonOutput()
    ->addUserText('Reply in JSON with the keys city and country for Vienna.');
$answer = $client->chat($request)->parsed();
echo $answer['country'], "\n";
```

There is no JSON schema mode.

## Which model takes which parameter

The service passes most parameters to the model's vendor, so what a model accepts
differs. The client does not check it, since the roster changes; the service
answers a parameter a model does not take with a 400. At the time of writing:

| Field | Taken by |
|---|---|
| `maxTokens` | every model |
| `maxCompletionTokens`, `verbosity` | the `gpt-5*` and `gpt-6*` models |
| `responseFormat` | `gpt-4o`, `gpt-5*`, `gpt-6*` |
| `frequencyPenalty`, `presencePenalty`, `seed`, `stop` | `gpt-4o` and Mistral™ only |
| `temperature` | most models; some reasoning models only with `reasoningEffort` `none` |
| `reasoningEffort` | the reasoning models, each a subset |
| `tailoredAiId` | every model, with the Tailored AI permission |
| `topP`, `n`, `user`, `logitBias`, `logprobs`, `tools` | no model |

`models` lists the models this client may use (see
[Models and costs](costs.md)).
