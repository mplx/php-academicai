# Models and costs

## The model list

```php
foreach ($client->models() as $m) {
    echo "{$m->id}: {$m->contextWindow} tokens in, {$m->outputTokenLimit} out, ",
        "prices {$m->inputCost} in, {$m->outputCost} out\n";
}
```

| `Model` field | Holds |
|---|---|
| `id` | the name a request's model takes |
| `contextWindow` | the most tokens one request may hold |
| `outputTokenLimit` | the most tokens one answer may have |
| `inputCost`, `outputCost` | the lowest `input_tokens` / `output_tokens` price |
| `costs` | every price entry, as `ModelCost` with `costType` and `cost` |

**The prices' unit.** The API reference says US dollars per token; the service
sends prices per 1,000 tokens, apparently in euros. The client passes the numbers
on as they come. A model may list several prices of one kind, tiered by context
size (the lowest is the small-context rate), and other kinds such as
`per_tool_call`.

The roster changes. It has included `gpt-4o` and the `gpt-5` and `gpt-6`
families, Gemini™, Claude™, Mistral™ and `perplexity/sonar`.

## The cost report

`costs` returns what every user and API client the client may see has used, and
the total. It needs the `ACCESS_API_MONITOR_CREDIT` permission, which only
administrators' API clients have.

```php
$report = $client->costs('2026-12-01', '2026-12-31');
foreach ($report->entries as $e) {
    echo "{$e->name} ({$e->clientType}): {$e->totalCost} of {$e->freeCredit}\n";
}
```

| Argument | Means |
|---|---|
| `fromDate` | the first day, `yyyy-mm-dd`; `''` (the default) for all history |
| `toDate` | the last day, included whole; `''` (the default) for today |

A malformed date, or a last day before the first, is refused before sending. An
entity with no usage in the range shows a cost of 0.0, and so does every user when
the service is set to hide users' costs.
