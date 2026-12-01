# What GotenbergBundle expects

The only file of this skill that is specific to the repository. The project's rules live in `AGENTS.md`.

## Sandbox

Everything runs in containers through Dagger. `dagger call test phpunit --filter <name>` runs one test, and the other commands are in `AGENTS.md`. No test talks to a running Gotenberg: a test asserts the request a builder sends, so it cannot prove what Gotenberg renders.

The reporter's entry point is the container: `tests/Functional/` boots a kernel with the bundle, and `kernel.debug` decides whether the builders are wrapped by the traceable ones of `src/Debug/`.

A worktree has no `vendor/`, and the Dagger module does not hand it out. Read the source of a dependency in a checkout that has it installed, or in the dependency's own repository, and name the version read.

## What a report should hold

The bug template (`.github/ISSUE_TEMPLATE/bug.yaml`) asks for a description, the Gotenberg version, the bundle version and a reproducer, which may be the curl command copied from the HttpClient profiler panel. A report is `incomplete` when the missing piece is the one the check needs: most often the builder calls or the configuration, the Gotenberg version, or the message and status Gotenberg answered with.

## Versions and branches

- `1.x` supports Gotenberg 8 only. Gotenberg 9 belongs to `2.x`: a report about Gotenberg 9 is not a bug of `1.x`.
- Released versions are the `v*` tags. The reported bundle version tells which tag to try.
- Options warn when the running Gotenberg is older than the release that introduced them (`logWarningIfVersionIs()`): a report may be a version mismatch.

## Where the cause may be

- **The bundle**: what a builder sends. Compare the payload with the form fields the Gotenberg documentation lists for that route, at the reporter's Gotenberg version. `src/Test/` and the `tests/Builder/` test cases show how to assert a payload.
- **Gotenberg, Chromium or LibreOffice**: the bundle sends the right request and the output is still wrong. Check Gotenberg's documentation, its releases and its issues (`gh issue list -R gotenberg/gotenberg --state all --search "<words>"`). The verdict is `upstream`.
- **The reporter's project**: assets that Gotenberg cannot reach, a Twig template, the `sensiolabs_gotenberg` configuration (`docs/configuration.md`), a webhook URL that Gotenberg cannot call back.

## Labels and milestone

They follow the "Pull requests and issues" section of `AGENTS.md`. The verdict gives the labels:

| Verdict                    | Labels                                |
|----------------------------|---------------------------------------|
| confirmed                  | `bug`                                 |
| incomplete                 | `waiting feedback`                    |
| duplicate                  | `duplicate`                           |
| works as designed          | `invalid`                             |
| upstream                   | `invalid`, or `wontfix`               |
| feature request, valid     | `enhancement`                         |
| feature request, rejected  | `wontfix`                             |
| question                   | `question`, plus `documentation` when the documentation has a gap |
| a maintainer must choose   | `needs decision`                      |

The milestone is `v<next minor>` when the fix ships from `1.x`, `v2.0` when it must wait for the next major version (a break that `1.x` cannot take, Gotenberg 9), and none while nothing is planned. An issue and the pull request that closes it carry the same one.

## Where a fix goes

- A test for a builder option lives in the matching `tests/Builder/Behaviors/*TestCaseTrait.php`, a test for one builder in `tests/Builder/Pdf/` or `tests/Builder/Screenshot/`.
- A fix on `1.x` stays backward compatible, and as small as the need allows.
- A fix that changes what users observe gets its entry under "Bug Fixes" in the upgrade guide, as the "Upgrade guide" rule of `AGENTS.md` describes.
