# Setting up a client

`Client` takes the service's URL and the API client's credentials. It opens one
connection per request and keeps no state, so one object serves a whole program.

**The URL.** Each university runs its own backend, so there is no default: use
the one your university's API documentation names. Give its root; the client adds
`/api/v1`, and refuses a URL whose path already ends in `/api/v<n>`. A trailing
slash is dropped.

**The credentials.** An API client is set up by an administrator of the service,
who gives you its id and a secret. They go out as `X-Client-ID` and
`X-Client-Secret` on every request. An API client can have two secrets at once,
so a new one can be rolled out before the old one is withdrawn. Keep them out of
the source (environment variables, a secrets store). The secret is never in an
error message, is masked should the service echo it, and does not appear in
`var_dump`, `print_r` or a stack trace.

**What the client may do** depends on its role. A call the role does not allow
fails with status 403.

| Permission | Allows |
|---|---|
| `USE_API_LLM` | `models`, `chat` |
| `USE_API_TAILORED_AI` | the above, Tailored AIs, knowledge bases, a chat with `withTailoredAi` |
| `ACCESS_API_MONITOR_CREDIT` | `costs` (administrators only) |

## Settings

Each is a named argument of the constructor, or a method that returns a changed
copy:

| Setting | Default | Argument | Method |
|---|---|---|---|
| deadline of one attempt | 10 minutes | `timeoutMs` | `withTimeout(ms)` |
| retries | 2 | `retries` | `withRetries(n)` |
| largest reply | 32 MiB | `maxBytes` | `withMaxBytes(most)` |
| certificate checks | the system's certificates | `tls` | `withTls(tls)` |
| more headers | none | `headers` | `withHeader(name, value)` |
| plain `http` to another machine | refused | `allowPlainHttp` | `withPlainHttp()` |

```php
use Mplx\Academicai\TlsOptions;

$patient = $client->withTimeout(1_200_000)->withRetries(0);
$private = $client->withTls(new TlsOptions(caCert: file_get_contents('ca.pem')));
```

The deadline is generous because a reasoning model at a high effort can think for
minutes before it answers. It covers a whole attempt, not each read.

**Plain http.** The secret and every prompt would cross the network in clear, so
it is refused to anything but this machine (`127.0.0.1`, `localhost`, `[::1]`)
without the option.

**Proxies** are not used, whatever the environment says, and redirects are not
followed.

## Retries

What is retried depends on what a repeat would cost:

| Request | Retried on |
|---|---|
| `GET`, `PUT`, `DELETE` (lists, reads, `updateTailoredAi`, deletes) | 408, 429, 5xx, a network failure before the request was sent |
| `POST` (`chat`, the creates, `uploadFile`, `ingest`, connecting a knowledge base), `PATCH` through `call` | 429, a network failure before the request was sent |

A chat is billed, and a 500 from it is often a model that ran out of its token
budget, which a repeat does not cure (see [Errors](errors.md)); a create repeated
after a 5xx could leave a duplicate. A wait the service names in `Retry-After` is
honoured up to a minute; a longer one is not waited for, and the error carries it
in `retryAfterMs`.
