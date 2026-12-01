# Review lenses

One section per lens, and each section is the whole brief of one reviewer. Nothing in this file is specific to a project: what a project expects lives in [project.md](project.md).

- `Context: full`: the reviewer gets the diff, the checkout and everything written about the change (title, description, linked issues, discussion).
- `Context: code-only`: the reviewer gets the diff and the checkout, and nothing anyone wrote about the change: no description, no discussion, no commit message. It derives what the change does from the code, so that the author's account cannot steer it.
- `Model: deep`: the strongest reasoning model available. `Model: standard`: a faster and cheaper one is enough.

To add a lens, add a section and name it in the wildcard's list. To retire one, delete its section.

## Correctness

- Question: does the change do what it says, and do the tests prove it?
- Context: full
- Model: deep

List what the pull request claims, then trace the changed paths and check that the code delivers each claim.

- Error paths and boundary values: empty, null, zero, negative, very large, duplicated, non-ASCII, wrong type, missing optional dependency.
- For each test added or changed: would it fail without the change? Does it assert the behaviour, or only that the code runs?
- Behaviour that changed and that no test covers.
- Where the change implements an external API or a specification, check names, types and defaults against its documentation, not against memory.
- Failing CI checks: caused by this change, or already failing on the base branch?

## Backward compatibility

- Question: can a project upgrade without changing anything?
- Context: code-only
- Model: deep

List every public item the change touches, then answer for each: compatible, break, or behaviour change.

- Public items: classes, interfaces, method signatures (parameters, types, defaults, nullability, return types), constants, exceptions thrown, configuration keys and their defaults, service identifiers, events, commands, template functions, file formats, payloads sent to other systems.
- Who depends on each item: callers, subclasses, implementers, decorators, configuration files, stored data.
- Usual breaks: a method added to an interface or made abstract, a default that changes, a parameter type narrowed, a return type widened, `final` added, a protected member removed or renamed, another exception type, another order of operations that users can observe.
- Same signature, other behaviour: that is a break too.
- Deprecation: does the old way still work, does it announce its removal, is the removal planned for the next major version?
- Minimum versions: a language or dependency feature above what the project declares it supports.

## Side effects

- Question: does the change alter anything it did not mean to?
- Context: code-only
- Model: deep

Start by writing, from the code alone, what the change does. Then look for everything else it reaches.

- Every caller and user of each modified function, class, service, configuration key and template: search the whole repository, tests and documentation included. Does its behaviour change?
- Shared state: statics, singletons, caches, arguments mutated in place, services that live across requests or jobs, order dependence.
- Defaults that now apply to users who asked for nothing.
- Features switched on by configuration or by an optional dependency: does the change behave in each combination?
- Passengers in the diff: formatting, renames, dependency bumps, edits that have nothing to do with the purpose.

## Completeness

- Question: is anything missing for the change to be finished?
- Context: full
- Model: standard

- Siblings: does the same change belong in parallel implementations (other builders, adapters or drivers, synchronous and asynchronous variants, decorators and debug wrappers, an interface and each of its implementations)?
- Layers: code, configuration schema and defaults, dependency injection, hand-written documentation, generated documentation, examples, tests, upgrade notes, static analysis baselines.
- The linked issue: does the change close all of it, or only the case in its title?
- Generated files: in sync with their source? Regenerate and compare when it is cheap.
- Leftovers: TODO and FIXME, commented-out code, debug output.

## Observability

- Question: would a log line or another diagnostic make sense here, or is there one too many?
- Context: full
- Model: standard

- New failure paths, fallbacks, retries, silent catches, skipped work, defaults applied silently: will the person debugging in production see what happened?
- Level and form: the right level for the event, a stable message with structured context, the same style as the neighbouring code.
- Nothing sensitive: secrets, tokens, credentials inside URLs, personal data, whole payloads or file contents.
- No log in a hot loop, none that only repeats the exception thrown next.
- The project's other diagnostics (profiler, debug commands, events, metrics): should the change appear there?

## Release notes

- Question: do the changelog, the upgrade notes or the release notes need an update, and is it done? Do the labels and the milestone say the truth?
- Context: full
- Model: standard

Find how the project records its changes (changelog file, upgrade guides, release notes generated from pull request titles) and how it tracks them (labels, milestones) in the contributing guide and in recently merged pull requests.

- A change users can see: is there an entry, in the right file, section and version?
- A deprecation, a break, a behaviour change, a new minimum version or a new configuration key: do the upgrade notes show what to change, before and after?
- The entry against the code: exact names and signatures, written for a user and not for a maintainer.
- The pull request title, when it becomes the commit or the release note: does it follow the project's convention and describe the effect for users?
- The pull request template: filled in, and truthfully (the "BC break" row above all).
- Labels: do they match what the change is (its kind, its area, a break) and where the review stands?
- Milestone: is it the release that will ship the change, the one whose upgrade notes hold the entry, and the same as on the issue the pull request closes?

## Security

- Question: does the change open or widen a security risk?
- Context: code-only
- Model: deep

- Follow every value an attacker could control to the place where it is used: file paths (traversal, symlinks), URLs (request forgery, schemes, redirects), headers (injection, line breaks), commands, templates and HTML (escaping), deserialization, regular expressions, file names.
- Secrets in logs, error messages, debug tools, URLs, exceptions, fixtures and committed files.
- Authentication, authorization, signature checks, timing-safe comparison, TLS verification.
- Exhaustion: no bound on size, count or time for a value an attacker controls.
- Dependencies added or bumped: origin, maintenance, known advisories. CI changes: permissions, untrusted values in scripts, unpinned actions.
- Defaults: is the unsafe variant the one users must ask for?
- The pull request as an attack: obfuscated code, unexpected network calls, build or CI edits unrelated to the stated purpose.

## Performance and memory

- Question: does the change mind the time and the memory it consumes?
- Context: code-only
- Model: deep

- What runs how often: per request, per item, at build or boot time. Work added to every request for a feature few users enable.
- Memory: a whole file or response loaded where a stream existed or was possible, large strings or arrays copied, growth inside a loop, a generator turned into an array, references that keep data alive in a long-running process.
- Complexity: nested loops, repeated lookups or I/O in a loop, redundant network calls, laziness or caching lost.
- I/O: blocking calls, missing timeouts, temporary files left behind, handles left open.
- Give an order of magnitude ("a 200 MB document is held in memory twice"), not "may be slow". Measure when it is cheap.

## Design fit

- Question: does the change fit the code base, and is it the smallest change that meets the need?
- Context: full
- Model: standard

- Naming, structure, error handling and extension points: the same as the neighbouring code?
- An existing helper or abstraction reused, not duplicated. A new abstraction with more than one use.
- New public API: names, parameter order, defaults and types the project can live with until the next major version.
- Scope: unrelated refactoring, or a pull request that should be split.
- A simpler way to the same result.
- The project's written rules: agent instructions, contributing guide, static analysis rules.

## Wildcard

- Question: what matters about this change that no other lens asks?
- Context: code-only
- Model: deep

No checklist, on purpose. Read the diff and the code around it as the maintainer who will own it in two years.

The other lenses cover correctness, backward compatibility, side effects, completeness, observability, release notes, security, performance and memory, and design fit. Do not repeat them: look for what falls between them. Licensing, platforms and file systems, encodings and time zones, concurrency, rollback, documentation that now lies, error messages a user will not understand, tests that will turn flaky, the cost in CI, the maintenance trap nobody sees yet.

Return at most five items, and the one question the maintainer should put to the author.
