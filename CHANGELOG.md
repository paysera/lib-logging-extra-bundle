# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 3.8.0
### Added
- The inbound trace ID can be forwarded on outgoing REST calls with `trace_id_forwarding.enabled: true`.
  It is off by default, so an upgrade alone changes nothing.
  - It registers the `TraceIdMiddleware` of each installed REST client library that has one:
    `evp/lib-rest-client-common` 4.3 or later and `evp/lib-rest-client-middleware` 1.1 or later.
  - The bundle adds `Paysera-Trace-Id` only when the inbound request carried a valid one.
    Nothing is added after the value is reset at the end of an iteration.
  - The container build fails when it is on and neither library can forward,
    or when `enabled` comes from an environment variable.
  - There is no host allow-list: a client factory that points at an external partner sends the header too,
    unless the application excludes it. See "Forwarding to other services" in the README.

## 3.7.1
### Fixed
- Matched route records: a float route value is matched with a `.` under every locale.
  In 3.7.0 a locale with a decimal comma left the value in the path on PHP 7.4.
- The 3.7.0 entry and the README say more exactly what stops matching: only a replaced value.
  They also say that the value of a custom `{_token}` can stay in the path.

## 3.7.0
### Changed
- Matched route records keep route and parameter names, not values.
  The new `MatchedRouteRecordProcessor` (`paysera_logging_extra.processor.matched_route_record`) is on for every application.
  It acts only on a context of the shape of Symfony's `Matched route "{route}".` record.
  That context holds a string `request_uri`, a string `route` and an array `route_parameters`.
  Any other record stays as it is.
  A compiler pass runs the processor before every other processor of each logger.
  The tag keeps priority 255 as a fallback for setups where the pass does not apply.
  - `request_uri`: the scheme and the port stay. A user name and password before the host are removed.
    - Host and path: a route parameter value becomes `{<key>}`. The path is split into segments at `/`.
      The host is split into labels at `.`.
    - A value of 4 or more characters is replaced wherever it occurs.
      It may be a whole segment, a run of segments or a part of a segment.
      So `/avatar/12345.jpg` of `/avatar/{userId}.jpg` becomes `/avatar/{userId}.jpg`.
    - A value of 1 to 3 characters is replaced only where it equals a whole segment or a whole label.
      So `/cards/123` becomes `/cards/{id}`, but `1` stays in `/v1/items/a1b`.
    - For the host `{tenant}.example.com`, `acme-corp.example.com` becomes `{tenant}.example.com`.
    - Only string and number values count, after a `/` at either end is trimmed. An empty value counts for nothing.
      Values of keys that start with `_` do not count, so the value of a custom `{_token}` can stay in the path.
    - Segments and labels are compared after `rawurldecode()`, as the router decodes them.
    - The rest of a segment or label that held a value is written again.
      A byte stays when it is a letter, a digit or one of `-._~!$&'()*+,;=:@`, and in the host also `[` or `]`.
      Any other byte becomes `%XX` in uppercase. So `/users/12345,x` becomes `/users/{id},x`.
    - Segments and labels without a value keep their original form.
    - Matches that overlap become one `{<key>}`, named by the longest value among them.
      Among equally long values, the one given first in `route_parameters` names it, on every PHP version.
      A value that also matches other text of the host or path replaces that text too.
    - Each value is found in one pass over the host and the path, so the time grows with their length.
    - Query: after the first `?` every parameter name stays and every value becomes `[redacted]`.
      An item without a value may be written with or without `=`.
      It stays only when its name is 1 to 40 letters, `_`, `.` or `-`. Any other such item becomes `[redacted]`.
      An item whose value is only `=` signs becomes `[redacted]` as a whole.
  - `route_parameters`: the keys stay and every value becomes `[redacted]`, in nested arrays too. A `null` stays.
    Top-level keys that start with `_` keep their values.

  Other context keys, the message and `extra` stay as they are.
  The processor is always on, and no option switches it off.
  Dashboards and alerts that match a replaced value of `request_uri` or `route_parameters` in this record stop matching.

## 3.6.0
### Changed
- Formatters write a Symfony security token (`TokenInterface`) or user (`UserInterface`) as its `class` and `user_identifier` only, at any depth of the context. Before, both were expanded property by property, so a logged token carried its credentials, its attributes and its user's password into every formatter's output (stdout JSON, GELF, line). Symfony's authenticator manager logs the token on every successful login. The user identifier is read with `getUserIdentifier()`, or `getUsername()` before Symfony 5.3; an identifier containing `@` is written as `[email]`. A token with no user, an empty identifier and a getter that throws all write `user_identifier` as `null`, and the log call goes on. An uninitialized Doctrine proxy user is still written as its id, and a token holding one writes `user_identifier` as `null`, so logging never loads that user. Only identifiers containing `@` are masked; other identifiers are written as they are. `symfony/security-core` is not a runtime dependency: the types are matched by name.

