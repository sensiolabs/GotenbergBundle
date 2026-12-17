<?php

namespace Sensiolabs\GotenbergBundle\Tests\DataCollector;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\GotenbergInterface;
use Sensiolabs\GotenbergBundle\SensiolabsGotenbergBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\VarDumper\Dumper\CliDumper;

final class GotenbergDataCollectorSecretsTest extends TestCase
{
    private const SECRETS = [
        'userPassword' => 'DUMMY-user-password',
        'ownerPassword' => 'DUMMY-owner-password',
        'password' => 'DUMMY-libreoffice-password',
    ];

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir().'/GotenbergBundle/GotenbergDataCollectorSecretsTest';
        (new Filesystem())->remove($this->tmpDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
    }

    public function testCollectorDoesNotStoreSecrets(): void
    {
        $kernel = new SecretsKernel($this->tmpDir);
        $request = Request::create('/secrets');
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        self::assertSame(200, $response->getStatusCode());

        $profiler = $kernel->getContainer()->get('profiler');
        self::assertInstanceOf(Profiler::class, $profiler);
        $profile = $profiler->loadProfile((string) $response->headers->get('X-Debug-Token'));
        self::assertNotNull($profile);

        $collector = $profile->getCollector('sensiolabs_gotenberg');
        self::assertInstanceOf(GotenbergDataCollector::class, $collector);
        self::assertCount(2, $collector->getFiles());

        $serialized = serialize($collector);
        $kernel->shutdown();

        $stored = array_keys(array_filter(self::SECRETS, static fn (string $secret): bool => str_contains($serialized, $secret)));
        self::assertSame([], $stored, 'The profile contains secrets in clear text.');

        $dumper = new CliDumper();
        $payloads = '';
        $calls = '';
        foreach ($collector->getFiles() as $file) {
            $payloads .= $dumper->dump($file['payload'], true);
            foreach ($file['calls'] as $call) {
                $calls .= $dumper->dump($call['stub'], true);
            }
        }

        foreach (array_keys(self::SECRETS) as $name) {
            self::assertStringContainsString(\sprintf('"%s" => "******"', $name), $payloads);
            self::assertStringContainsString(\sprintf('"$%s" => "******"', $name), $calls);
        }
    }
}

/**
 * Debug kernel with the profiler enabled and a mock Gotenberg API.
 */
final class SecretsKernel extends Kernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public function __construct(private readonly string $tmpDir)
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SensiolabsGotenbergBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        return $this->tmpDir.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->tmpDir.'/logs';
    }

    public function process(ContainerBuilder $container): void
    {
        $container->getAlias(GotenbergInterface::class)->setPublic(true);
        $container->register('logger', NullLogger::class);
    }

    public function __invoke(): MockResponse
    {
        return new MockResponse('pdf content', ['response_headers' => ['content-type' => 'application/pdf']]);
    }

    public function secrets(): Response
    {
        $gotenberg = $this->getContainer()->get(GotenbergInterface::class);
        \assert($gotenberg instanceof GotenbergInterface);

        $gotenberg->pdf()->html()
            ->contentFile(__DIR__.'/../Fixtures/files/content.html')
            ->userPassword('DUMMY-user-password')
            ->ownerPassword('DUMMY-owner-password')
            ->generate()
            ->process()
        ;

        $gotenberg->pdf()->office()
            ->files(__DIR__.'/../Fixtures/assets/office/document_1.docx')
            ->password('DUMMY-libreoffice-password')
            ->generate()
            ->process()
        ;

        return new Response('done');
    }

    private function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $builder->loadFromExtension('framework', [
            'test' => true,
            'http_method_override' => false,
            'php_errors' => ['log' => false],
            'router' => ['utf8' => true],
            'http_client' => ['mock_response_factory' => 'kernel'],
            'profiler' => ['enabled' => true, 'collect' => true, 'dsn' => 'file:'.$this->tmpDir.'/profiler'],
        ]);
        $builder->loadFromExtension('sensiolabs_gotenberg', [
            'http_client' => 'http_client',
            'version' => '50000.0.0',
        ]);
        $builder->addCompilerPass($this);
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('secrets', '/secrets')->controller('kernel::secrets');
    }
}
