# Contributing to GotenbergBundle

Thank you for your interest in contributing to GotenbergBundle!


Your support helps make this project better for everyone.

## How to Contribute

### Report Issues

Found a bug or have a feature request? [Open an issue](https://github.com/sensiolabs/GotenbergBundle/issues) to let us
know.

### Submit Pull Requests

* Fork the repository.
* Create a new branch for your changes.
* Ensure your code follows the existing style and includes tests if applicable.
* Submit a pull request with a clear description of your changes.
* Update the correct `UPGRADE-*.md` file if it introduces new deprecations, BC breaks or anything that may require changes on developers side.

### Credit

A maintainer may push commits onto your pull request (update on the base branch, review fixups, `UPGRADE-*.md` entry…) instead of asking you for another round trip. The credit stays yours: a maintainer is never co-author of a pull request opened by an external contributor.

When a pull request is squashed, GitHub pre-fills the commit message with a `Co-authored-by:` line for everyone else who committed on it. The maintainer who merges removes the lines naming a maintainer. Nothing changes on the branch itself: maintainers commit under their own name, so the history of the pull request stays faithful.

## Installation

To set up the project locally for development:

### Clone the Repository

```shell
$ git clone https://github.com/sensiolabs/GotenbergBundle.git
$ cd GotenbergBundle
```

### Install Dependencies

```shell
$ composer install
```

## Testing

Ensure your changes work as expected by running the test suite:

### With dagger (recommended)
#### Requirements

Make sure you have [dagger >= v0.19.7](https://docs.dagger.io/install) installed. Then run

```shell
$ dagger develop
```

#### Run Tests

```shell
$ # Run the PHPUnit 'default' test suite with specific symfony or / and php version
$ dagger --progress=logs call test --symfony-version='6.4.*' --php-version='8.2' phpunit

$ # Make sure all dependencies are explicitly added to composer.json
$ dagger --progress=logs call test --symfony-version='6.4.*' --php-version='8.2' validate-dependencies

$ # Generate the auto documentation for builders
$ dagger call generate-docs

$ # Apply coding style fixes
$ dagger call php-cs-fixer fix

$ # Run all tests available with specific symfony / php versions
$ dagger --progress=logs call test --symfony-version='6.4.*' --php-version='8.2' all

$ # Run all tests available with next symfony / php versions
$ dagger --progress=logs call test --symfony-version='8.2.*' --minimum-stability='dev' --php-version='8.4' all

$ # Show the matrix: maintained Symfony versions (symfony.com) x supported PHP versions (composer.json and php.net)
$ dagger call matrix

$ # Run all tests available with all supported version of both PHP and Symfony
$ dagger --progress=logs call tests-matrix all

$ # Show the same matrix with a single PHP version per Symfony version, as the PHPStan job of the CI uses it
$ dagger call matrix --lowest-php-only

$ # Run PHPStan on it
$ dagger --progress=logs call tests-matrix --lowest-php-only phpstan

$ # Run one Gotenberg integration target and show skipped test details
$ dagger --progress=logs call integration-test --gotenberg-version='8.25' phpunit --display-skipped=true

$ # Run the floating latest Gotenberg image locally
$ dagger --progress=logs call integration-test --gotenberg-version='latest' phpunit
```

About the list of flags available (`dagger call test --help` or `dagger call tests-matrix --help`) :

| flag                  | description                                                                                                                                                          |
|-----------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `--symfony-version`   | Can be any SemVer compatible value (eg : `6.4.*`, `^6.4`, ...). Defaults to the latest stable version.                                                               |
| `--minimum-stability` | Can be any valid value from [official minimum stability values](https://getcomposer.org/doc/04-schema.md#minimum-stability)                                          |
| `--php-version`       | Can be any tag from the [official PHP Docker image](https://github.com/docker-library/docs/blob/master/php/README.md#supported-tags-and-respective-dockerfile-links) |
| `--lowest-php-only`   | `matrix` and `tests-matrix` only: keeps a single row per Symfony version, on its lowest PHP version.                                                                 |

Here is the list of all `dagger call` functions you can do :

```shell
$ dagger functions
Name            Description
ci              Provide a container with all dependencies installed and ready to check CI dependencies.
generate-docs   Generates documentation and returns the ChangeSet to apply locally.
integration-test Provide a container with all dependencies installed and ready to run integration tests against a real Gotenberg service.
integration-tests-matrix Execute integration tests against the selected Gotenberg version matrix.
matrix          Output the test matrix (maintained Symfony versions x supported PHP versions) as JSON.
php-cs-fixer    Run php-cs-fixer. Returns the Directory diff.
test            Provide a container with all dependencies installed and ready to run tests.
tests-matrix    Execute all tests within matrix (PHP version, Symfony version).
```

The GitHub Actions integration workflow is intentionally not triggered on every pull request. It runs on pushes to
maintained branches, on schedule, and can be launched manually from the Actions tab with `workflow_dispatch` when you
want to demonstrate the full CI path for a branch. The fixed version matrix is the normal CI baseline; a separate
`latest` compatibility job only runs for scheduled or manual executions so upstream Docker image changes are detected
without making contributor feedback non-deterministic.

The integration PHPUnit suite lives in `tests/Integration` and is intentionally skipped unless
`GOTENBERG_INTEGRATION_ENABLED=1` is present. The Dagger functions inject this variable automatically, together with:

- `GOTENBERG_BASE_URI=http://gotenberg:3000`
- `GOTENBERG_VERSION_UNDER_TEST=<selected version>`
- `GOTENBERG_VARIANT_UNDER_TEST=<selected variant>`

and here is the list of all tests available in `dagger call test` :

```shell
$ dagger functions test # e.g.: dagger call test phpunit
Name                    Description
all                     Run all tests.
phpstan                 Run PHPStan and returns the container it ran in.
phpunit                 Run phpunit tests and returns the container it ran in.
terminal                Get the container for tests.
validate-dependencies   Validate composer dependencies and returns the container it ran in.
versions                Output the versions used for tests.
```

and here is the list of all tests available in `dagger call php-cs-fixer` :

```shell
$ dagger functions php-cs-fixer # e.g.: dagger call php-cs-fixer fix
Name    Description
check   Throw an error if php-cs-fixer found some issues.
diff    See diff from php-cs-fixer.
fix     Apply changes from php-cs-fixer.
```

### Without dagger
#### Run Tests with Coverage (optional)

```shell
$ ./vendor/bin/phpunit --coverage-text
```

## Quality Assurance

Maintain high code quality by following these steps before submitting a pull request:

### Code Linting

Check your code for style violations:

```shell
$ # Apply fixes
$ dagger call php-cs-fixer fix
$ # See diff
$ dagger call php-cs-fixer diff
$ # or without dagger
$ ./vendor/bin/php-cs-fixer fix --diff
```

### Static Analysis

```shell
$ dagger call test phpstan
$ # or without dagger
$ php -dmemory_limit=-1 ./vendor/bin/phpstan analyse
```

Detect potential issues in your code.

### Dependencies

```shell
$ dagger call test validate-dependencies
$ # or without dagger
$ ./vendor/bin/composer-dependency-analyser
```

Detect potential issues in composer.json dependencies.

### CI / GithubActions

```shell
$ # Check if everything is alright
$ dagger call ci --gh-auth-token=cmd://"gh auth token" check
$ # Apply autofixes (may require manual changes)
$ dagger call ci --gh-auth-token=cmd://"gh auth token" autofix
```

### Fix Issues

Address any warnings or errors reported by the tools above.

## Documentation

The project documentation is partially built from the source code.

> [!IMPORTANT]
> When you make changes to the codebase, update the documentation accordingly.

### Update the documentation

```shell
$ dagger call generate-docs
$ # Or without dagger
$ ./docs/generate.php
```

---

Thank you for contributing to GotenbergBundle!
