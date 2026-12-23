<?php

namespace Sensiolabs\GotenbergBundle\Tests\DataCollector;

use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\BuilderAsyncInterface;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\UrlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergAsyncResult;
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
use Symfony\Component\HttpClient\Response\MockResponse;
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
                HtmlPdfBuilder::class => ['landscape' => true],
                HtmlScreenshotBuilder::class => ['width' => 1280],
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
            [$builder::class => ['landscape' => true]],
        );

        $traceableBuilder = $traceableGotenbergPdf->get('app.custom_builder');
        self::assertInstanceOf(TraceableBuilder::class, $traceableBuilder);
        $traceableBuilder->generateAsync();

        $collector->collect(new Request(), new Response());
        $collector->lateCollect();

        self::assertCount(1, $collector->getFiles());
        self::assertTrue($collector->getFiles()[0]['configuration']['default_options']['landscape']);
    }

    public function testCollectsDefaultOptionsOfPdfAndScreenshotBuildersWithTheSameName(): void
    {
        $pdfBuilder = new class implements BuilderAsyncInterface {
            public function generateAsync(): GotenbergAsyncResult
            {
                return new GotenbergAsyncResult(new MockResponse());
            }
        };
        $screenshotBuilder = new class implements BuilderAsyncInterface {
            public function generateAsync(): GotenbergAsyncResult
            {
                return new GotenbergAsyncResult(new MockResponse());
            }
        };

        $gotenbergPdf = $this->createStub(GotenbergPdfInterface::class);
        $gotenbergPdf->method('html')->willReturn(new TraceableBuilder($pdfBuilder, null));
        $traceableGotenbergPdf = new TraceableGotenbergPdf($gotenbergPdf);

        $gotenbergScreenshot = $this->createStub(GotenbergScreenshotInterface::class);
        $gotenbergScreenshot->method('html')->willReturn(new TraceableBuilder($screenshotBuilder, null));
        $traceableGotenbergScreenshot = new TraceableGotenbergScreenshot($gotenbergScreenshot);

        $collector = new GotenbergDataCollector(
            new StaticVersionFetcher('8.25.0'),
            $traceableGotenbergPdf,
            $traceableGotenbergScreenshot,
            [
                'pdf' => ['html' => $pdfBuilder::class],
                'screenshot' => ['html' => $screenshotBuilder::class],
            ],
            new TraceableGotenbergClient($this->createStub(GotenbergClientInterface::class)),
            [
                $pdfBuilder::class => ['landscape' => true],
                $screenshotBuilder::class => ['width' => 1280],
            ],
        );

        $traceableGotenbergPdf->html()->generateAsync();
        $traceableGotenbergScreenshot->html()->generateAsync();

        $collector->collect(new Request(), new Response());
        $collector->lateCollect();

        $files = $collector->getFiles();

        self::assertCount(2, $files);
        self::assertSame('pdf', $files[0]['type']);
        self::assertCount(1, $files[0]['configuration']['default_options']);
        self::assertTrue($files[0]['configuration']['default_options']['landscape']);
        self::assertSame('screenshot', $files[1]['type']);
        self::assertCount(1, $files[1]['configuration']['default_options']);
        self::assertSame(1280, $files[1]['configuration']['default_options']['width']);
    }
}
