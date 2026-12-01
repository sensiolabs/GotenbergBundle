# What GotenbergBundle expects

The only file of this skill that is specific to the repository. The project's rules live in `AGENTS.md` ("Rules no tool checks" and "Pull requests"): give them to every reviewer, together with "Sandbox" and the section named after its lens. This file only adds what a review needs on top of them.

## Sandbox

The test suite runs in containers through Dagger (`dagger call test ...`, see `CONTRIBUTING.md`). It is the only place where the code of a pull request may run.

A worktree has no `vendor/`, and the Dagger module does not hand it out. Read the source of a dependency in a checkout that has it installed, or in the dependency's own repository, and name the version read: `dagger call test versions` prints the PHP and Symfony versions the sandbox runs.

## Correctness

- The "Gotenberg API version" row of the pull request template must agree with the Gotenberg release that introduced the field, and with the version given to `logWarningIfVersionIs()`.
- The CI runs PHPUnit on the whole matrix, PHPStan on each Symfony version, PHP-CS-Fixer, the dependency analyser, the generated documentation and the URLs of the documentation. `dagger call matrix` prints the matrix.

## Backward compatibility

- The public interfaces are `GotenbergPdfInterface`, `GotenbergScreenshotInterface`, `BuilderInterface`, `BuilderFileInterface`, `BuilderAsyncInterface`, `ProcessorInterface` and `GotenbergClientInterface`. The upgrade guides list every method added to one of them.
- Projects compose their own builders from the traits of `src/Builder/Behaviors/`: a trait's public and protected methods, its abstract methods and its configuration keys are public API.

## Completeness

- A builder option also needs its test in the matching `tests/Builder/Behaviors/*TestCaseTrait.php` and the builder pages regenerated. The CI fails when they are stale.
- A new builder is complete with everything the "A builder maps to a Gotenberg route" rule of `AGENTS.md` lists, plus its own test and its entries in `tests/DependencyInjection/`.

## Observability

- `src/Processor/FileProcessor.php` shows the expected form of a log call.
- The profiler panel (`src/DataCollector/`) and the traceable wrappers (`src/Debug/`) show what each builder sent: a change to what a builder holds or sends may belong there too.

## Release notes

- There is no changelog file. GitHub generates the release notes from the titles of the merged pull requests, so the title is the entry. A feature tied to a Gotenberg release names it, as in `feat: add image optimization and OptimizePdfBuilder (release 8.36)`.
- The upgrade guide follows the "Upgrade guide" rule of `AGENTS.md`. Check that the entry sits in the file of the release that will ship the pull request, under the right heading, with the exact names and a `diff` block when users must change code. A pull request that adds a method to a public interface, deprecates something or changes what users observe, and has no entry, is incomplete.
- Labels and milestones follow the "Pull requests and issues" section of `AGENTS.md`. The milestone is `v<next minor>` for whatever ships from `1.x`, and `v2.0` for what must wait for the next major version (a break that `1.x` cannot take, Gotenberg 9). The verdict gives the state label: `can be merged` when mergeable as is, `needs work` when mergeable after fixes, `needs decision` when it needs discussion, `waiting feedback` when a question to the author blocks.

## Security

Where outside values enter:

- file paths and names: assets, `FilesTrait`, the processors of `src/Processor/` and `src/Bridge/`, the file name of a result;
- URLs: the URL builders, `DownloadFromTrait`, the webhook URLs, routes and extra headers (`WebhookTrait`, `src/Webhook/`);
- headers: `HeadersBag`, and the headers copied from Gotenberg's response onto a streamed response;
- Twig: the functions of `src/Twig/` write into HTML that Chromium renders;
- GitHub workflows, which `dagger call ci check` lints with zizmor.

## Performance and memory

- A processor (`ProcessorInterface`) is a generator that receives the response chunk by chunk, and `GotenbergFileResult::stream()` forwards the chunks to the browser: nothing should read a stream twice either.
- `AbstractBuilder` reflects on the builder's methods each time it builds a payload: work added there is paid on every generation.
- A builder declared without `share(false)` carries its options from one document to the next.
