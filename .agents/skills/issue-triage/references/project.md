# What GotenbergBundle expects

The only file of this skill that is specific to the repository. `AGENTS.md` holds the project's rules, its commands, its branch policy and its labels: this file only adds what a triage needs on top of them.

## Reproducing

- `dagger call test phpunit --filter <name>` runs one test.
- No test talks to a running Gotenberg: a test asserts the request a builder sends, so it cannot prove what Gotenberg renders.
- The reporter's entry point is the container: `tests/Functional/` boots a kernel with the bundle, and `kernel.debug` decides whether the builders are wrapped by the traceable ones of `src/Debug/`.
- Released versions are the `v*` tags: the reported bundle version tells which one to try.

## What a report should hold

The bug template (`.github/ISSUE_TEMPLATE/bug.yaml`) asks for a description, the Gotenberg version, the bundle version and a reproducer, which may be the curl command copied from the HttpClient profiler panel. A report is `incomplete` when the missing piece is the one the check needs: most often the builder calls or the configuration, the Gotenberg version, or the message and status Gotenberg answered with.

## Where the cause may be

- **The bundle**: what a builder sends. Compare the payload with the form fields the Gotenberg documentation lists for that route, at the reporter's Gotenberg version. `src/Test/` and the `tests/Builder/` test cases show how to assert a payload.
- **A version mismatch**: an option warns when the running Gotenberg is older than the release that introduced it (`logWarningIfVersionIs()`), and a major version of Gotenberg that the reported branch does not support is not a bug of that branch.
- **Gotenberg, Chromium or LibreOffice**: the bundle sends the right request and the output is still wrong. Check the documentation, the releases and the issues of the `gotenberg/gotenberg` repository. The verdict is `upstream`.
- **The reporter's project**: assets that Gotenberg cannot reach, a Twig template, the `sensiolabs_gotenberg` configuration (`docs/configuration.md`), a webhook URL that Gotenberg cannot call back.

## Labels and milestone

The verdict gives the labels:

| Verdict                    | Labels                                                             |
|----------------------------|--------------------------------------------------------------------|
| confirmed                  | `bug`                                                              |
| incomplete                 | `waiting feedback`                                                 |
| duplicate                  | `duplicate`                                                        |
| works as designed          | `invalid`                                                          |
| upstream                   | `invalid`, or `wontfix`                                            |
| feature request, valid     | `enhancement`                                                      |
| feature request, rejected  | `wontfix`                                                          |
| question                   | `question`, plus `documentation` when the documentation has a gap |
| a maintainer must choose   | `needs decision`                                                   |

The milestone is the one of the next minor version when the fix ships from the stable branch, the one of the next major version when it must wait for it, and none while nothing is planned.

## Where a fix goes

A test for a builder option lives in the matching `tests/Builder/Behaviors/**/*TestCaseTrait.php`, a test for one builder in `tests/Builder/Pdf/` or `tests/Builder/Screenshot/`.
