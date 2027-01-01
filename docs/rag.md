# Tailored AIs and knowledge bases

A **knowledge base** holds files the service indexes for search. A **Tailored
AI** is a system prompt kept on the service, with at most one knowledge base. A
chat that names a Tailored AI gets its system prompt and, with a knowledge base
connected, passages of the files as context and as citations in the reply:
retrieval-augmented generation.

Both need the API client's `USE_API_TAILORED_AI` permission. This page follows
the API reference.

## The workflow

| Step | Call | Note |
|---|---|---|
| 1 | `createKnowledgeBase(name)` | a name of 3 to 50 characters |
| 2 | `uploadFile(knowledgeBaseId, fileName, data)` | once per file, at most 50 MB each |
| 3 | `ingest(knowledgeBaseId)` | indexes in the background |
| 4 | `waitIngest(knowledgeBaseId, pollMs, timeoutMs)` | until `ready` or `failed` |
| 5 | `createTailoredAi(name, summary, systemPrompt)` | can happen during steps 1 to 4 |
| 6 | `connectKnowledgeBase(tailoredAiId, knowledgeBaseId)` | only once the knowledge base is `ready` |
| 7 | `chat` with `withTailoredAi(id)` | the reply carries citations |

```php
$kb = $client->createKnowledgeBase('Course notes');
foreach (['week1.pdf', 'week2.pdf'] as $name) {
    $client->uploadFile($kb->id, $name, file_get_contents($name));
}
$client->ingest($kb->id);
$status = $client->waitIngest($kb->id, pollMs: 5000, timeoutMs: 600_000);
if ($status->state === 'failed') {
    foreach ($status->errors as $e) {
        fwrite(STDERR, "{$e->documentId}: {$e->errorMessage}\n");
    }
    exit(1);
}

$ai = $client->createTailoredAi(
    'Course helper',
    'Answers from the course notes.',
    'Answer from the course notes only, and say when they do not cover the question.',
);
$client->connectKnowledgeBase($ai->id, $kb->id);

$request = new ChatRequest('gpt-4o')
    ->withTailoredAi($ai->id)
    ->addUserText('What does week 2 say about indexing?');
$reply = $client->chat($request);
echo $reply->text(), "\n";
foreach ($reply->citations() as $c) {
    echo "[{$c->index}] {$c->documentName}, page {$c->pageNumber}\n";
}
```

## Files

`uploadFile` sends the file as a multipart form, its type by extension (PDF,
Word, PowerPoint, Excel, text, Markdown, CSV, HTML, JSON; anything else as
`application/octet-stream`). The service names PDF, DOC, DOCX, TXT "and other
text formats". An empty file, a name with a directory, quotes or control
characters, and a file over 50,000,000 bytes are refused before sending: the
service would report the size only at ingestion.

An upload is not searchable until the next ingestion. A deleted file stays in the
index, and can still be cited, until the next one too.

## Ingestion

`ingest` starts indexing every new file and dropping every deleted one. One
ingestion runs per knowledge base at a time, and one without any file fails.

| State | Means |
|---|---|
| `created` | made, never ingested |
| `enqueued`, `preparing`, `processing` | an ingestion is under way |
| `ready` | ingested; usable in chats |
| `failed` | the ingestion failed; the status's `errors` name the files |
| `to_delete` | being deleted |

`ingestStatus` reads the state once, with `progress` from 0.0 to 1.0 (-1.0 when
the service reports none). `waitIngest` polls until `ready` or `failed`, refuses
`to_delete`, and throws TimeoutException after its own timeout, which it keeps to: a poll is
not retried and gets only the time left, and one answered with 408, 429 or 5xx
counts as not ended yet. A chat with a Tailored AI whose knowledge base is not
ready fails (internal code 603); files that failed ingestion are simply not found.

## Tailored AIs

| Field | Limit |
|---|---|
| `name` | 50 characters |
| `summary` | 100 characters |
| `systemPrompt` | 2,000 characters |

None may be blank. `updateTailoredAi` changes only the fields set in its
`TailoredAiChange`:

```php
$ai = $client->updateTailoredAi($ai->id, new TailoredAiChange(systemPrompt: 'Answer in German.'));
```

`connectKnowledgeBase` replaces the knowledge base a Tailored AI had;
`disconnectKnowledgeBase` leaves it with none, its system prompt still applying.
`deleteTailoredAi` keeps the knowledge base; `deleteKnowledgeBase` deletes the
files with it. Neither can be undone.
