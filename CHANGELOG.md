# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 2.3.1
### Changed
- 2.3.1 corrects the matched route rules of 2.3.0. Log output changes in both directions against 2.3.0:
  - Only a context of the router's shape is rewritten. In 2.3.0 every record with a string `request_uri` was rewritten.
    Any other record now keeps its raw `request_uri`, query values included.
  - Route values in the host are replaced too, label by label at `.`. The port stays.
  - Values of 1 to 3 characters are replaced where they equal a whole segment or a whole label. In 2.3.0 they stayed.
  - The rest of a changed segment or label keeps the bytes `A-Za-z0-9-._~!$&'()*+,;=:@`, and in the host also `[` and `]`.
    Any other byte becomes `%XX`. In 2.3.0 `rawurlencode()` also encoded `!$&'()*+,;=:@`.
  - A float route value is matched with a `.` under every locale.
    In 2.3.0 a locale with a decimal comma left the value in the path on PHP 7.
- Matched route records: `MatchedRouteRecordProcessor` (`paysera_logging_extra.processor.matched_route_record`) follows these rules now. They replace the rules of 2.3.0.
  It acts only on a context of the shape of Symfony's `Matched route "{route}".` record.
  That context holds a string `request_uri`, a string `route` and an array `route_parameters`.
  Any other record stays as it is.
  Since 2.3.0, a compiler pass runs the processor before every other processor of each logger.
  Since 2.3.0, the tag keeps priority 255 as a fallback for setups where the pass does not apply.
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

## 2.3.0
### Added
- Matched route records keep route and parameter names, not values. The new `MatchedRouteRecordProcessor` (`paysera_logging_extra.processor.matched_route_record`, tag `monolog.processor`) is on for every application and rewrites two context keys, such as those of Symfony's `Matched route "{route}".` record:
  - `request_uri`: scheme, host and port stay; a user name and password before the host are removed. In the path, every occurrence of a route parameter value becomes `{<key>}`: a whole segment, a run of segments or a part of a segment, so `/avatar/12345.jpg` of `/avatar/{userId}.jpg` becomes `/avatar/{userId}.jpg`. Only string and number values of 4 or more characters count, after a `/` at either end is trimmed, and only of keys that do not start with `_`. Segments are compared after `rawurldecode()`, and the rest of a segment that held a value is written encoded by `rawurlencode()`. Matches that overlap become one `{<key>}`, named by the longest value among them. Among equally long values, the one given first in `route_parameters` names it, on every PHP version. Each value is found in one pass over the path, so the time grows with the path length. After the first `?` every parameter name stays and every value becomes `[redacted]`. An item without a value, with or without `=` (Symfony's `Request::getUri()` writes a bare `?abc123` as `?abc123=`), stays only when its name is 1 to 40 letters, `_`, `.` or `-`; any other becomes `[redacted]`. An item whose value is only `=` signs becomes `[redacted]` as a whole.
  - `route_parameters`: the keys stay and every value becomes `[redacted]`, in nested arrays too. A `null` stays. Top-level keys that start with `_` keep their values; a `route_parameters` that is not an array becomes `[redacted]`. The path is compared with the original values before they are redacted.

  It acts on every record whose context holds a string `request_uri`, whatever its message or channel. Other context keys, the message and `extra` stay as they are.

## 2.2.1
### Fixed
- Backport of 3.6.0. Formatters write a Symfony security token (`TokenInterface`) or user (`UserInterface`) as its `class` and `user_identifier` only, at any depth of the context. Before, both were expanded property by property, so a logged token carried its credentials, its attributes and its user's password into the GELF and line output. The user identifier is read with `getUserIdentifier()`, or `getUsername()` before Symfony 5.3; an identifier containing `@` is written as `[email]`. A token with no user, an empty identifier and a getter that throws all write `user_identifier` as `null`, and the log call goes on. An uninitialized Doctrine proxy user is still written as its id, and a token holding one writes `user_identifier` as `null`, so logging never loads that user. Only identifiers containing `@` are masked; other identifiers are written as they are. `symfony/security-core` is not a runtime dependency: the types are matched by name.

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
