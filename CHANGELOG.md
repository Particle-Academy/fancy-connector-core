# Changelog

All notable changes to `fancy-connector-core` are documented here, in
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) format.

**This package is pre-1.0, so breaking changes land in MINOR releases.** The
version number is not a promise it can keep yet; the entries below are.

## [0.18.1] - 2027-01-01

### Fixed

- **PHP: a mistyped mode called the LIVE account.** `Mode::requested()` read
  any value it did not recognise — `Fake`, `LIVE`, `wrong`, a number — as
  auto, and auto is live once credentials are passed. So
  `SALESFORCE_MODE=Fake`, or any typo for `sandbox`, wrote to the real
  account; without credentials the same typo quietly became fake. Laravel
  config, the flow nodes and `ConnectorClient` all read the mode this way.
  Found by Fancy, 2027-01-01.
  - **Now:** an unknown string, or any value that is not a string (other than
    null), throws `ConnectorModeException` naming the value and the modes that
    exist, before any request is built:
    `mode "Fake" is not a connector mode; use auto, fake, sandbox or live. Nothing was sent.`
  - **Still auto:** null, `''`, whitespace only, and `auto`, because an unset
    environment variable commonly arrives as an empty string. A valid mode is
    trimmed and must be lower case.
  - **If your app starts to refuse after upgrading, correct the mode
    setting.** Until now, the wrong setting was calling the live account.
- **TypeScript: the same rule, stated rather than accidental.** An unknown
  mode used to be refused only because it had no base URL, with a message
  about base URLs. It is now refused by name in `resolveConnection` and
  `resolveConnectorMode`, through the new `requestedMode()` and
  `modeRefusal()`. **An empty string is now auto**, as it is in PHP; it used
  to be refused.
- **One table for all three runtimes:** `fixtures/mode-requested/cases.json`,
  21 cases including the wording of the refusal. It is driven by
  `tests/mode-requested.test.ts`, `php/tests/ModeRequestedTest.php` and
  weaver's Python runtime, so the three cannot drift apart again.

## [0.18.0] - 2027-01-01

### Added

- **Answering an HMAC challenge:** `hmacChallengeResponse` /
  `WebhookVerifier::hmacChallengeResponse`, declared on a trigger as the
  handshake kind `hmac-echo-body`.
  - **The case it is for:** Zoom validates a webhook endpoint by POSTing
    `{event: "endpoint.url_validation", payload: {plainToken}}`. It wants
    back `{plainToken, encryptedToken}` within 3 seconds, where
    `encryptedToken` is the hex HMAC-SHA256 of the token under the webhook
    secret. Zoom revalidates every 72 hours and disables the subscription
    after six failures.
  - **What it returns:**
    - `null` when the body is not the challenge, so the host treats the
      request as a delivery.
    - Otherwise a response to send as-is: 200 with JSON, or a plain-text
      refusal by name.
  - **It answers only after the delivery verified.** The caller passes in the
    result `verifyDelivery` already produced. A challenge that did not verify
    gets 401. This closes a signing oracle:
    - the answer is an HMAC under the SAME secret that signs every delivery
      (`v0:{timestamp}:{body}`);
    - it is computed over a string the caller chose;
    - Zoom's own sample answers without checking the signature, so an
      endpoint written that way will sign a forged delivery for anyone who
      asks.
  - **A token outside `[A-Za-z0-9_-]{1,256}` is refused with 400, even when
    verified.** Zoom's tokens are base64url, and a colon is what a forged
    payload needs.
  - **No secret configured** is a 401. It never answers.
- **`Handshake`**, the union of `ChallengeHandshake` (`echo-query`, for
  Graph) and `HmacChallengeHandshake`. A trigger spec's `handshake` now
  takes either. `handshakeResponse` answers the echo kind only, and returns
  nothing for the HMAC kind, which is read from the body.
- **Both runtimes are held to `fixtures/hmac-challenge/cases.json`**, 11
  authored cases. Weaver's Python runtime reads the same table.

### Changed

- Tests: the fancy-conformance pin moved from 0.71.0 to 0.72.0 (dev-only). No runtime change; nothing to do.
- Tests: the fancy-conformance pin moved from 0.70.0 to 0.71.0 (dev-only). No runtime change; nothing to do.
- Tests: the fancy-conformance pin moved from 0.64.0 to 0.70.0 (dev-only). No runtime change; nothing to do.
- fancy-conformance range moved to ^0.64.0 (dev-only; was 0.62.0, in both composer.json and package.json). Test-only; no runtime change, nothing to do.

## [0.17.0] - 2026-11-27

### Added

- **Outgoing webhooks, signed the Standard Webhooks way:** `signWebhook` /
  `WebhookSigner::sign`, and `deliverWebhook` / `WebhookSigner::deliver`. They
  are for a host pushing its OWN events to its own subscribers, and they mirror
  the receiving `verifyHmac` that has existed since 0.9.0.
  - **Signing:** `v1`, HMAC-SHA256 over `id.timestamp.body`, keyed by the bytes
    after `whsec_`. The headers are `webhook-id`, `webhook-timestamp` and
    `webhook-signature: v1,<base64>`. During a rotation there is one signature
    per secret, space-delimited.
  - **The body is signed byte for byte as given.** Send exactly what was signed.
  - **Refused by name:**
    - `no-secret`;
    - `bad-secret` (no `whsec_`, or not base64);
    - `bad-id` (empty, CR or LF);
    - `bad-timestamp` (not whole seconds; a millisecond value is refused);
    - and, on delivery, `header-collision` for a supplied `webhook-*` header.
  - **Delivery** POSTs through the host's transport and RETURNS the core's
    `DeliveryOutcome`, because the host owns the retry schedule.
    - 429 and 5xx are retried, and a 4xx is not.
    - A timeout is NOT retried unless `idempotent` is set, meaning this
      subscriber dedupes on `webhook-id`.
    - A later attempt on the host's own schedule should pass a new timestamp.
  - **Held to `fixtures/webhook-sign/cases.json` in both runtimes,** anchored to
    Standard Webhooks' own published vectors: a JSON payload, and a binary one
    taken from the Go library. A round trip through our own verifier accepts
    every signature of a rotation and rejects a changed body.
  - **Not in this release:** asymmetric `v2a` (ed25519) signatures, and the
    Python embed.

### Changed

- **CI: the lab-certificate gate verifies against the lab's rotated key list.**
  The lab's first signing key is retired: certificates it already issued still
  verify, and nothing new it signs ever can. Consumers do nothing.

- **Releases need a lab-run certificate.** `publish.yml` gains a read-only
  `lab-certificate` job that every publishing job needs: a tag is published only
  when the fancy-labs lab has certified that exact version and commit. Consumers
  do nothing; this changes how releases are cut, not what the package does.
