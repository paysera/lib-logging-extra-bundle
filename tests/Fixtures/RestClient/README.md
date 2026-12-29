# REST client stand-ins

Stand-ins for the REST client classes this bundle uses. `tests/bootstrap.php` loads each one only when
the actual class is not installed, because the public CI cannot install these libraries.

| Directory | Library | Matches version |
|---|---|---|
| `Common/` | `evp/lib-rest-client-common` | 4.12.0 |
| `Middleware/` | `evp/lib-rest-client-middleware` | 1.2.0 |

CI does not notice a change in either library. When a new version changes these classes, update the stand-ins
and the version above, and run the test suite with the actual libraries installed.
