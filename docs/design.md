# Design

## Decisions

- **The interface of the Jennifer deck.** `@mplx/academicai` came first; this is a
  port with the same operations, argument order, units, limits and messages. A
  function of the deck that takes a client, a request or a reply is a method of it
  here.
- **No dependencies.**
  `ext-curl` rather than PSR-18: only the transport can tell whether a request was
  sent, which decides whether a repeat is safe, and keep one deadline and a cap
  over the whole reply.
- **No default URL.** Each university reaches its own backend.
- **Immutable objects.** A client, a request and a reply never change, so they can
  be shared and reused.
- **`withSystem` without a system role.** The service refuses `system` messages.
  The text is kept in the request's `system` field, never sent, and merged into the
  first user message at send time.
- **No per-model parameter checks.** Which model takes which field changes with the
  roster. What the service refuses for every model (a role, content parts, an
  unasked-for JSON answer) is refused before sending.
- **Retries by cost of repeating.** A chat is billed and a repeated create can leave
  a duplicate, so a `POST` is retried only on 429 and on a failure before the
  request was sent.
- **Strict replies.** A field of another type than the API's is an error, not a
  guess. Two places are read in either of two forms, since the reference is vague: a
  Tailored AI's knowledge bases (ids, or objects with one) and the cost report (in
  `data`, or at the top level).

## Security and limits

| Concern | Rule |
|---|---|
| the secret | only in its header; masked in messages; refused with white space at its ends or control characters |
| plain `http` | only to this machine without the option |
| ids in paths | 1 to 100 letters, digits, `-` and `_`; `call` refuses dot segments, encoded ones too |
| redirects, proxies | not followed, not used |
| a reply's size | 32 MiB, 64 KiB to 1 GiB with `withMaxBytes` |
| time | 10 minutes per attempt, 1 second to 1 day; at most 10 retries |
| service text in messages | cut at 500 characters, control and bidi characters replaced |
| file names | no directory, quotes or control characters |

## Tests

The tests run against a fake service on 127.0.0.1 that records each request and can
cut a reply off, trickle it or reset the connection. No test needs credentials. The
fixtures are the API reference's examples and the service's error replies.

## Limits

- Knowledge bases, Tailored AIs, the cost report and citations follow the API
  reference only.
- The model table in [Chat](chat.md) ages with the roster.