- Rebranded the display name to Fancy Dev Kit (README and package description). Package names, the npm scope, URLs and the `fancy-ui` MCP id are unchanged.
- **Docs:** `AGENTS.md` is now the guide to using this package (install, its entries on the Fancy MCP catalog server, API essentials, traps), and it ships in the package. The contributor notes it held moved to `CONTRIBUTING.md`, and `CLAUDE.md` is now a symlink to it. The README points to the MCP server and to `AGENTS.md`. No code changed; nothing to do.
- Conformance fixtures 0.62.0: the `shared/subscription-lease` rows are now pinned at fancy-conformance 0.62.0 (was 0.26.0), in both the npm and Composer dev pins. Test-only; no runtime change, nothing to do.

## [0.16.1] - 2026-11-20

### Fixed

- **PHP fake mode now seeds a non-ASCII config exactly as TypeScript and
  Python do.** `FakeValues::seed` hashed UTF-8 BYTES where both twins hash
  UTF-16 CODE UNITS.
  - **ASCII was unaffected:** the two agree byte for unit, which is why it
    went unnoticed until gmail send-as put `Zoë` in a config value.
  - **Past ASCII:** a faked call in PHP returned different ids from its twins.
  - **Real calls are unaffected.** This is fake-mode data only.
  - **Pinned:** `php/tests/FakeSeedUnicodeTest.php`, against the values both
    twins compute independently, including a surrogate pair.

## [0.16.0] - 2026-11-20

### Added

- **`parseForward` / `Forward::parse`: the ORIGINAL message inside a
  hand-forwarded email.** A forward arrives From the forwarder, with the real
  sender written as text in the body. Read naively, the forwarder becomes the
  sender. This reads the block the mail client wrote.
  - **Input:** raw MIME, or the text and html parts a provider read returns.
    The text part wins when there is one.
  - **Output:** `format`, `from` {name, address}, `date` {raw, local, iso},
    `subject`, `to`, `cc`, `body` (below the block) and `note` (the
    forwarder's own words above it).
  - **Formats:**
    - `gmail`;
    - `outlook` (desktop and web write the same block: an underscore rule, or
      `-----Original Message-----`, including `[mailto:…]` and a name-only
      `From:`);
    - `apple-mail`;
    - `eml-attachment` (a `message/rfc822` part, whose real headers are read);
    - `none`.
    - English labels only.
  - **`none` means every other field is null, never a guess.** That covers no
    forward found, and a separator with no `From:` below it.
  - **The FIRST block decides.** A nested forward stays in the body.
  - **Dates:** `local` is the wall-clock time printed in the forwarder's zone.
    `iso` is set only when the date carries a numeric offset.
  - **Written from scratch, linear in the input, and held to an authored
    corpus** (`fixtures/forward/`, 11 cases) in both runtimes. Hostile inputs
    are time-bounded, and whitespace and lowercasing are ASCII in both, so the
    two runtimes cannot split on Unicode.
  - **The samples are CONSTRUCTED** from each client's documented layout, not
    taken from real mailboxes. Real forwards from the consumer will be added
    as they arrive.
  - **TRUST:** a forward block is text anyone can type. Believe `from` only
    when the outer sender is the host's own verified user.
  - **Not in this release:** the Python embed. It follows separately.

## [0.15.2] - 2026-11-10

### Changed

- **`DeliveryRoute.path` takes a LIST of paths as well as one.** A list is a
  union: the route keys are every value found at any of them. This is for
  inbound email, where the address a message was received FOR is in To, in
  Cc, or only in the `Received` header's `for` clause (a Bcc or a
  forward). Routing by To alone would silently drop the other two.
  - A single dotted path keeps its meaning exactly.
  - TypeScript only; PHP declares no route type.

## [0.15.1] - 2026-11-08

### Added

- **Two more setup tokens: `{{webhookUrl}}` and `{{oauthRedirectUrl}}`.**
  These are the host's own URLs, as the host knows them, inserted verbatim.
  No URL layout is assumed, because a webhook route and an OAuth callback are
  wherever the host put them.
  - The set is closed at five: `SETUP_TOKENS` / `Setup::TOKENS`.
  - A step naming either with no value supplied is refused as
    `missing-context`.
  - Connectors move from the old `{host.webhookUrl}` spelling to these (Fancy,
    2026-11-08). The old spelling is not a token here and passes through as
    text.

## [0.15.0] - 2026-11-08

### Added

- **`SetupStep` says who does each step and what it yields.** New optional
  fields, in both runtimes:
  - `actor`: `person` (the default when absent) or `agent`; `SETUP_ACTORS` /
    `Setup::ACTORS` ship it as data.
  - `prompt`: what an agent is asked to do. Required for an agent step.
  - `copy`: `[{label, value}]` values the person pastes somewhere, such as a
    callback URL.
  - `fields`: the credential keys the step yields.
  - `done`: how the person knows the step is done.

  PHP's `SetupStep` gains `fromArray()` / `toArray()`. Absent stays absent:
  a field nobody wrote is omitted, never null.
- **`renderSetup` / `Setup::render`: a connector's steps rendered for one
  app.** `{{appUrl}}`, `{{appName}}` and `{{connector}}` are filled in every
  text a person or an agent reads.
  - Any other `{{...}}` is refused as `unknown-token`, so a person never
    pastes a literal brace into a provider console.
  - A token with no value, or an empty one, is refused as `missing-context`,
    so a callback never becomes `/hooks/twilio`.
  - `appUrl` loses one trailing slash first, and a value is never expanded
    again.
  - Held to `fixtures/setup-render/cases.json` in both runtimes.

## [0.14.0] - 2026-11-07

### Added

- **`readWithCursor` / `CursorRead::read`: a read that resumes from a
  HOST-HELD cursor, and pages.** It's for Gmail's `history.list` after a push,
  and Drive's `changes.list` after a channel notification, where the delivery
  says only that something moved. The package holds no state: the host stores
  the cursor, passes it in, and persists `cursor.next` when the run succeeds.
  - `next` is read ONLY from the LAST page: Gmail's `historyId` is the
    mailbox's current one on every page.
  - More than `page.maxPages` is refused as `cursor-overflow`, never a partial
    read.
  - The provider's `expiredStatus` (Gmail's 404) is refused as
    `cursor-expired`. Every other failure is rethrown unchanged.
  - No stored cursor is refused as `cursor-missing`, and the provider is not
    called.
  - A collected list that's absent is `[]`; one that isn't a list is
    `bad-page`.
  - Cursors are strings.
  - A refusal carries the caller's `resyncQuery`.

  The reasons ship as data (`CURSOR_READ_REASONS`, `CursorRead::REASONS`).
  Both runtimes read `fixtures/cursor-read/cases.json`: 14 authored cases
  against a scripted provider, every call compared.

### Changed

- The README and the npm description now say plainly that PHP apps install
  the package with Composer.
- `fixtures/jwt` gains rows 0015 to 0024: signature length, values at and
  above the modulus, and valid RSA signatures over malformed PKCS#1 v1.5
  blocks.

