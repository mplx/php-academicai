# Errors

Every exception is in `Mplx\Academicai\Exception` and implements
`ExceptionInterface`, whose `kind()` names it:

| Exception | Kind | When |
|---|---|---|
| `AcademicaiException` | `academicai` | the service refused, the reply is not what the API sends, or an argument was refused before sending |
| `TimeoutException` | `timeout` | no reply within the client's deadline, or `waitIngest` past its own |
| `LimitException` | `limit` | a reply over the client's cap, or JSON nested too deep |
| `ClosedException` | `closed` | the service closed the connection in the middle of a reply |
| `NetException` | `net` | the service cannot be reached; `sent` says whether it may have acted on the request |

A chat that timed out may still have been carried out, and billed.

## `AcademicaiException`

The message starts `academicai: ` and names the request.

| Property | Holds |
|---|---|
| `status` | the HTTP status; 0 when no service answered or nothing was sent |
| `errorCode` | the service's internal error code, a string; `''` when none |
| `path` | the request's path, such as `/api/v1/llm/chat` |
| `retryAfterMs` | a wait the service asked for, 0 when none |

A reply with `"success": false` is an error even when its status is 200.

| Status | Code | Means |
|---|---|---|
| 401 | 104 | missing or wrong credentials |
| 400 | 400 | an unknown model |
| 400 | 404 | a validation error: a field missing, a role other than `user` or `assistant` |
| 400 | | a parameter the model does not take (often only "An error occurred") |
| 403 | | the client's role lacks the permission |
| 404 | | no such knowledge base, file or Tailored AI for this client |
| 500 | 600, 605 | a reasoning model's token budget ran out: raise `maxTokens` |
| | 603 | the Tailored AI's knowledge base is not ready |

```php
use Mplx\Academicai\Exception\AcademicaiException;
use Mplx\Academicai\Exception\ExceptionInterface;

try {
    echo $client->chat($request)->text(), "\n";
} catch (AcademicaiException $e) {
    $starved = $e->status === 500 && in_array($e->errorCode, ['600', '605'], true);
    fwrite(STDERR, $starved ? "the model needs a larger maxTokens\n" : $e->getMessage() . "\n");
} catch (ExceptionInterface $e) {
    fwrite(STDERR, "the service did not answer: {$e->getMessage()}\n");
}
```

Which failures are retried is in [Setting up a client](client.md#retries).