## 3.5.0
### Added
- Record a request-spanning `trace_id` log field, distinct from the per-hop `correlation_id`. It works with no configuration: `TraceIdListener` reads the `Paysera-Trace-Id` header the public gateway stamps on every inbound request into a `TraceIdProvider`, and `TraceIdProcessor` writes it onto every log line — so a service only bumps the library to become traceable, with no provider code of its own. The incoming header is untrusted and validated in `TraceIdProvider::setTraceId()` (mirroring `ParentCorrelationIdProvider`): values that are empty, longer than 200 characters (Sentry's tag-value limit), or contain characters outside `[A-Za-z0-9._-]` are ignored, so a hostile header cannot inject control characters or bloat log lines and Sentry tags. Requests without the header (and console commands) carry no `trace_id` field, and the id is reset between reused iterations of a long-running process (PHP-FPM, RoadRunner) so it cannot leak across requests. `trace_id` is also promoted to a searchable Sentry tag (`context.tags.trace_id`), mirroring `correlation_id`, so a request can be filtered by it in Sentry as well as in Graylog/VictoriaLogs. The existing correlation-id mechanism is unchanged. `IterationEndListener` takes the `TraceIdProvider` as an optional fourth constructor argument, after the existing ones, so code wiring the listener manually keeps working unchanged (it just resets no trace id).
- `StdoutJsonFormatter` hoists `trace_id` and `parent_corr_id` out of `extra` to the top level next to `correlation_id`, and drops all three only as a last resort when a record exceeds the byte cap. Oversize records are mostly exception dumps, so keeping these ids nested under `extra` would discard them exactly where a request most needs to stay traceable — and `parent_corr_id` carries the same cross-hop importance as `correlation_id` and `trace_id`. Graylog is unaffected — `GelfMessageFormatter` already emits `extra` keys unprefixed, so all three land there as normal additionals.

## 3.4.1
### Fixed
- `ExceptionMessageParser` now uses the improved split regex from the canonical parser in `evp/lib-application-logging-bundle` 8.9.1/7.9.1 (`/^(.*?[Ee]xception.*?) in \//`), so both bundles split exception-shaped messages identically. The short `message` is cut at the first ` in /` file path instead of the first word `in`, so tails like `in state NEW`, `in driver: ...` or SQL `IN (...)` are no longer dropped from the headline (previously e.g. every `An exception occurred in driver: ...` collapsed to `An exception occurred`). `Exception` matches with a capitalized or lowercase first letter (`[Ee]xception`), and the ` in /` delimiter is case-sensitive, so SQL `IN /...` fragments are not split points. Messages without a `/`-prefixed file path (including prose that merely mentions an `*Exception*` class) are now left unsplit and emit no `full_message`.

## 3.4.0
### Added
- Added `StdoutJsonFormatter` (service `paysera_logging_extra.formatter.stdout_json`) — a compact one-object-per-line JSON formatter for stdout, collected by VictoriaLogs. It mirrors the canonical `StdoutJsonFormatter` from `evp/lib-application-logging-bundle`: same field set and order (`timestamp`, `application_name`, `channel`, syslog `level` (DEBUG=7 … EMERGENCY=0), `level_name`, `message`, optional `full_message`, `context`, `extra`, `correlation_id`), exception-shaped messages split into a short `message` + raw `full_message` (via `ExceptionMessageParser`), correlation id hoisted from `extra`, and a 32766-byte cap. Oversize records stay single-line, are flagged `truncated`, and are shrunk by dropping `full_message`, then `context`/`extra`, then truncating `message` UTF-8-safely, and finally dropping `correlation_id` so the cap always holds. Opt in by wiring a `php://stdout` handler with this formatter into the existing `graylog_failsafe` `whatfailuregroup` (see README). Existing GELF/Graylog behaviour is unchanged.
- `ExceptionMessageParser` matches exception headlines case-insensitively, so standard PHP class names (`RuntimeException`, `PDOException`, `LogicException`, …) are split into a short `message` + raw `full_message`. This is a deliberate deviation from the canonical parser in `evp/lib-application-logging-bundle`, which only matches a lowercase `exception` and therefore emits those messages unsplit and without `full_message`.

## 3.3.2
### Security
- Validate the parent correlation ID in `ParentCorrelationIdProvider::setParentCorrelationId()` — the single place the invariant is enforced for every caller. Values that are empty, longer than 128 characters, or contain characters outside `[A-Za-z0-9._-]` are ignored, so a hostile `Paysera-Correlation-Id` header cannot inject control characters or bloat log lines and Sentry tags

### Fixed
- Reset the parent correlation ID at the start of every main HTTP request so a value captured on a previous request cannot leak into a later one handled by the same reused process (e.g. RoadRunner)

## 3.3.1
### Changed
- Renamed the parent correlation ID log field from `parent_correlation_id` to `parent_corr_id` to match the settled access-log format

## 3.3.0
### Added
- Added `ParentCorrelationIdProvider` for extracting parent correlation ID from incoming request headers
- Added `ParentCorrelationIdListener` for capturing parent correlation ID on kernel request
- Added `ParentCorrelationIdProcessor` for appending parent correlation ID to log records
- Registered parent correlation ID services in DI configuration

## 3.2.1
### Fixed
- Changed versions for graylog2/gelf-php

## 3.2.0
### Added
- Support the newer version of graylog2/gelf-php for 8.4 php

## 3.1.0
### Removed
- Removed support for PHP 7.2 version

### Fixed
- Fixed CI by adding ignored PHP and Symfony version matrix
- Fixed Monolog library support in all PHP and Symfony version ranges

## 3.0.0
### Changed
- Supporting version of sentry/sentry-symfony to ^5.3 
### Fixed
- Dependency on abandoned php-http/message-factory
### Removed
- Symfony 3 supporting

## 2.2.0
### Added
- Added Symfony ^6 support.

## 2.1.1 - 2023-04-13
### Fixed
- Fix support for Symfony 5.x

## 2.1.0 - 2023-03-29
### Added
- Added Symfony ^5 support.

## 2.0.0 - 2023-03-09
### Added
- PHP 8 support

## 1.0.2 - 2022-08-30
### Fixed
- Fixing deprecation error in symfony versions above 4.2

## 1.0.1 - 2021-03-18
### Changed
- Removed strict types in `FormatterTrait` method parameters, allowing for `monolog/monolog:^1.24` compatibility

## 1.0.0 - 2020-03-13
### Added
- Added `Paysera-Correlation-Id` header to response containing current request's correlation id
