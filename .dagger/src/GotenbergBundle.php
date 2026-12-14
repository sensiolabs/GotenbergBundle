<?php

declare(strict_types=1);

namespace DaggerModule;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Dagger\Attribute\DaggerFunction;
use Dagger\Attribute\DaggerObject;
use Dagger\Attribute\DefaultPath;
use Dagger\Attribute\Doc;
use Dagger\Attribute\Ignore;
use Dagger\Attribute\ReturnsListOfType;
use Dagger\Changeset;
use Dagger\Container;
use Dagger\Directory;
use Dagger\Secret;
use Dagger\Service;
use DaggerModule\Test\PhpCsFixer;
use function Amp\async;
use function Amp\Future\await;
use function Dagger\dag;

#[DaggerObject]
#[Doc('Module for GotenbergBundle')]
class GotenbergBundle
{
    private const DEFAULT_GOTENBERG_VERSION = '8.27';

    /**
     * @return \Generator<int, string>
     */
    private function getIntegrationMatrix(): \Generator
    {
        /** @var list<array{name: string, 'gotenberg-version': string, 'allow-failure': bool}> $matrix */
        $matrix = json_decode(file_get_contents(__DIR__.'/integration-matrix-versions.json'), associative: true);

        foreach ($matrix as $row) {
            yield $row['gotenberg-version'];
        }
    }

    private function gotenbergImage(
        string $gotenbergVersion = self::DEFAULT_GOTENBERG_VERSION,
        string|null $gotenbergVariant = null,
    ): string {
        return match ($gotenbergVariant) {
            null, 'full' => "gotenberg/gotenberg:{$gotenbergVersion}",
            'chromium' => "gotenberg/gotenberg:{$gotenbergVersion}-chromium",
            'libreoffice' => "gotenberg/gotenberg:{$gotenbergVersion}-libreoffice",
            default => throw new \InvalidArgumentException(\sprintf('Unknown Gotenberg variant "%s".', $gotenbergVariant)),
        };
    }

    private function gotenbergContainer(
        string $gotenbergVersion = self::DEFAULT_GOTENBERG_VERSION,
        string|null $gotenbergVariant = null,
    ): Container {
        return dag()
            ->container()
            ->from($this->gotenbergImage($gotenbergVersion, $gotenbergVariant))
        ;
    }

    private function gotenbergService(
        string $gotenbergVersion = self::DEFAULT_GOTENBERG_VERSION,
        string|null $gotenbergVariant = null,
    ): Service {
        return $this->gotenbergContainer($gotenbergVersion, $gotenbergVariant)
            ->withExposedPort(3000)
            ->asService()
        ;
    }

    private function phpContainer(
        Directory $source,
        string $phpVersion,
    ): Container {
        $aptCache = dag()->cacheVolume("apt-cache-{$phpVersion}");
        $composerBin = dag()->container()->from('composer/composer:latest-bin')->file('/composer');
        $composerCache = dag()->cacheVolume('composer-cache');

        $phpContainer = dag()
            ->container()
            ->from("php:{$phpVersion}")
            ->withMountedCache('/var/cache/apt/archives', $aptCache)
            ->withMountedCache('/root/.composer/cache/files', $composerCache)
            ->withExec(['apt', 'update'])
            ->withExec(['apt', 'install', '--yes',
                'git',
                'libonig-dev',
                'zip',
            ])
            // The php:8.6 image ships without mbstring, which PHPUnit requires.
            ->withExec(['sh', '-c', 'php -m | grep -qx mbstring || docker-php-ext-install -j"$(nproc)" mbstring'])
            ->withMountedFile('/usr/bin/composer', $composerBin)
            ->withEnvVariable('COMPOSER_ALLOW_SUPERUSER', '1')
            ->withWorkdir('/GotenbergBundle')
            ->withMountedDirectory('/GotenbergBundle', $source)
        ;

        $globalDataDir = trim($phpContainer->withExec(['composer', 'global', 'config', 'data-dir'])->stdout());
        $globalBinDir = trim($phpContainer->withExec(['composer', 'global', 'config', 'bin-dir'])->stdout());

        return $phpContainer
            ->withEnvVariable(
                'PATH',
                "{$phpContainer->envVariable('PATH')}:{$globalDataDir}/{$globalBinDir}",
            )
        ;
    }

