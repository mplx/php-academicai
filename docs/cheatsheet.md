# Cheatsheet

Namespace `Mplx\Academicai`; exceptions in `Mplx\Academicai\Exception`.

## Client

```php
new Client(
    string $baseUrl,
    string $clientId,
    string $clientSecret,
    array $headers = [],
    TlsOptions $tls = new TlsOptions(),
    bool $allowPlainHttp = false,
    int $timeoutMs = Client::DEFAULT_TIMEOUT_MS,
    int $retries = Client::DEFAULT_RETRIES,
    int $maxBytes = Client::DEFAULT_MAX_BYTES,
)
```

| Settings, each returning a changed copy | Range |
|---|---|
| `withHeader(name, value)` | not the headers the client sets itself |
| `withPlainHttp()` | |
| `withTls(tls)` | `TlsOptions(caCert, skipVerify)` |
| `withTimeout(ms)` | 1,000 to 86,400,000 |
| `withRetries(n)` | 0 to 10 |
| `withMaxBytes(most)` | 65,536 to 1,073,741,824 |

| Method | Returns | |
|---|---|---|
| `models()` | list of `Model` | the models this client may use |
| `chat(request)` | `Reply` | the answer to a `ChatRequest` |
| `call(method, path, body)` | the reply, decoded | any other request below `/api/v1` |
| `knowledgeBases()` | list of `KnowledgeBase` | |
| `createKnowledgeBase(name)` | `KnowledgeBase` | empty |
| `knowledgeBase(id)` | `KnowledgeBase` | with its documents |
| `uploadFile(knowledgeBaseId, fileName, data)` | `Document` | its `id` and `name` |
| `deleteFile(knowledgeBaseId, documentId)` | | until the next ingestion still found |
| `ingest(knowledgeBaseId)` | | starts indexing |
| `ingestStatus(knowledgeBaseId)` | `IngestStatus` | |
| `waitIngest(knowledgeBaseId, pollMs, timeoutMs)` | `IngestStatus` | `ready` or `failed` |
| `deleteKnowledgeBase(id)` | | with its files |
| `tailoredAis()` | list of `TailoredAi` | |
| `createTailoredAi(name, summary, systemPrompt)` | `TailoredAi` | |
| `tailoredAi(id)` | `TailoredAi` | |
| `updateTailoredAi(id, change)` | `TailoredAi` | only the fields set in the change |
| `deleteTailoredAi(id)` | | its knowledge base stays |
| `connectKnowledgeBase(tailoredAiId, knowledgeBaseId)` | | replaces the one it had |
| `disconnectKnowledgeBase(tailoredAiId)` | | |
| `costs(fromDate, toDate)` | `CostReport` | both optional |

## ChatRequest

`ChatRequest(model)`; every method returns a changed copy.

| Method | |
|---|---|
| `addUserText(text)` | a user message |
| `addMessage(role, content)` | `user` or `assistant` |
| `addReply(reply)` | the answer as the assistant's turn |
| `withSystem(text)` | instructions; `''` removes them |
| `withTailoredAi(id)` | a Tailored AI's prompt and knowledge base |
| `withEffort(level)` | `none`, `minimal`, `low`, `medium`, `high`, `xhigh`, `max` |
| `withJsonOutput()` | a JSON object as the answer |
| `withField(name, value)` | any other field of the API |
| `toArray()`, `ChatRequest::fromArray(fields)` | to store and restore it |

## Reply

| Method | Returns |
|---|---|
| `text()`, `finishReason()`, `warning()` | text, `''` when the service sent none |
| `usage()` | `Usage` |
| `citations()` | list of `Citation` |
| `parsed()` | the JSON answer, decoded |
| `toArray()` | the reply's `data` |

## Types

| Type | Fields |
|---|---|
| `Model` | `id`, `contextWindow`, `outputTokenLimit`, `inputCost`, `outputCost`, `costs` |
| `ModelCost` | `costType`, `cost` |
| `Usage` | `inputTokens`, `outputTokens`, `totalTokens`; `cachedTokens` and `reasoningTokens` are always 0 |
| `Citation` | `index`, `sourceType`, `documentId`, `documentName`, `knowledgeBaseId`, `pageContent`, `pageNumber` |
| `KnowledgeBase` | `id`, `name`, `state`, `documents` |
| `Document` | `id`, `name`, `sizeBytes`, `pageCount`, `lastUpdated` (Unix seconds), `indexed` |
| `IngestStatus` | `id`, `name`, `state`, `progress`, `errors` |
| `IngestError` | `documentId`, `knowledgeBaseId`, `errorMessage` |
| `TailoredAi` | `id`, `name`, `summary`, `systemPrompt`, `knowledgeBaseIds`, `createdAt`, `updatedAt` (Unix seconds) |
| `TailoredAiChange` | `name`, `summary`, `systemPrompt` |
| `CostReport` | `entries`, `totalClients`, `totalCost` |
| `CostEntry` | `id`, `name`, `email`, `freeCredit`, `totalCost`, `clientType` |
| `TlsOptions` | `caCert` (PEM text), `skipVerify` |

## Constants

On `Client`:

| Constant | Value |
|---|---|
| `API_PREFIX` | `/api/v1` |
| `DEFAULT_TIMEOUT_MS`, `DEFAULT_RETRIES`, `DEFAULT_MAX_BYTES` | 600,000; 2; 33,554,432 |
| `ROLES`, `EFFORTS`, `KNOWLEDGE_BASE_STATES` | the values the service knows |
| `MAX_FILE_BYTES` | 50,000,000 |
| `MAX_NAME_CHARS`, `MAX_SUMMARY_CHARS`, `MAX_PROMPT_CHARS` | 50, 100, 2,000 |

## Exceptions

`AcademicaiException`, `TimeoutException`, `LimitException`, `ClosedException`, `NetException`, all of them `ExceptionInterface`: see
[Errors](errors.md).
