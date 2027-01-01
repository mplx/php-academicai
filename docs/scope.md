# Not in this version

What other LLM clients offer and this one does not, because the service does not:

| Feature | The service |
|---|---|
| streaming | answers whole; there is no streaming route |
| tools | refuses a `tools` field on every model |
| images and other content parts | takes plain-text messages only |
| JSON schema output | offers `json_object` only (`withJsonOutput`) |
| embeddings | has no embeddings route |
| a system role | refuses it; `withSystem` sends the text as part of a user message |

An endpoint the service adds later is reached with `call`:

```php
$reply = $client->call('GET', '/llm/models');
echo count($reply['data']), " models\n";
```

The calls block;
there is no promise or PSR-18 interface.
