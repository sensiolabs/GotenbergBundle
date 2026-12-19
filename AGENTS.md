# AGENTS — GotenbergBundle

A Symfony bundle that talks to the [Gotenberg](https://gotenberg.dev) API to generate PDFs and screenshots from URLs, HTML, Markdown, Office documents and existing PDFs. `README.md` and `docs/` are written for users, `CONTRIBUTING.md` for contributors: this file only adds what an agent cannot guess from the code.

## Ground rules

- `1.x` is the stable branch and supports Gotenberg 8 only: a change stays backward compatible, and as small as the need allows.
- Gotenberg 9 belongs to `2.x`. Whether `2.x` keeps any compatibility with Gotenberg 8 is not decided: ask before assuming either way.
- The code runs on every version `composer.json` allows, the oldest PHP and Symfony included.
- Tests, static analysis, code style and documentation all run in containers through [Dagger](https://docs.dagger.io/install): no `vendor/bin` shortcut.
- English in code, comments, commit messages, branch names and pull requests. Talk to the user in their own language.

## Where things are

| Path                                           | What                                                                                                  |
|------------------------------------------------|-------------------------------------------------------------------------------------------------------|
| `src/Builder/Pdf/`, `src/Builder/Screenshot/`  | One builder per Gotenberg route.                                                                      |
| `src/Builder/Behaviors/`                       | The traits that hold the options. Builders are composed from them, the ones users write too.          |
| `src/NodeBuilder/`, `src/DependencyInjection/` | The configuration tree, built from the `#[WithConfigurationNode]` attributes of the options.          |
| `config/`                                      | Service definitions. A builder is declared with `share(false)`: one instance per document.            |
| `src/Processor/`, `src/Bridge/`                | What becomes of a generated file: streamed, saved, uploaded.                                          |
| `src/Debug/`, `src/DataCollector/`             | The traceable wrappers and the profiler panel.                                                        |
| `src/Test/`                                    | Helpers shipped to users for their own tests (`docs/testing.md`).                                     |
| `tests/Builder/Behaviors/`                     | One `*TestCaseTrait` per behaviour trait, used by the test of every builder that has the trait.       |
| `docs/`                                        | User documentation. The builder pages are generated.                                                  |
| `.dagger/`                                     | The Dagger module that the CI runs.                                                                   |

## Commands

Run `dagger develop` once, then:

- `dagger call test phpunit`, with `--filter <name>` for a single test
- `dagger call test phpstan`
- `dagger call test validate-dependencies`
- `dagger --auto-apply call php-cs-fixer fix`
- `dagger --auto-apply call generate-docs`
- `dagger call test all`: PHPUnit, PHPStan and the dependency check on the latest stable Symfony
- `dagger call test --symfony-version '6.4.*' --php-version '8.1' all`: the same on the oldest Symfony and PHP
- `dagger call tests-matrix all`: the whole matrix, which is slow

`php-cs-fixer fix` and `generate-docs` return a change set, which `--auto-apply` writes to the working tree without asking. `CONTRIBUTING.md` lists the other functions and their flags.

Before committing: `dagger --auto-apply call php-cs-fixer fix`, `dagger --auto-apply call generate-docs`, then `dagger call test all`, plus `dagger call test validate-url-doc` when a URL changed in a docblock or in the documentation.

A fresh worktree has no `vendor/`, and the Dagger module does not hand it out. To read the source of a dependency, use a checkout that has it installed or the dependency's own repository, and name the version read.

## Rules no tool checks

- **Backward compatibility.** A public method, a configuration key, a default value or the protected member of a trait keeps working. Deprecate with `trigger_deprecation('sensiolabs/gotenberg-bundle', '<version>', '…')`, keep the previous behaviour, remove in the next major version. A method added to a public interface is a break for whoever implements it.
- **Upgrade guide.** Whatever asks users to act goes in `UPGRADE-<next minor>.md`, the minor after the latest `v*` tag: a break, or a method added to a public interface, under "Breaking changes", a deprecation under "Deprecations", a fix that changes what users observe under "Bug Fixes". Name the exact classes and methods, and show what to change in a `diff` block. When the file does not exist yet, create it on the model of the previous one.
- **An option maps to a Gotenberg form field.** Check its name, type and default against the Gotenberg page its `@see` links to. It carries an `@example`, `#[WithConfigurationNode]` for its configuration key, a `#[NormalizeGotenbergPayload]` normalizer, and `logWarningIfVersionIs()` when it needs a minimum Gotenberg version.
- **A builder maps to a Gotenberg route.** It has its `ENDPOINT`, its service in `config/builder_pdf.php` or `config/builder_screenshot.php` (with `share(false)`), a `registerBuilder()` call in `SensiolabsGotenbergBundle`, its method on `GotenbergPdfInterface` or `GotenbergScreenshotInterface`, on the implementation and on the traceable wrapper of `src/Debug/`, and its page in `docs/`.
- **Generated documentation.** The builder pages of `docs/pdf/` and `docs/screenshot/` come from `dagger --auto-apply call generate-docs`: the whole page, or the part below `<!-- AUTO-GENERATED:START -->`. Change the docblock and regenerate, never edit the output.
- **Streaming.** A document travels chunk by chunk through generators: nothing loads a whole document in memory.
- **Logger.** It is optional, so every call is null-safe: `getLogger()?->…` in a builder, `$this->logger?->…` in a processor, which receives it through its constructor. PSR-3 placeholders and a context array.
- **No `assert()`.** Narrow a type by restructuring the code, or with `instanceof` and a `LogicException`.
- **PHPStan ignores.** One that depends on the Symfony version goes in `phpstan-<major.minor>.dist.neon`. An ignore that no longer matches must keep failing.
- **Markdown.** One paragraph or list item per line, no hard wrap.

## Pull requests and issues

- Labels and milestone are the maintainers' to set. A kind: `bug`, `enhancement`, `documentation` or `question`. A state: `needs review`, `needs work`, `needs decision`, `waiting feedback` or `can be merged`. The milestone of the release that will ship the change: `v<major>.<minor>`, the same on a pull request and on the issue it closes.
- The title becomes the release note: `feat:`, `fix:`, `docs:` or `ci:`, an optional scope, then the effect for users.
- Fill in the template truthfully, the "BC break" row above all.
- A pull request is complete with tests for what changed, the documentation regenerated and the upgrade guide updated when users must act.
- `CONTRIBUTING.md` explains who gets the credit when a maintainer pushes on a contributor's pull request.

## Skills

- Agent skills live in `.agents/skills/<name>/SKILL.md`, in the [Agent Skills](https://agentskills.io) format: written in English, for any agent.
- `pr-review`: review a pull request privately, one lens at a time, then offer the fixes in a dedicated worktree.
- `issue-triage`: check whether an issue is confirmed, incomplete, already fixed or something else, then offer the fix in a dedicated worktree.
- `gotenberg-release`: read the changelog of a Gotenberg release and implement what the bundle misses, in a dedicated worktree.
- `add-fields`: add form fields to existing Gotenberg routes, including configuration, normalization and tests.
- `new-pdf-engine-builder`: implement a new PDF engine route, including service registration, tracing, tests and documentation.
- None of them writes anything on GitHub unless the user asks.
- Claude Code only reads `.claude/skills/`: link a skill there with `mkdir -p .claude/skills && ln -s ../../.agents/skills/<name> .claude/skills/<name>`.
