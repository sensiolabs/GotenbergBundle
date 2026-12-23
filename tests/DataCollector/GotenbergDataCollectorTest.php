<?php

namespace Sensiolabs\GotenbergBundle\Tests\DataCollector;

use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\BuilderAsyncInterface;
use Sensiolabs\GotenbergBundle\Builder\BuilderFileInterface;
use Sensiolabs\GotenbergBundle\Builder\Payload;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergAsyncResult;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Client\GotenbergClientInterface;
use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\Debug\Builder\TraceableBuilder;
use Sensiolabs\GotenbergBundle\Debug\Client\TraceableGotenbergClient;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergPdf;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergScreenshot;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Sensiolabs\GotenbergBundle\GotenbergScreenshotInterface;
use Sensiolabs\GotenbergBundle\Version\StaticVersionFetcher;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class GotenbergDataCollectorTest extends TestCase
{
    public function testCollectsThePayloadOfEachGeneration(): void
    {
        $client = new TraceableGotenbergClient($this->createStub(GotenbergClientInterface::class));

        $firstPdf = $this->createTraceableBuilder($client, 'https://first-pdf.example');
        $secondPdf = $this->createTraceableBuilder($client, 'https://second-pdf.example');
        $screenshot = $this->createTraceableBuilder($client, 'https://screenshot.example');

        $gotenbergPdf = $this->createStub(GotenbergPdfInterface::class);
        $gotenbergPdf->method('get')->willReturn($firstPdf, $secondPdf);
        $gotenbergScreenshot = $this->createStub(GotenbergScreenshotInterface::class);
        $gotenbergScreenshot->method('get')->willReturn($screenshot);

        $traceableGotenbergPdf = new TraceableGotenbergPdf($gotenbergPdf);
        $traceableGotenbergScreenshot = new TraceableGotenbergScreenshot($gotenbergScreenshot);

        $collector = new GotenbergDataCollector(
            new StaticVersionFetcher('8.25.0'),
            $traceableGotenbergPdf,
            $traceableGotenbergScreenshot,
            new ServiceLocator([]),
            [],
        );

        $traceableGotenbergPdf->get('first');
        $traceableGotenbergPdf->get('second');
        $traceableGotenbergScreenshot->get('screenshot');

        // The order of the generations is not the order of the creations.
        $screenshot->generateAsync();
        $secondPdf->generateAsync();
        $firstPdf->generate();
        $firstPdf->generateAsync();

        $collector->collect(new Request(), new Response());
        $collector->lateCollect();

        $urls = array_map(
            static fn (array $file): string => $file['payload']['body'][0]['url'],
            $collector->getFiles(),
        );

        self::assertSame([
            'https://first-pdf.example#1',
            'https://first-pdf.example#2',
            'https://second-pdf.example#1',
            'https://screenshot.example#1',
        ], $urls);
    }

    private function createTraceableBuilder(TraceableGotenbergClient $client, string $url): TraceableBuilder
    {
        $builder = new class($client, $url, $this->createStub(GotenbergFileResult::class), $this->createStub(GotenbergAsyncResult::class)) implements BuilderFileInterface, BuilderAsyncInterface {
            private int $generations = 0;

            public function __construct(
                private readonly GotenbergClientInterface $client,
                private readonly string $url,
                private readonly GotenbergFileResult $fileResult,
                private readonly GotenbergAsyncResult $asyncResult,
            ) {
            }

            public function generate(): GotenbergFileResult
            {
                $this->call();

                return $this->fileResult;
            }

            public function generateAsync(): GotenbergAsyncResult
            {
                $this->call();

                return $this->asyncResult;
            }

            private function call(): void
            {
                $this->client->call('/forms/chromium/convert/url', new Payload([['url' => $this->url.'#'.++$this->generations]], []));
            }
        };

        return new TraceableBuilder($builder, null, $client);
    }
}
