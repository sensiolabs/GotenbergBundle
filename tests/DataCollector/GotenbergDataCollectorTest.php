<?php

namespace Sensiolabs\GotenbergBundle\Tests\DataCollector;

use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\BuilderAsyncInterface;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\UrlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Screenshot\HtmlScreenshotBuilder;
use Sensiolabs\GotenbergBundle\Client\GotenbergClientInterface;
use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\Debug\Builder\TraceableBuilder;
use Sensiolabs\GotenbergBundle\Debug\Client\TraceableGotenbergClient;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergPdf;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergScreenshot;
use Sensiolabs\GotenbergBundle\GotenbergPdfInterface;
use Sensiolabs\GotenbergBundle\GotenbergScreenshotInterface;
use Sensiolabs\GotenbergBundle\Version\StaticVersionFetcher;
use Sensiolabs\GotenbergBundle\Version\VersionFetcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class GotenbergDataCollectorTest extends TestCase
{
    public function testCollectsDefaultOptionsByBuilderTypeAndName(): void
    {
        $collector = new GotenbergDataCollector(
            $this->createStub(VersionFetcherInterface::class),
            new TraceableGotenbergPdf($this->createStub(GotenbergPdfInterface::class)),
            new TraceableGotenbergScreenshot($this->createStub(GotenbergScreenshotInterface::class)),
            [
                'pdf' => ['html' => HtmlPdfBuilder::class, 'url' => UrlPdfBuilder::class],
                'screenshot' => ['html' => HtmlScreenshotBuilder::class],
            ],
            new TraceableGotenbergClient($this->createStub(GotenbergClientInterface::class)),
            [
                'pdf' => ['html' => ['landscape' => true]],
                'screenshot' => ['html' => ['width' => 1280]],
            ],
        );

        $collector->collect(new Request(), new Response());
        $builders = $collector->getBuilders();

        self::assertSame(HtmlPdfBuilder::class, $builders['pdf']['html']['class']);
        self::assertTrue($builders['pdf']['html']['default_options']['landscape']);
        self::assertSame(UrlPdfBuilder::class, $builders['pdf']['url']['class']);
        self::assertCount(0, $builders['pdf']['url']['default_options']);
        self::assertSame(HtmlScreenshotBuilder::class, $builders['screenshot']['html']['class']);
        self::assertSame(1280, $builders['screenshot']['html']['default_options']['width']);
    }

    public function testCollectsDefaultOptionsOfBuilderFetchedByServiceId(): void
    {
        $builder = $this->createStub(BuilderAsyncInterface::class);
        $gotenbergPdf = $this->createStub(GotenbergPdfInterface::class);
        $gotenbergPdf->method('get')->willReturn(new TraceableBuilder($builder, null));
        $traceableGotenbergPdf = new TraceableGotenbergPdf($gotenbergPdf);

        $collector = new GotenbergDataCollector(
            new StaticVersionFetcher('8.25.0'),
            $traceableGotenbergPdf,
            new TraceableGotenbergScreenshot($this->createStub(GotenbergScreenshotInterface::class)),
            ['pdf' => ['custom' => $builder::class]],
            new TraceableGotenbergClient($this->createStub(GotenbergClientInterface::class)),
            ['pdf' => ['custom' => ['landscape' => true]]],
        );

        $traceableBuilder = $traceableGotenbergPdf->get('app.custom_builder');
        self::assertInstanceOf(TraceableBuilder::class, $traceableBuilder);
        $traceableBuilder->generateAsync();

        $collector->collect(new Request(), new Response());
        $collector->lateCollect();

        self::assertCount(1, $collector->getFiles());
        self::assertTrue($collector->getFiles()[0]['configuration']['default_options']['landscape']);
    }
}