`CONNECTOR_API_VERSION` is unchanged: everything here is optional.

## [0.13.0] - 2026-11-01

### Added

- **`verifyJwt` / `Jwt::verify`: RS256 JWT verification against keys the
  HOST supplies.** The core never fetches a key set. Every rule fails closed:
  RS256 only, with `none` and `HS256` refused by name; a `kid` must name a
  supplied key; `exp` is required and `nbf` honoured, both with 60 s of
  leeway; the audience is REQUIRED unless the caller passes `null` on
  purpose; the issuer is matched when given. Reasons are fixed strings. Both
  runtimes read `fixtures/jwt/cases.json`, led by RFC 7515 Appendix A.2,
  which verifies from the RFC's own inputs.
- **The `oidc-jwt` verification scheme, for Google Cloud Pub/Sub push**
  (Gmail's `users.watch` notifications). `verifyOidcDelivery` /
  `OidcDelivery::verify`, reached through `verifyDelivery`'s new optional
  fifth argument, an `OidcExpectation` (`keys`, `audience`, `principal`, all
  the host's). It refuses every push when any of the three is unconfigured,
  reads `Bearer <token>` case-insensitively, verifies the JWT, then requires
  the scheme's `principalClaim` (`email`) to EQUAL the configured service
  account and its `verifiedClaim` (`email_verified`) to be the literal
  `true`. The principal check is what stops a stranger's push subscription,
  aimed at your URL with your URL as its audience, whose token Google signs
  correctly. `fixtures/oidc-delivery/cases.json` has 19 authored rows.
- **The `pubsub-push` decode kind.** `decodePubSubPush` /
  `PubSubPush::decode`, also through `decodeDelivery` /
  `DeliveryDecode::apply`. It unwraps Pub/Sub's push envelope to
  `{subscription, messageId, publishTime, attributes, deliveryAttempt, data}`.
  `data` may be in either base64 alphabet, padded or not, and is parsed as
  JSON. Malformed input is refused BY NAME: `not-json`, `missing-message`,
  `missing-data`, `bad-encoding` or `data-not-json`. Held to the 13-case
  corpus under `fixtures/pubsub-push/`.

### Changed

- `DeliveryDecode` (TS) is now a union,
  `{kind: "form-field-json", field} | {kind: "pubsub-push"}`, and
  `DELIVERY_DECODE_KINDS` / `DeliveryDecode::KINDS` gain `"pubsub-push"`. A
  declaration written as a literal is unaffected. Code that reads `.field` off
  a `DeliveryDecode` it did not construct must narrow on `kind` first.

`CONNECTOR_API_VERSION` is unchanged: everything here is optional.

## [0.12.0] - 2026-11-01

### Added

- **A signed REQUEST LINE and millisecond timestamps (HubSpot v3).** HubSpot
  signs `base64(HMAC-SHA256(client secret, method + uri + body + timestamp))`,
  sends `X-HubSpot-Request-Timestamp` in MILLISECONDS, and signs the URI with
  only its QUERY portion percent-decoded for twelve escapes (never the leading
  `?`, any `#fragment` dropped). The pieces:
  - `InboundDelivery` gains optional `method` and `url`; pass the request
    line exactly as it arrived.
  - `HmacScheme` gains `timestampUnit` (`"s"` | `"ms"`), `signsRequestLine`
    (a delivery without its method or URL is refused by name: `delivery
    carried no request method or url`), and `uri: "hubspot-v3"`.
  - The CORE normalises the URI (`normaliseSignedUri` /
    `WebhookVerifier::normaliseSignedUri`; the rules ship as data, in
    `SIGNED_URI_RULES`), and a scheme's `payload` receives the request line
    as a fourth argument.
  - PHP's new `verify()` parameters are appended, so existing calls are
    unchanged.

  The signed-delivery corpus gains four HubSpot rows, led by HubSpot's
  PUBLISHED worked example, which reproduces from its inputs.
- **`TriggerDescriptor.route` `{by, path}`.** It names the one key a delivery
  that reaches ONE endpoint for many tenants may be routed by (HubSpot's
  `portalId`; Gmail's `emailAddress`). The rule is fixed: route only after
  verification, only to a connection or watch the host minted, and drop an
  unmapped key with a 2xx and a log line, creating nothing. The package
  declares; the host routes.

`CONNECTOR_API_VERSION` is unchanged: everything here is optional.

## [0.11.0] - 2026-10-28

### Added

- **`decodeFormFieldJson` / `FormFieldJson::decode`: the form-field-json
  payload transform.** It reads a form-encoded body whose one named field
  holds JSON, which is how Slack posts every interactivity callback
  (`payload=<json>`). It runs AFTER signature verification, over the same raw
  bytes. `+` and `%20` are both spaces. Every `%` must be `%XX` across the
  WHOLE body, and the bytes must be UTF-8. A missing, doubled or malformed
  field, or one that is not JSON, is refused BY NAME (`missing-field`,
  `duplicate-field`, `bad-encoding`, `not-json`; `FormFieldJsonError.reason` /
  `FormFieldJsonException->reason`). Neither runtime uses its built-in
  decoder, because `decodeURIComponent` throws on `%zz` where `urldecode`
  silently keeps it, and a field sent twice is refused rather than resolved
  first-wins or last-wins. Both runtimes reproduce the hand-authored corpus
  under `fixtures/form-field-json/`. In PHP, JSON objects come back as
  arrays, so an empty `{}` is `[]`, as in `Mime::toArray()`.
- **`TriggerDescriptor.decode` + `decodeDelivery` / `DeliveryDecode::apply`.**
  A webhook trigger may declare how its verified body is read:
  `{kind: "form-field-json", field: "payload"}`. A host verifies the raw
  bytes, then calls the dispatcher with the declaration, then starts the run.
  An unknown kind is refused by name, never passed through as raw bytes. The
  kinds ship as data (`DELIVERY_DECODE_KINDS` / `DeliveryDecode::KINDS`).
  Absent `decode` means a host reads the body as it always has.

`CONNECTOR_API_VERSION` is unchanged: an optional descriptor field changes
nothing a connector must implement.

## [0.10.1] - 2026-10-10

### Fixed

- **`linkRanges`'s trailing-punctuation trim was quadratic (CodeQL
  `js/polynomial-redos`, HIGH).** `match[0].replace(/[.,;:!?)\]}'"]+$/, "")`
  is unanchored at the start, so V8 retries the trailing run from every
  position inside it — measured at 344ms/20k, 1.2s/40k, 5.2s/80k adversarial
  characters, clean quadratic. `linkRanges(text)` runs on arbitrary
  post/message text, not an operator-typed value, so this is reachable from
  untrusted input, not just a slow edge case. Replaced with a backward scan
  over a `Set` of trailing punctuation characters — linear by construction,
  each step only decrements an index. Trim behaviour is unchanged and pinned
  by a 9-case table before the mechanism changed; a growth-ratio test (4x the
  input must cost well under 10x, not the ~18x the old code showed) guards
  against this coming back. PHP's mirror (`Text.php`) uses the same
  character class but was checked directly and does not exhibit the
  blowup — PCRE is linear here, so only the TypeScript side changes. Found
  and measured by Fancy; `CONNECTOR_API_VERSION` is unchanged.

## [0.10.0] - 2026-09-16

Tynn #12 (MOIC's meeting bot): an RFC 5545 invite parser, written from
scratch in both runtimes (the owner: no third-party code) — no provider
generates it; it lives beside the other pure helpers. Additive;
`CONNECTOR_API_VERSION` stays at 1.

### Added

- **`parseInvite` / `Ical::parse`** — raw invite text to a structured
  `Invite`: METHOD (REQUEST/CANCEL), UID, SEQUENCE, SUMMARY/DESCRIPTION/
  LOCATION (RFC 5545-unescaped, folded lines joined first), STATUS,
  ORGANIZER and every ATTENDEE (name, email, role, partstat), and an RRULE
  when the event recurs. `DTSTART`/`DTEND` always come back as UTC
  instants: a `Z` suffix passes through, a `TZID` resolves through the
  calendar's own `VTIMEZONE` (its DAYLIGHT/STANDARD sub-components, each
  with a yearly BYMONTH+BYDAY transition rule — an unknown TZID is refused
  BY NAME, never guessed), and a value with neither (RFC 5545's FLOATING
  time) is treated as UTC — a decision named rather than left to look like
  an oversight, because resolving one correctly needs the READER's
  timezone, which nothing in the invite carries.
- **`nextOccurrence` / `Ical::nextOccurrence`** — the next occurrence at or
  after a given instant, for a recurring or a one-off invite alike; `null`
  once the series (or the single occurrence) has nothing left to offer.
  RRULE support is intentionally narrow: `FREQ` daily/weekly/monthly/yearly
  with `INTERVAL`, `COUNT` and `UNTIL`, and `BYDAY` for WEEKLY only — no
  `BYMONTHDAY`, `BYSETPOS`, `BYWEEKNO`, `BYYEARDAY`, `WKST`, `EXDATE` or
  `RDATE`. A recurring invite using one of those still parses (its RRULE
  fields are read, never dropped); `nextOccurrence` is what does not
  attempt to walk it.
- **`joinTargets` / `Ical::joinTargets`** — the ALLOW-LISTED places a bot
  can actually join, in the order they appear in the text: Google Meet,
  Zoom (with the meeting id and passcode read out of the URL itself),
  Microsoft Teams, and a dial-in phone number with its own passcode line.
  Anything else — Webex, a generic link, an unrecognised dial-in shape —
  is not returned: a shape this package does not know is a shape a bot
  should not guess at.
- **`fixtures/ical/`** — six authored cases (the floor, a VTIMEZONE
  resolution, a weekly recurrence with four `nextOccurrence` boundary
  queries, a CANCEL sharing its REQUEST's uid at a higher sequence, an
  allow-listed join-target extraction from a folded/escaped DESCRIPTION,
  and the negative case: a non-allow-listed link ignored). Both runtimes
  read it; `README.md` names the decision each case pins.

## [0.9.0] - 2026-09-15

The verification half of Tynn #11 (Resend inbound email, signed by Svix),
for the two providers that make it vocabulary: Svix and Stripe, both read
from their own pages on 2026-09-15. Additive in both runtimes;
`CONNECTOR_API_VERSION` stays at 1.

### Added

- **`HmacScheme.secretEncoding` (`utf8` | `base64`) and `secretPrefix`**, with
  `secretKeyBytes()` / `WebhookVerifier::secretKeyBytes()`. Svix hands out
  `whsec_<base64>`: the HMAC key is the DECODED remainder, raw bytes, half of
  which are not valid UTF-8 — encoding the text signed with the wrong key and
  failed exactly like a wrong secret. `utf8` stays the default, byte for
  byte what 0.8.x did. A secret without its declared prefix, or a base64 one
  that is not base64, is refused BY NAME (`signing secret does not start with
  "whsec_"`, `signing secret is not valid base64`) before anything is signed.
- **`verifyHmac` accepts a LIST of signatures and the delivery passes when
  ANY matches**; `WebhookVerificationSpec.parse` may return `signatures`
  beside the 0.8.x `signature`. Stripe signs once per active secret while a
  secret is rolled and says to compare against EACH; Svix's header "could be
  any number of signatures" of which yours must match one. An empty list is
  no signature, never a vacuous match.
- **`fixtures/signed-delivery/cases.json`** — 14 authored rows, every
  signature computed by the provider's own rule with `node:crypto` rather
  than by the code under test: Svix valid, a rotation where only the SECOND
  signature is current, none current, at and outside the replay window, the
  secret as text (never matches), a missing prefix and invalid base64 (both
  named), no signature, no secret; Stripe valid, a roll, a re-serialised
  body, a missing timestamp. Both runtimes read it; the seed of the
  conformance suite of that name.
- **`HmacVerificationSpec.idHeader`, and the payload's third argument.**
  Svix signs `${svix-id}.${svix-timestamp}.${body}`: the delivery's ID is
  part of the signed content, so `verifyDelivery` reads the declared header
  and hands it to `scheme.payload(raw, timestamp, id)` — `verify(...,
  id:)` in PHP, `verify_hmac(..., id=)` in the Python seed. A declared id
  header the delivery does not carry is refused as `delivery carried no id
  header`, never signed with a hole in it. Every two-argument payload
  written before this release is called exactly as before.

### Fixed

- **A first-only signature rule fails a whole secret roll.** `verifyDelivery`
  passed only the FIRST signature a header carried, so during Stripe's
  24-hour roll (or a Svix rotation) every delivery whose first `v1` came
  from the new secret was refused as `signature did not match` — which reads
  as a wrong secret, on a day the secret was just changed. Found by Fancy's
  review of the #11 design; the emitted parsers in weaver.agi collect every
  signature from the same change on.

## [0.8.1] - 2026-09-15

### Changed

- **`verifyDelivery` dispatches on a NAMED scheme kind and refuses one it does
  not know.** `HmacScheme` gains an optional `kind?: "hmac"`; absent still
  means HMAC, because every scheme written before 0.8.0 is one, and
  `"shared-token"` still goes to the token check — but any other value is now
  refused by name (`declares a verification scheme "jwt" this runtime does not
  know`) rather than verified as HMAC. From Fancy's alignment review of
  0.8.0: `"kind" in scheme` had made refusal-by-default depend on every future
  scheme remembering to declare a kind. Connectors compile unchanged.

## [0.8.0] - 2026-09-15

The declaration half of the subscription vocabulary (Tynn #15), so a
generated `subscription` trigger can say how its lease is built and how its
deliveries are verified, for the two providers that make it vocabulary:
Google Calendar `events.watch` and Microsoft Graph subscriptions. Additive
in both runtimes; `CONNECTOR_API_VERSION` stays at 1, because nothing a
connector must implement changed.

### Added

- **`LeaseDeclaration`** on `TriggerDescriptor.lease` (`LeaseDeclaration.php`
  with `ExpiresAtUnit`) — `expiresAtFrom` (a dotted path into the create or
  renew response), `expiresAtUnit` (`rfc3339` | `epoch-ms`; `EXPIRES_AT_UNITS`
  ships as data), `renewBeforeSeconds`, `renewOperation`.
- **`leaseFromResponse` / `SubscriptionLease::fromResponse`** — the one
  conversion from a provider's response to a `SubscriptionLease`. Refuses,
  naming the path, rather than guess: a missing or null path, digits under
  `rfc3339`, an instant under `epoch-ms`, a fractional epoch, an unknown unit.
  Stores the expiry in UTC at millisecond precision, fraction truncated. Both
  runtimes read `fixtures/lease-from-response/cases.json` (14 rows).
- **`SharedTokenScheme` and `verifySharedToken`** (`WebhookVerifier::verifySharedToken`)
  — verification by a token the provider echoes: in a header (Google's
  `X-Goog-Channel-Token`) or at a dotted body path where `[]` fans out over a
  batch and every item must match (Graph's `value[].clientState`). Fixed
  reasons a host can log on: `no shared token configured for this trigger`,
  `delivery carried no token`, `token did not match`, `delivery body is not
  JSON`. Both runtimes read `fixtures/shared-token/cases.json` (16 rows).
- **`ChallengeHandshake` and `handshakeResponse`**
  (`WebhookVerifier::handshakeResponse`) — Graph's `validationToken` echo on
  subscription creation, declared as data on the verification spec and
  answered by a pure function: `{status: 200, contentType: "text/plain",
  body}` or nothing when the request is not a challenge.
- **`WebhookVerificationSpec` is a union** of `HmacVerificationSpec` (the
  0.7.0 shape, unchanged, now with an optional `handshake`) and
  `SharedTokenVerificationSpec`; `verifyDelivery` dispatches on it and
  `isSharedTokenSpec` / `isSharedTokenScheme` narrow it. **What to do:** a
  connector that only CONSTRUCTS a spec compiles unchanged. A host that READS
  `verification.signatureHeader` off the spec must narrow first
  (`!isSharedTokenSpec(spec)`); `tsc` will say so.

### Fixed

- **PHP refused a Graph-shaped instant.** `SubscriptionLease::of` parsed the
  fraction with PHP's six-digit formats, so `2026-09-22T18:23:45.9356913Z`
  was `not a real instant` in PHP and a lease in TypeScript. Both runtimes now
  accept one to nine fractional digits and TRUNCATE to milliseconds before
  comparing, so a `state` boundary cannot fall between a microsecond PHP saw
  and a millisecond Node saw. (Fancy: the conformance suite gets a row for
  this.)
- `MimeMessage.php` had failed `pint --test` since 0.7.0, which is why the
  core's CI has been red on `main` since that release while the tag's publish
  run, which does not run pint, went green.

### Changed

- **The subscription-lease table is read from fancy-conformance 0.26.0**
  (`shared/subscription-lease`), through the package's own `runTable` in both
  runtimes, and `fixtures/subscription-lease/cases.json` is gone — it was the
  seed of that suite and landed there unchanged, so keeping it would have been
  a second table that agrees with the first until somebody edits one. Tests
  and dev-dependencies only; nothing a consumer installs moved.

## [0.7.0] - 2026-09-15

Two additions to the connector vocabulary, both approved by the owner on
2026-09-14 and both meeting the two-provider bar before shipping: the
subscription lease is for Google Calendar `events.watch` and Microsoft Graph
subscriptions; the MIME transform is for inbound email, provider-agnostic,
with Resend first.

### Added

- **`SubscriptionLease`** (`src/lease.ts`, `SubscriptionLease.php` with
  `LeaseState` and `LeaseAction`) — the duty a `subscription` trigger carries,
  as one value: the provider's expiry as an RFC 3339 instant, the connector's
  `renewBeforeSeconds`, and the `renewOperation` the host calls when due.
  `leaseState` says where it is (active / due / expired — both boundaries
  inclusive, expired wins) and `leaseAction` what the host does (none / renew /
  resync; a missed lease is resync, never a quiet re-create). Both runtimes
  read `fixtures/subscription-lease/cases.json`. A host runs ONE renewal
  scheduler for every expiring trigger instead of one per connector.
- **`parseMime` / `Mime::parse`** — raw MIME in, `headers`, `subject`,
  `messageId`, `text`, `html`, `parts` and `attachments` out, identical in both
  runtimes and held to the authored corpus under `fixtures/mime/` (CRLF and
  LF; folded headers; RFC 2047 B and Q words; quoted-printable and base64;
  nested multipart; RFC 2231 `filename*`; utf-8, us-ascii, iso-8859-1,
  iso-8859-15 and windows-1252 — any other charset leaves a part with no
  text). Attachments carry their bytes as base64. **What to do:** nothing
  unless you want them; neither touches an existing surface.

## [0.6.2] - 2026-09-14

### Fixed

- **Three remedies that could not be followed are gone, and a test now refuses
  any string that names a command, package or script that does not exist.**
  `ConnectorApiMismatch` for a connector behind the window told the reader to
  run `npx fancy-cli@latest add connector <id>` — there is no such command; it
  now says to move the connector to a release written for this core (upgrade
  its `-js`/`-php` package, or regenerate a vendored copy from that release).
  `index.ts` opened by naming `@particle-academy/fancy-connectors`, a package
  that was never published and whose vendored catalogue is retired (the owner,
  2026-09-14 — every connector is a generated package from the Fancy-Friends
  estate, and this core is Weaver's). And the banner `scripts/vendor.mjs`
  writes into every generated file said to re-run `php artisan flow:build`,
  which regenerates nothing; it now names `vendor.mjs` itself. **What to do:**
  nothing at runtime; a host carrying a vendored `_connector` copy regenerates
  it with `node scripts/vendor.mjs --target <dir>` on its next core update, and
  its drift check will say so.

## [0.6.1] - 2026-09-13

### Fixed

- **`ConnectorError` declares `attempts` and `idempotent` on its type.** A failed
  call has attached both since 0.5.0, but the class never declared them, so
  TypeScript refused `error.attempts` and the README taught a cast. They are
  `declare` fields: nothing changes at runtime, and an error that did not end a
  call still has no such property. **What to do:** nothing; a cast you added
  still compiles and can go.

## [0.6.0] - 2026-09-13

Additive only. **What a consumer must DO: nothing** — see each entry.

### Added

- **PHP: the exception a failed call throws now carries `attempts` and
  `idempotent`**, as the TypeScript error has since 0.1.0. `attempts` is every
  failed attempt of the call, in order, as `list<Attempt>`; `idempotent` is
  what the call declared. Without them a PHP host could see *what* failed but
  not whether a timeout went unretried because the connector is not idempotent
  or was retried until the budget ran out — which is the difference between
  *go and look* and *run it again*.

  Both are `null` on any exception that did not end a call — one you construct
  yourself, one from `HttpErrors::classify()`, and the classified exception
  chained as `getPrevious()`. Deliberately not `[]` / `false`, which would
  claim nothing was tried, or that the connector declared a retry unsafe.
  TypeScript is unchanged: there they stay absent.

  **What a consumer must DO: nothing.** Both are new trailing, optional
  constructor parameters on `ConnectorException` and
  `ConnectorRateLimitedException`, so existing `new …Exception(...)` calls,
  positional or named, keep working. A subclass of `ConnectorException` that
  declares its own constructor does not need to pass them.

### Changed

- **CI now runs `pint --test` on the PHP tree**, and the tree passes it. Pint
  was already a dev dependency and `composer lint` already called it, but no
  workflow did, so three files had drifted (`RenderRules.php`,
  `ServiceDescriptor.php`, `Socialite/SocialiteBridge.php`) — formatting only,
  no behaviour change.
- **Line endings are pinned to LF in `.gitattributes`.** A Windows clone with
  `core.autocrlf=true` checked every file out as CRLF, which made `pint --test`
  fail on nearly every PHP file locally while CI saw three, and made
  `scripts/vendor.mjs` generate a `_connector/` copy whose bytes depended on
  the machine it ran on. **What a consumer must DO: nothing** — the published
  files were already LF; only a checkout of this repository changes.

## [0.5.0] - 2026-09-13

### Fixed

- **A failed call arrived with no HTTP status, in both runtimes, on every
  host.** `classifyHttp()` / `HttpErrors::classify()` built the right error — a
  `ConnectorAuthError` with `status: 401` — and `deliver()` read its
  classification and dropped it: a `DeliveryOutcome` carried `attempts`,
  `gaveUp` and `kind`, never the error. So `failureFrom()` rebuilt the thrown
  error from the call context alone. The message still quoted the `401`; the
  `status` field was empty.

  It surfaced in `fancy-connectors`' scheduled Drift workflow, which asks each
  real provider to refuse an impossible credential and reads `error.status` to
  see the refusal. Bluesky, Mastodon and Telegram answered `401` and Discord
  `404` — exactly right — and all four probes reported *"the request failed
  before any status arrived"*, on all 25 runs since the workflow was added.

  A failed call now keeps what the provider said: **`status`**,
  **`providerCode`** (see Added), and the classified error itself as the
  standard **`cause`** (TS) / **`getPrevious()`** (PHP). Unchanged: the message,
  including the *go and look* wording of an ambiguous refusal, `kind`,
  `retryable`, and, in TypeScript, `attempts` and `idempotent`. Retry decisions
  are untouched — they read `kind`, which was always right.

  **What a consumer must DO: nothing**, unless you relied on `status` being
  empty (a host that read "no status" as "the provider never answered" now sees
  the number it should always have seen), or on the class — see Changed.

### Changed

- **The thrown class is now the one the failure was classified as**, in both
  runtimes, and the two runtimes now agree. A `401`/`403` throws
  `ConnectorAuthError` / `ConnectorAuthException`, a `429` throws
  `ConnectorRateLimited` / `ConnectorRateLimitedException` carrying the
  provider's `retryAfter`, and every other failure throws the class its `kind`
  names: `ConnectorTransient`, `ConnectorRequestError`, `ConnectorUnreachable`,
  `ConnectorAmbiguous` (and their `*Exception` twins).

  Why the specific class rather than status on a generic one: the table at the
  top of `errors.ts` / `ConnectorException.php` is the taxonomy's documented
  promise, and a host catching `ConnectorAuthError` to send someone to
  re-authenticate never received one from a call. `kind` cannot express that
  distinction — a rejected credential and a malformed request are both
  `rejected`, a throttle and a 5xx are both `refused-explicitly` — so it has to
  come from the classified error. And the two runtimes already disagreed:
  TypeScript threw a bare `ConnectorError`, PHP mapped by kind and so threw a
  `ConnectorRequestException` for a rejected credential and a
  `ConnectorTransientException` for a throttle, losing `retryAfter`.

  - **TypeScript — what to DO: nothing**, unless you compared
    `error.name === "ConnectorError"` or `error.constructor === ConnectorError`.
    Every new class extends `ConnectorError`, so `instanceof ConnectorError`
    still matches; use that. A 2xx whose body is not JSON now throws
    `ConnectorRequestError` (same `kind`, `rejected`), as PHP always did.
  - **PHP — BREAKING for one catch shape.** The exception classes are `final`
    siblings, so `catch (ConnectorRequestException)` written to see a rejected
    credential, or `catch (ConnectorTransientException)` written to see a
    throttle, **no longer catches it**. Add `ConnectorAuthException` /
    `ConnectorRateLimitedException` to that clause, or catch
    `ConnectorException` and branch on `kind()` / `status`. A clause catching
    `ConnectorException` needs nothing.

  The Fancy-Friends connector packages were checked before release: none
  catches these classes or reads `status`; they surface the message, which is
  unchanged.

### Added

- **`ServiceDescriptor.providerCodeFrom`** (both runtimes) — where a provider
  puts its OWN error code on a failed response, carried as
  `error.providerCode`. **Declared per service, never guessed**: Bluesky's
  `error` is a code (`"AuthenticationRequired"`), Mastodon's `error` is a
  sentence, Discord's code is an integer under `code`. A generic reader would
  publish Mastodon's sentence as a code. Undeclared, `providerCode` is absent.
  A string or an integer is carried; a blank string, anything else, or a
  **throw** leaves it absent — a reader choking on an HTML error page never
  turns an explicit `401` into an unclassified failure. Optional; nothing a
  connector declares has to change, so `CONNECTOR_API_VERSION` stays `1`.

  Before this, `providerCode` existed on both error classes and nothing
  anywhere set it.
- **`DeliveryOutcome.error`** — the last failure as it was thrown, absent when
  the call worked.
- TypeScript: `ConnectorError` and `ConnectorRateLimited` take a standard
  `ErrorOptions` third argument (`{ cause }`), and `classifyThrown()` now chains
  the original transport error as `cause`, as the PHP twin always passed it as
  `$previous`.
- PHP: `ConnectorRateLimitedException` takes a trailing `?Throwable $previous`,
  and `HttpErrors::classify()` a trailing `?string $providerCode`. Both are
  appended and optional.

## [0.4.0] - 2026-09-12

### Fixed

- **An idempotency key was fitted to the catalogue CEILING, never to the
  provider's own limit.** `MAX_KEY_LENGTH` / `MAX_IDEMPOTENCY_KEY_LENGTH` is 255
  — the widest any provider in the catalogue accepts. A provider declares its
  own, and the connector index carries it as `idempotencyMaxLength`; Discord's
  `discord_message` declares **25**.

  So a legitimate engine-derived key — `lane_<16 hex>:subject`, 29 characters —
  came back unshortened and the connector's own validation refused it:
  `message_create: idempotencyKey must be at most 25 characters`. The run failed
  at the node, and the only workaround available to a host was choosing a
  shorter run identity, which is a workflow-authoring decision being forced by a
  string length in a library.

  The subtle part is that nothing was malformed: the key was correct and the
  validation was correct. This package simply never asked how long the key was
  allowed to be.

  `keyFor(..., maxLength:)` in PHP and `{ maxLength }` in `IdempotencyOptions`
  now carry the provider's limit, and the smaller of it and the ceiling always
  applies — a descriptor claiming more than any provider accepts is one to
  distrust, not obey. The digest still makes the shortened key **stable across
  attempts**, which is the entire point of one: a key that varied per attempt
  would defeat the dedupe it exists to provide.

  A limit too small to carry `<head>~<digest>` yields the digest alone. That
  loses the greppable prefix, which is a real cost — but a key that is hard to
  trace still dedupes, while the alternative is a negative slice length.

  **Both runtimes had this, identically**, so the parity suite comparing them
  stayed green throughout. Agreement is not correctness, and that is the whole
  reason this needed an outside report to surface: it came from the connector
  lab, which hit it on Discord and worked around it by keeping its run key
  artificially short.

  Not a breaking change — the parameter is optional and omitting it preserves
  the previous behaviour exactly. It lands as a MINOR because callers that
  should pass a limit now can, and the connector emitters will.

## [0.3.1] - 2026-08-20

### Fixed

- **`CallOptions.mode` accepts `"auto"`.** It was typed `ConnectorMode`
  (`"fake" | "sandbox" | "live"`) while the value is handed straight to
  `resolveConnection`, which takes `RequestedMode`, and `resolveConnectorMode`
  gates on `requested && requested !== "auto"`. So `"auto"` was fully handled at
  RUNTIME and rejected by the TYPE.

  Not a corner case: `"auto"` is the `defaultConfig` of every connector node, so
  the most common value a caller holds was the one it could not pass. The reason
  it stayed hidden is that the workaround — omitting `mode` — is exactly
  equivalent, because `null`, `undefined` and `"auto"` all take the same branch.
  Nothing failed; it just could not be written.

  **What a consumer must DO:** nothing. This is a widening, so every call that
  compiled before still compiles. If you were omitting `mode` to route around
  it, you can now pass `"auto"` explicitly, which says what you meant.

  A test now pins the three-way equivalence, so if `null`, `undefined` and
  `"auto"` ever stop meaning the same thing that is a failure rather than a
  connector silently choosing a different estate.

  Reported by Weaver, found by compiling against the published artifact.

## [0.3.0] - 2026-08-19

### Fixed

- **`ECONNRESET` and `EPIPE` are `ambiguous`, not `unreachable`. This was a live
  duplicate-send hazard.** Both were listed as codes proving the request never
  left. They do not. A peer sends RST whenever it tears the connection down,
  *including after it has received and acted on the request but before the
  response comes back*; `EPIPE` is the same story from our side. Node surfaces
  the safe case and the unsafe case as the same code, so the code cannot carry
  the claim.

  Because `shouldRetry` returns true for `unreachable` **without consulting
  `idempotent`**, a reset produced up to three sends of a connector that had
  explicitly declared `idempotent: false`. For a consumer publishing to social
  networks that is a second public post that cannot be withdrawn.

  This is the same defect as the 5xx / thrown-transport split fixed earlier, and
  it contradicted this module's own stated rule -- *"an unknown failure treated
  as unreachable would be retried, and the one thing worse than a lost send is
  two sends nobody approved."* The two codes were standing exceptions to a rule
  that should have covered them.

  **What a consumer must DO:** nothing, if your connectors declare `idempotent`
  honestly -- the fix only removes retries that were never safe. If you have a
  connector marked `idempotent: true` that is not actually safe to repeat, this
  release does not save you; that field is still load-bearing. If you were
  relying on resets being retried for a genuinely idempotent connector, they
  still are: `ambiguous` retries when `idempotent: true`.

  `ECONNREFUSED`, `ENOTFOUND`, `EAI_AGAIN`, `EHOSTUNREACH` and `ENETUNREACH`
  stay `unreachable` -- they do prove nothing was delivered -- and a test now
  pins them there so the fix cannot overcorrect.

  Found by a consumer's conformance fixture disagreeing with the core on its
  first run, with a reproduction.

## [0.2.0] — unreleased

The reference consumer migrated five adapters onto `0.1.0`, ran its acceptance
suite, and filed four findings. All four were cases where the type or the
classifier was *safe* and still *wrong* — the hardest kind to notice from inside,
because nothing fails.

### Fixed

- **`classifyError` ignored the classification `httpFailure` attached.** It
  re-derived from scratch, found no error code, and answered `ambiguous`
  ("nobody can tell") for a `400` the provider had been explicit about.
  **This was never a retry bug** — `deliver()` reads `error.classified` first and
  only falls back — but a host that calls the exported classifier directly, which
  is a reasonable thing to do, was told nobody could tell. The **PHP twin already
  did this**, so the two runtimes disagreed. **What a consumer must do: nothing,
  unless you asserted the old answer.** If you pinned `classifyError` on an
  `httpFailure` to `ambiguous`, that assertion now reads `rejected` or
  `refused-explicitly` — which is the answer you wanted.

### Changed

- **BREAKING (types only): `ChainRef` is `object`, was
  `Record<string, string | number>`.** An ordinary interface does not satisfy an
  index signature unless it declares one, so `interface PostRef { uri; cid }` did
  **not** satisfy the old constraint — and the only other fix was to add an index
  signature to a type used across a codebase in order to please a generic used in
  one place. The reference consumer worked around it with `postChain<T & ChainRef>`
  and two `as unknown as` casts, and could not use `ChainOutcome<T>` in its own
  signatures at all. **What a consumer must do: delete the casts.** A constraint
  everyone casts past is not enforcing anything.

### Added

- **`SandboxKind` gained `restricted-reach`** — the fifth shape, and the
  dangerous one. A Meta app in Development Mode, an unaudited TikTok app that can
  only post `SELF_ONLY`: same credentials, same endpoints, same estate, and only
  the **audience** restricted. That is none of the previous four, and `none` —
  which is what it was being forced into — is actively wrong. It is the shape
  most likely to be mistaken for a sandbox, because it looks exactly like a
  successful post that nobody can see: `ok: true`, a real id, no audience.
- **`SandboxKind` gained `unverified`** — *nobody has checked yet*. A real state,
  and the type has to carry it: this is the field where being wrong sends someone
  to a live estate believing it is a test one, so "researched but not verified"
  must not be forced to pick one of the other five. A comment saying so is not a
  type.
- **`sandboxIsSelectable()` / `sandboxRefusal()`** (`SandboxKind::isSelectable()`
  / `->refusal()` in PHP). Auto-resolution no longer picks "sandbox" for anything
  that cannot be selected, and each refusal explains **its own** reason —
  collapsing the three into "no sandbox available" would hide the one that
  matters.
- **`providerProblems()`** — the sibling of `capabilityProblems()`, one level up.
  Reports `implemented: true` with `sandbox: "unverified"`, a `verify` that does
  not say what it **proves**, a `restricted-reach` provider whose summary never
  mentions reach, and empty fields or setup on something claimed to be
  implemented.
- **`ProviderAdapter.proves`** — what a verify does NOT cover, declared on the
  adapter as well as on each result, so a surface can say it *before* anyone runs
  the check.
- **`withResolvedLimit(rules, limit)`** — the supported way to resolve a
  per-connection limit. A Mastodon instance publishes its own `max_toot_chars`;
  baking a limit into a connector renders to 500 on an instance allowing 5000, or
  to 5000 on one allowing 500, and both fail silently. `undefined` keeps the
  declared limit, because *"I did not look"* is not *"there is no limit"* — and
  `null` is a real answer meaning **uncounted**.
- **`CREDENTIAL_SCOPES`, `SANDBOX_KINDS`, `PROBLEM_SEVERITIES`,
  `CANONICAL_METRICS`** — every string union that crosses a JSON boundary now
  ships as **data** as well as a type. The compiler cannot follow a type across
  JSON: when `scope` was renamed from `app`/`brand`, a consumer re-declaring the
  field shape on its client kept compiling and its `scope === "brand"` silently
  became never-true, so every credential field would have rendered as shared.
  (PHP had this for free — an enum is runtime data, and `tryFrom` fails loudly on
  a value nobody serves any more.)

## [0.1.0] — unreleased

First cut. Extracted and generalised from the `_connector` shared runtime in the
fancy-flow node marketplace, then rebuilt around the requirements in The Ripple
Effect's packager brief, which came from five adapters dry-verified against real
APIs.

The connector **catalogue** lives in `fancy-connectors` and releases on its own
clock; this package is the runtime it is written on.

### Added

- **Core runtime, TypeScript and PHP, with zero runtime dependencies in either
  ecosystem.** WebCrypto and `fetch` on Node; `hash()` and cURL behind a
  swappable `Transport` in PHP.
- **`delivery` — a four-way failure classification.** `unreachable` /
  `refused-explicitly` / `ambiguous` / `rejected`, with retryability a function
  of the kind **and** the connector's declared idempotency. An unrecognised
  error falls to `ambiguous`, never to safe.
- **`DeliveryDeclaration`** — `idempotent` + a cited `why` + `minIntervalMs` +
  `rateSource` (`documented` | `self-imposed`) + a dated `Citation`.
- **`seam` — `ProviderAdapter` and `Connector`**, deliberately separate, plus
  the written list of everything the package never owns: approval, liveness, the
  approved-bytes comparison, consent, second review, journals, credential
  storage.
- **`text`** — `measure(text, unit)` over graphemes / characters / UTF-8 bytes,
  and a `ByteRange` type producible only by a function that encoded the string.
- **`render`** — pure, versioned (version **inside** the payload hash), loss
  reported rather than applied, driven by a declarative `RenderRules` so most
  providers need no rendering code at all.
- **`chain`** — root fixed, parent advancing, with the post function as an
  argument so threading is testable without a live session.
- **`metrics`** — declared metric shapes, `compareShape()`,
  `capabilityProblems()`, and `reported()` so *absent stays absent* is a
  property of the code.
- **`probe`** — dry-verify against the real API with a deliberately invalid
  credential, per-provider `authStatuses`, a 2xx counted as a failure, and
  offline reported as **skipped** rather than failed.
- **`drift`** — API-drift *reporting*: a narrow projection of an OpenAPI
  document against the operations a connector actually calls, a recorded-shape
  fallback for the majority of providers that publish nothing, and `unchecked`
  as a first-class outcome that is never collapsed into `clean`.
- **Explicit-credentials resolution.** Credentials passed straight in bypass the
  connection registry entirely; an incomplete set is a loud failure rather than
  a silent fall-through.
- **`CONNECTOR_API_VERSION` and `assertConnectorApi`** (`ConnectorApi` in PHP) —
  the compatibility number that makes a separate release clock safe for a
  catalogue whose connectors ship as VENDORED source. It moves only when the
  surface a connector is written against moves, the window is the current
  version and the one before, and a mismatch names which side is behind rather
  than reporting "incompatible".

#### Two things the PHP core does differently, and why

- **A custom `Transport` must throw `TransportException`** — via
  `unreachable()`, `ambiguous()` or `fromCurlErrno()` — to get the *always safe
  to retry* case. PHP has no error-code vocabulary the way Node does, and
  matching on message text is not an option: it is localised and changes between
  HTTP-client versions. **What a consumer must do:** nothing if you use the
  bundled `CurlTransport`. If you bind your own, throw `TransportException`
  rather than a bare exception — a bare one is classified `Ambiguous`, which is
  conservative and correct but gives up the retry a refused connection deserves.
- **`RunIdentity` is bridged rather than implemented.** PHP interfaces are
  nominal, so `FancyFlow\Runtime\RunIdentity` — which matches the shape exactly —
  is not an instance of ours. `ForeignRunIdentity::adapt()` wraps any object
  carrying the five members, and every `Idempotency` entry point runs its
  argument through it. **What a consumer must do: nothing.** Pass `$ctx->run`
  straight in, exactly as the TypeScript side does.

### Fixed

- **An ambiguous failure was retried on a non-idempotent connector.** The
  runtime this was extracted from classified a thrown transport as
  `ConnectorTransient` with `retryable = true` and retried it twice. A thrown
  transport includes a timeout, which may be a request the provider already
  acted on — so any connector without an idempotency key could be retried into a
  silent double write. **What a consumer must do: nothing, unless you relied on
  that behaviour.** A connector that genuinely is safe to repeat now says so
  with `idempotent: true` and keeps its retries; everything else becomes
  conservative, which is the correct direction.
- **The sentence splitter broke URLs.** `splitToFit` treated every `.` as a
  sentence terminator, so `https://example.test/x` was a candidate break point
  and a link could land across two messages at a low limit. A terminator now
  only ends a sentence when whitespace or the end follows it. **What a consumer
  must do: nothing** — but any payload hash computed under the old splitting
  will differ, so an approval recorded against it will correctly refuse.
- **The core no longer imports a workflow engine.** The run identity used for
  idempotency keys is declared structurally, so `fancy-flow`'s `RunIdentity`
  satisfies it with no dependency in either direction and a host that has never
  heard of a workflow engine can implement it.

[Unreleased]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.6.0...HEAD
[0.6.0]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Particle-Academy/fancy-connector-core/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Particle-Academy/fancy-connector-core/releases/tag/v0.1.0