    private function symfonyContainer(
        Directory $source,
        string|null $phpVersion = null,
        string|null $symfonyVersion = null,
        string $minimumStability = 'stable',
        Container|null $phpContainer = null,
    ): Container {
        ['php' => $phpVersion, 'symfony' => $symfonyVersion] = $this->resolveVersions($source, $phpVersion, $symfonyVersion);

        $phpContainer ??= $this->phpContainer($source, $phpVersion);

        $minimumStability = trim($minimumStability);
        if ('' === $minimumStability) {
            $minimumStability = 'stable';
        }

        return $phpContainer
            ->withExec(['composer', 'global', 'config', '--no-plugins', 'allow-plugins.symfony/flex', 'true'])
            ->withExec(['composer', 'global', 'require', 'symfony/flex'])
            ->withEnvVariable('SYMFONY_REQUIRE', $symfonyVersion)
            ->withExec(['composer', 'config', 'minimum-stability', $minimumStability])
            ->withExec(['composer', 'update', '--prefer-dist', '--prefer-stable', '--no-progress'])
        ;
    }

    private function integrationSymfonyContainer(
        Container $symfonyContainer,
        Service $gotenbergService,
        string $gotenbergVersion,
        string|null $gotenbergVariant,
    ): Container {
        return $symfonyContainer
            ->withServiceBinding('gotenberg', $gotenbergService)
            ->withEnvVariable('GOTENBERG_BASE_URI', 'http://gotenberg:3000')
            ->withEnvVariable('GOTENBERG_VERSION_UNDER_TEST', $gotenbergVersion)
            ->withEnvVariable('GOTENBERG_VARIANT_UNDER_TEST', $gotenbergVariant ?? 'full')
            ->withEnvVariable('GOTENBERG_INTEGRATION_ENABLED', '1')
        ;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchJson(string $url): array
    {
        return json_decode(dag()->http($url)->contents(), associative: true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * Lists, from the lowest to the highest, the supported Symfony versions (symfony.com) and,
     * among those that only get security fixes, the ones composer.json still allows.
     *
     * @param array<string, mixed> $symfony
     *
     * @return list<string>
     */
    private function getSymfonyVersions(Directory $source, array $symfony): array
    {
        $composerSymfonyConstraint = json_decode($source->file('composer.json')->contents(), associative: true)['require']['symfony/http-kernel'];

        return [
            // e.g. "^6.4 || ^7.0 || ^8.0" in composer.json and ["5.4", "6.4"] on symfony.com give 6.4.
            ...$this->filterVersions($symfony['security_maintained_versions'], $composerSymfonyConstraint),
            ...$symfony['supported_versions'],
        ];
    }

    /**
     * Builds the matrix from the Symfony versions of getSymfonyVersions(), the next one, and the PHP versions
     * between the bundle minimum (composer.json) and the latest active one (php.net).
     *
     * @return list<array{name: string, symfony-version: string, php: string, minimum-stability: string, allow-failure: bool}>
     */
    private function getMatrix(Directory $source, bool $lowestPhpOnly = false): array
    {
        $symfony = $this->fetchJson('https://symfony.com/releases.json');

        // e.g. ">=8.1" in composer.json and ["8.2", ..., "8.5"] on php.net give 8.1 to 8.5.
        $composerPhpConstraint = json_decode($source->file('composer.json')->contents(), associative: true)['require']['php'];
        // ">=8.1" -> "8.1.0.0" -> "8.1"
        preg_match('#^\d+\.\d+#', (new VersionParser())->parseConstraints($composerPhpConstraint)->getLowerBound()->getVersion(), $minPhpVersion);
        $phpVersions = [$minPhpVersion[0]];
        foreach ($this->fetchJson('https://www.php.net/releases/active.php') as $activeVersions) {
            array_push($phpVersions, ...array_keys($activeVersions));
        }
        // The minimum version can also be an active one.
        $phpVersions = Semver::sort($this->filterVersions(array_unique($phpVersions), $composerPhpConstraint));

        // "8.2.0" -> "8.2"
        preg_match('#^\d+\.\d+#', $symfony['symfony_versions']['next'], $nextSymfonyVersion);

        $matrix = [];
        foreach (array_unique([...$this->getSymfonyVersions($source, $symfony), $nextSymfonyVersion[0]]) as $symfonyVersion) {
            $isNext = $nextSymfonyVersion[0] === $symfonyVersion;
            // "8.4.0" -> "8.4"
            preg_match('#^\d+\.\d+#', $symfony['min_php_requirements'][$symfonyVersion], $minPhpVersion);

            foreach ($phpVersions as $phpVersion) {
                if (version_compare($phpVersion, $minPhpVersion[0], '<')) {
                    continue;
                }

                $matrix[] = [
                    'name' => "Symfony '{$symfonyVersion}' with PHP '{$phpVersion}'",
                    'symfony-version' => "{$symfonyVersion}.*",
                    'php' => $phpVersion,
                    'minimum-stability' => $isNext ? 'dev' : 'stable',
                    'allow-failure' => $isNext,
                ];

                // $phpVersions is sorted from the lowest to the highest version.
                if ($lowestPhpOnly) {
                    break;
                }
            }
        }

        return $matrix;
    }

    /**
     * Keeps the minor versions (e.g. "8.1") that match a Composer constraint (e.g. "^8.1").
     *
     * @param array<int, string> $versions
     *
     * @return array<int, string>
     */
    private function filterVersions(array $versions, string $constraint): array
    {
        return array_filter(
            $versions,
            static fn (string $version): bool => Semver::satisfies("{$version}.0", $constraint),
        );
    }

    /**
     * Resolves the empty versions from symfony.com:
     * - Symfony: the latest stable version, or the highest supported version that runs on the given PHP version.
     * - PHP: the minimum PHP version of the Symfony version.
     *
     * @return array{php: string, symfony: string}
     */
    private function resolveVersions(Directory $source, string|null $phpVersion, string|null $symfonyVersion): array
    {
        $phpVersion = null !== $phpVersion ? trim($phpVersion) : null;
        $symfonyVersion = null !== $symfonyVersion ? trim($symfonyVersion) : null;

        if (null !== $phpVersion && null !== $symfonyVersion) {
            return ['php' => $phpVersion, 'symfony' => $symfonyVersion];
        }

        $symfony = $this->fetchJson('https://symfony.com/releases.json');

        if (null !== $symfonyVersion) {
            // The highest Symfony version that matches "8.1.*", "^8.1" or "~8.1.0".
            $matchingVersions = $this->filterVersions(array_keys($symfony['min_php_requirements']), $symfonyVersion);
            $symfonyMinorVersion = Semver::rsort($matchingVersions)[0] ?? throw new \InvalidArgumentException("No Symfony version matches '{$symfonyVersion}'.");
        } elseif (null === $phpVersion) {
            $symfonyMinorVersion = $symfony['latest_stable_version'];
        } else {
            $versions = array_filter(
                $this->getSymfonyVersions($source, $symfony),
                static function (string $version) use ($symfony, $phpVersion): bool {
                    // "8.4.0" -> "8.4", as version_compare('8.4', '8.4.0') returns -1.
                    preg_match('#^\d+\.\d+#', $symfony['min_php_requirements'][$version], $matches);

                    return version_compare($phpVersion, $matches[0], '>=');
                },
            );
            $symfonyMinorVersion = end($versions);
        }

        if (null === $phpVersion) {
            // "8.4.0" -> "8.4"
            preg_match('#^\d+\.\d+#', $symfony['min_php_requirements'][$symfonyMinorVersion], $matches);
            $phpVersion = $matches[0];
        }

        return ['php' => $phpVersion, 'symfony' => $symfonyVersion ?? "{$symfonyMinorVersion}.*"];
    }

    #[DaggerFunction]
    #[Doc('Output the test matrix (maintained Symfony versions x supported PHP versions) as JSON.')]
    public function matrix(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        #[Doc('Keep a single row per Symfony version, on its lowest PHP version.')]
        bool $lowestPhpOnly = false,
    ): string {
        return json_encode($this->getMatrix($source, $lowestPhpOnly), \JSON_THROW_ON_ERROR);
    }

    #[DaggerFunction]
    #[Doc('Generates documentation and returns the ChangeSet to apply locally.')]
    public function generateDocs(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        Container|null $symfonyContainer = null,
    ): Changeset {
        $symfonyContainer ??= $this->symfonyContainer($source);

        $generatedDocs = dag()->directory()->withDirectory('./docs', $symfonyContainer
            ->withExec(['./docs/generate.php'])
            ->directory('./docs'),
        );

        return $generatedDocs->changes(dag()->directory()->withDirectory('./docs', $source->directory('./docs')));
    }

    #[DaggerFunction]
    #[Doc('Run php-cs-fixer. Returns the Directory diff.')]
    public function phpCsFixer(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        Container|null $symfonyContainer = null,
    ): PhpCsFixer {
        $symfonyContainer ??= $this->symfonyContainer($source);

        return new PhpCsFixer($source, $symfonyContainer);
    }

    #[DaggerFunction]
    #[Doc('Provide a container with all dependencies installed and ready to run tests.')]
    public function ci(
        #[DefaultPath('./.github/')]
        Directory $source,

        Secret|null $ghAuthToken = null,
    ): CiGotenbergBundle {
        return new CiGotenbergBundle($source, $ghAuthToken);
    }

    #[DaggerFunction]
    #[Doc('Provide a container with all dependencies installed and ready to run tests.')]
    public function test(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        #[Doc('Defaults to the minimum PHP version of the latest stable Symfony version.')]
        string|null $phpVersion = null,
        #[Doc('Defaults to the latest stable Symfony version.')]
        string|null $symfonyVersion = null,
        string $minimumStability = 'stable',
        Container|null $symfonyContainer = null,
    ): TestsGotenbergBundle {
        $symfonyContainer ??= $this->symfonyContainer($source, $phpVersion, $symfonyVersion, $minimumStability);

        return new TestsGotenbergBundle($symfonyContainer);
    }

    #[DaggerFunction]
    #[Doc('Provide a container with all dependencies installed and ready to run integration tests against a real Gotenberg service.')]
    public function integrationTest(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        #[Doc('Defaults to the minimum PHP version of the latest stable Symfony version.')]
        string|null $phpVersion = null,
        #[Doc('Defaults to the latest stable Symfony version.')]
        string|null $symfonyVersion = null,
        string $minimumStability = 'stable',
        string $gotenbergVersion = self::DEFAULT_GOTENBERG_VERSION,
        string|null $gotenbergVariant = null,
        Container|null $symfonyContainer = null,
    ): IntegrationTestsGotenbergBundle {
        $gotenbergService = $this->gotenbergService($gotenbergVersion, $gotenbergVariant);
        $symfonyContainer ??= $this->symfonyContainer($source, $phpVersion, $symfonyVersion, $minimumStability);
        $symfonyContainer = $this->integrationSymfonyContainer($symfonyContainer, $gotenbergService, $gotenbergVersion, $gotenbergVariant);

        return new IntegrationTestsGotenbergBundle(
            $symfonyContainer,
            $gotenbergService,
            $gotenbergVersion,
            $gotenbergVariant,
        );
    }

    #[DaggerFunction]
    #[Doc('Execute all tests within matrix (PHP version, Symfony version).')]
    #[ReturnsListOfType(TestsGotenbergBundle::class)]
    public function testsMatrix(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        #[Doc('Keep a single row per Symfony version, on its lowest PHP version.')]
        bool $lowestPhpOnly = false,
    ): array {
        $tests = [];

        foreach ($this->getMatrix($source, $lowestPhpOnly) as $row) {
            $tests[] = async(fn () => $this->test($source, $row['php'], $row['symfony-version'], $row['minimum-stability']));
        }

        $result = [];

        foreach (await($tests) as $test) {
            $result[] = $test;
        }

        return $result;
    }

    #[DaggerFunction]
    #[Doc('Execute integration tests against the selected Gotenberg version matrix.')]
    #[ReturnsListOfType(IntegrationTestsGotenbergBundle::class)]
    public function integrationTestsMatrix(
        #[DefaultPath('.')]
        #[Ignore(
            './.github/',
            './.phpunit.cache/',
            './.coverage/',
            './var/',
            './vendor/',
        )]
        Directory $source,
        #[Doc('Defaults to the minimum PHP version of the latest stable Symfony version.')]
        string|null $phpVersion = null,
        #[Doc('Defaults to the latest stable Symfony version.')]
        string|null $symfonyVersion = null,
        string $minimumStability = 'stable',
    ): array {
        $tests = [];

        foreach ($this->getIntegrationMatrix() as $gotenbergVersion) {
            $tests[] = $this->integrationTest(
                $source,
                $phpVersion,
                $symfonyVersion,
                $minimumStability,
                $gotenbergVersion,
            );
        }

        return $tests;
    }
}
