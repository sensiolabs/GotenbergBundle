<?php

namespace Sensiolabs\GotenbergBundle\Tests\Builder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Sensiolabs\GotenbergBundle\Builder\AbstractBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\ConvertPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\EmbedPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\EncryptPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\FacturXPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\FlattenPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\LibreOfficePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\MergePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\OptimizePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\RotatePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\SplitPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\StampPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Screenshot\HtmlScreenshotBuilder;
use Sensiolabs\GotenbergBundle\Builder\ValueObject\EmbeddedFile;
use Sensiolabs\GotenbergBundle\Enumeration\DownloadFromField;
use Sensiolabs\GotenbergBundle\Enumeration\FacturXConformanceLevel;
use Sensiolabs\GotenbergBundle\Enumeration\FacturXDocumentType;
use Sensiolabs\GotenbergBundle\Enumeration\ImageResolutionDPI;
use Sensiolabs\GotenbergBundle\Enumeration\InitialView;
use Sensiolabs\GotenbergBundle\Enumeration\Magnification;
use Sensiolabs\GotenbergBundle\Enumeration\PageLayout;
use Sensiolabs\GotenbergBundle\Enumeration\PdfFormat;
use Sensiolabs\GotenbergBundle\Enumeration\RotateAngle;
use Sensiolabs\GotenbergBundle\Enumeration\SplitMode;
use Sensiolabs\GotenbergBundle\Exception\InvalidBuilderConfiguration;
use Sensiolabs\GotenbergBundle\Exception\VersionCompatibilityException;
use Sensiolabs\GotenbergBundle\Formatter\AssetBaseDirFormatter;
use Sensiolabs\GotenbergBundle\Test\Builder\GotenbergClientAsserter;
use Sensiolabs\GotenbergBundle\Version\StaticVersionFetcher;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Mime\Part\DataPart;

/**
 * The requests the builders send to Gotenberg 9, whose routes and form fields differ from Gotenberg 8.
 */
final class Gotenberg9Test extends TestCase
{
    private const FIXTURE_DIR = __DIR__.'/../Fixtures';
    private const PDF = self::FIXTURE_DIR.'/pdf/simple_pdf.pdf';

    private GotenbergClientAsserter $client;

    protected function setUp(): void
    {
        $this->client = new GotenbergClientAsserter();
    }

    /**
     * @return iterable<string, array{\Closure(self): AbstractBuilder, string, array<string, string>, list<array<string, mixed>>}>
     */
    public static function provideRequests(): iterable
    {
        yield 'Chromium renames its fields' => [
            static fn (self $test) => $test->html()
                ->nativePageRanges('1-2')
                ->generateDocumentOutline()
                ->generateTaggedPdf()
                ->waitForExpression('ready')
                ->landscape(),
            '/forms/chromium/convert/html',
            ['nativePages' => '1-2', 'nativeBookmarks' => 'true', 'nativeTaggedPdf' => 'true', 'waitForExpression' => 'ready', 'landscape' => 'true'],
            [],
        ];

        yield 'Chromium without anything to convert' => [
            static fn (self $test) => $test->html(),
            '/forms/chromium/convert/html',
            [],
            [],
        ];

        yield 'Chromium screenshot' => [
            static fn (self $test) => $test->build(new HtmlScreenshotBuilder())->contentFile('files/content.html')->width(600),
            '/forms/chromium/screenshot/html',
            ['width' => '600'],
            [],
        ];

        yield 'LibreOffice renames its fields and names its values' => [
            static fn (self $test) => $test->office()
                ->singlePageSheets()
                ->quality(50)
                ->losslessImageCompression(false)
                ->reduceImageResolution()
                ->maxImageResolution(ImageResolutionDPI::DPI150)
                ->nativePageRanges('1-2')
                ->doNotExportBookmarks()
                ->initialView(InitialView::Outlines)
                ->magnification(Magnification::UseZoomValue)
                ->pageLayout(PageLayout::TwoColumns)
                ->watermarkText('DRAFT')
                ->watermarkColor('#00FF0a')
                ->watermarkFontHeight(12)
                ->watermarkRotateAngle(455)
                ->watermarkFontName('Arial'),
            '/forms/libreoffice/convert',
            [
                'singlePage' => 'true',
                'nativeQuality' => '50',
                'nativeLosslessImageCompression' => 'false',
                'nativeReduceImageResolution' => 'true',
                'nativeMaxImageResolution' => '150',
                'nativePages' => '1-2',
                'nativeBookmarks' => 'false',
                'initialView' => 'outline',
                'magnification' => 'zoom',
                'pageLayout' => 'twoColumnRight',
                'nativeWatermarkText' => 'DRAFT',
                'nativeWatermarkColor' => '#00ff0a',
                'nativeWatermarkFontSize' => '12',
                'nativeWatermarkRotation' => '45.5',
                'nativeWatermarkFont' => 'Arial',
            ],
            [],
        ];

        yield 'LibreOffice drops the fields Gotenberg 9 has no use for' => [
            static fn (self $test) => $test->office()->firstPageOnLeft()->nativePdfFormats(false),
            '/forms/libreoffice/convert',
            [],
            [],
        ];

        yield 'LibreOffice merges in a stage' => [
            static fn (self $test) => $test->office()->merge(),
            '/forms/libreoffice/convert',
            [],
            [['op' => 'decrypt'], ['op' => 'merge']],
        ];

        yield 'an option left off adds no stage' => [
            static fn (self $test) => $test->office()->merge(false)->flatten(false)->pdfUniversalAccess(false)->optimizeImages(false)->metadata([]),
            '/forms/libreoffice/convert',
            [],
            [],
        ];

        yield 'every stage, in the order Gotenberg 8 applied them' => [
            static fn (self $test) => $test->html()
                ->userPassword('user')
                ->ownerPassword('owner')
                ->allowPrinting(false)
                ->allowCopying()
                ->metadata(['Title' => 'My title', 'Keywords' => 'a, b'])
                ->optimizeImages()
                ->flatten()
                ->rotateAngle(RotateAngle::Rotate90)
                ->rotatePages('1')
                ->splitMode(SplitMode::Intervals)
                ->splitSpan('2'),
            '/forms/chromium/convert/html',
            [],
            [
                ['op' => 'decrypt'],
                ['op' => 'split', 'every' => 2],
                ['op' => 'rotate', 'angle' => 90, 'pages' => '1'],
                ['op' => 'flatten-form'],
                ['op' => 'optimize', 'imageQuality' => 80],
                ['op' => 'set-metadata', 'title' => 'My title', 'keywords' => 'a, b'],
                ['op' => 'encrypt', 'userPassword' => 'user', 'ownerPassword' => 'owner', 'permissions' => ['print' => false, 'extractText' => true]],
            ],
        ];

        yield 'PDF/A alone' => [
            static fn (self $test) => $test->html()->pdfFormat(PdfFormat::Pdf3b),
            '/forms/chromium/convert/html',
            [],
            [['op' => 'remediate', 'profile' => 'PDF/A-3b']],
        ];

        yield 'PDF/UA alone, with the title of the metadata' => [
            static fn (self $test) => $test->html()->pdfUniversalAccess()->metadata(['Title' => 'My title']),
            '/forms/chromium/convert/html',
            [],
            [['op' => 'set-metadata', 'title' => 'My title'], ['op' => 'remediate', 'profile' => 'PDF/UA-1', 'title' => 'My title']],
        ];

        yield 'PDF/A and PDF/UA' => [
            static fn (self $test) => $test->pdf(new ConvertPdfBuilder())->pdfFormat(PdfFormat::Pdf2b)->pdfUniversalAccess(),
            '/forms/pdf/pipe',
            [],
            [['op' => 'remediate', 'profile' => ['PDF/A-2b', 'PDF/UA-1']]],
        ];

        yield 'PDF/A-4 and PDF/UA' => [
            static fn (self $test) => $test->pdf(new ConvertPdfBuilder())->pdfFormat(PdfFormat::Pdf4)->pdfUniversalAccess(),
            '/forms/pdf/pipe',
            [],
            [['op' => 'remediate', 'profile' => ['PDF/A-4', 'PDF/UA-2']]],
        ];

        yield 'merge' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->metadata(['Creator' => 'Me']),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'merge'], ['op' => 'set-metadata', 'creator' => 'Me']],
        ];

        yield 'merge with a bookmark per file' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->titleBookmarks(),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'merge', 'fileBookmarks' => []]],
        ];

        yield 'merge keeps the bookmarks of the files' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->autoIndexBookmarks(),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'merge']],
        ];

        yield 'merge with bookmarks' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->bookmarks([['title' => 'A', 'page' => 1, 'children' => [['title' => 'B', 'page' => 2]]]]),
            '/forms/pdf/pipe',
            [],
            [
                ['op' => 'decrypt'],
                ['op' => 'merge'],
                ['op' => 'set-bookmarks', 'bookmarks' => [['title' => 'A', 'pageNumber' => 1, 'children' => [['title' => 'B', 'pageNumber' => 2]]]]],
            ],
        ];

        yield 'split by intervals' => [
            static fn (self $test) => $test->pdf(new SplitPdfBuilder())->splitMode(SplitMode::Intervals)->splitSpan('3'),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'split', 'every' => 3]],
        ];

        yield 'split by pages' => [
            static fn (self $test) => $test->pdf(new SplitPdfBuilder())->splitMode(SplitMode::Pages)->splitSpan('1,3-4'),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'select', 'pages' => '1,3-4'], ['op' => 'split', 'every' => 1]],
        ];

        yield 'split by pages into a single file' => [
            static fn (self $test) => $test->pdf(new SplitPdfBuilder())->splitMode(SplitMode::Pages)->splitSpan('2-')->splitUnify(),
            '/forms/pdf/pipe',
            [],
            [['op' => 'decrypt'], ['op' => 'select', 'pages' => '2-']],
        ];

        yield 'flatten' => [
            static fn (self $test) => $test->pdf(new FlattenPdfBuilder()),
            '/forms/pdf/pipe',
            [],
            [['op' => 'flatten-form']],
        ];

        yield 'optimize' => [
            static fn (self $test) => $test->pdf(new OptimizePdfBuilder())->imageQuality(60),
            '/forms/pdf/pipe',
            [],
            [['op' => 'optimize', 'imageQuality' => 60]],
        ];

        yield 'rotate' => [
            static fn (self $test) => $test->pdf(new RotatePdfBuilder())->rotateAngle(RotateAngle::Rotate180),
            '/forms/pdf/pipe',
            [],
            [['op' => 'rotate', 'angle' => 180]],
        ];

        yield 'encrypt' => [
            static fn (self $test) => $test->pdf(new EncryptPdfBuilder())->userPassword('user'),
            '/forms/pdf/pipe',
            [],
            [['op' => 'encrypt', 'userPassword' => 'user']],
        ];
    }

    /**
     * @param \Closure(self): AbstractBuilder $builder
     * @param array<string, string>           $fields
     * @param list<array<string, mixed>>      $stages
     */
    #[DataProvider('provideRequests')]
    public function testRequest(\Closure $builder, string $endpoint, array $fields, array $stages): void
    {
        $builder($this)->generate();

        self::assertSame($endpoint, $this->client->getEndpoint());

        $actual = $this->fields();
        self::assertSame($stages, $this->stages($actual));
        unset($actual['stages']);
        self::assertEquals($fields, $actual);
    }

    public function testFileBookmarksIsAJsonObject(): void
    {
        $this->pdf(new MergePdfBuilder())->titleBookmarks()->generate();

        self::assertSame('[{"op":"decrypt"},{"op":"merge","fileBookmarks":{}}]', $this->fields()['stages']);
    }

    public function testAsyncRequest(): void
    {
        $this->pdf(new FlattenPdfBuilder())->generateAsync();

        self::assertSame('/forms/pdf/pipe', $this->client->getEndpoint());
        self::assertSame([['op' => 'flatten-form']], $this->stages($this->fields()));
    }

    public function testEmbeddedFilesAreAttachedUnderTheirOwnName(): void
    {
        $this->pdf(new EmbedPdfBuilder())
            ->embedFiles(self::PDF, new EmbeddedFile(self::FIXTURE_DIR.'/embed/factur-x.xml', 'Data', 'text/xml'))
            ->generate()
        ;

        self::assertSame('/forms/pdf/pipe', $this->client->getEndpoint());
        // The attachment named like the PDF to process is not taken for it.
        self::assertSame(['simple_pdf.pdf', 'attachment-1-simple_pdf.pdf', 'attachment-2-factur-x.xml'], $this->filenames());
        self::assertSame([
            ['op' => 'attach', 'file' => 'attachment-1-simple_pdf.pdf', 'name' => 'simple_pdf.pdf'],
            ['op' => 'attach', 'file' => 'attachment-2-factur-x.xml', 'name' => 'factur-x.xml', 'mimeType' => 'text/xml', 'relationship' => 'Data'],
        ], $this->stages($this->fields()));
    }

    public function testFacturX(): void
    {
        $this->pdf(new FacturXPdfBuilder())
            ->facturxXml(self::FIXTURE_DIR.'/embed/factur-x.xml', FacturXConformanceLevel::EN16931)
            ->facturxDocumentType(FacturXDocumentType::Invoice)
            ->facturxVersion('1.0')
            ->generate()
        ;

        self::assertSame('/forms/pdf/pipe', $this->client->getEndpoint());
        self::assertSame(['simple_pdf.pdf', 'factur-x.xml'], $this->filenames());
        self::assertSame(
            [['op' => 'remediate', 'profile' => 'Factur-X', 'xml' => 'factur-x.xml', 'level' => 'EN 16931', 'documentType' => 'INVOICE']],
            $this->stages($this->fields()),
        );
    }

    public function testDownloadFromWithoutField(): void
    {
        $this->build(new MergePdfBuilder())
            ->downloadFrom([['url' => 'http://url/to/file.pdf', 'field' => DownloadFromField::RegularFile]])
            ->generate()
        ;

        self::assertSame('[{"url":"http:\/\/url\/to\/file.pdf"}]', $this->fields()['downloadFrom']);
    }

    public function testCustomEndpointIsLeftUntouched(): void
    {
        $builder = new class extends AbstractBuilder {
            protected function getEndpoint(): string
            {
                return '/forms/pdfengines/metadata/write';
            }
        };
        $builder->getBodyBag()->set('metadata', '{"Copyright":"Me"}');

        $this->build($builder)->generate();

        self::assertSame('/forms/pdfengines/metadata/write', $this->client->getEndpoint());
        self::assertSame(['metadata' => '{"Copyright":"Me"}'], $this->fields());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideDates(): iterable
    {
        yield 'PDF' => ['D:20261001090000Z', 'D:20261001090000Z'];
        yield 'ISO 8601' => ['2026-10-01T09:00:00+02:00', "D:20261001090000+02'00'"];
        yield 'ExifTool' => ['2026:10:01 09:00:00-04:30', "D:20261001090000-04'30'"];
    }

    #[DataProvider('provideDates')]
    public function testMetadataDates(string $date, string $expected): void
    {
        $this->html()->metadata(['CreationDate' => $date])->generate();

        self::assertSame([['op' => 'set-metadata', 'creationDate' => $expected]], $this->stages($this->fields()));
    }

    public function testInvalidMetadataDate(): void
    {
        $this->expectException(InvalidBuilderConfiguration::class);
        $this->expectExceptionMessage('The "ModDate" metadata must be a date, "not a date" given.');

        $this->html()->metadata(['ModDate' => 'not a date'])->generate();
    }

    /**
     * @return iterable<string, array{\Closure(self): AbstractBuilder, string}>
     */
    public static function provideUnsupportedOptions(): iterable
    {
        yield 'stamps' => [
            static fn (self $test) => $test->pdf(new StampPdfBuilder())->addStampText('DRAFT'),
            'The stamp options are not available.',
        ];
        yield 'watermarks' => [
            static fn (self $test) => $test->html()->addWatermarkText('DRAFT'),
            'The watermark options are not available.',
        ];
        yield 'metadata' => [
            static fn (self $test) => $test->html()->metadata(['Title' => 'My title', 'Copyright' => 'Me', 'Trapped' => 'True']),
            'The metadata "Copyright", "Trapped" are not available.',
        ];
        yield 'bookmarks by file' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->bookmarks(['simple_pdf.pdf' => [['title' => 'A', 'page' => 1]]]),
            'The bookmarks by filename are not available.',
        ];
        yield 'download to a field' => [
            static fn (self $test) => $test->pdf(new MergePdfBuilder())->downloadFrom([['url' => 'http://url/to/file.xml', 'field' => DownloadFromField::Embedded]]),
            'The option "field" in downloadFrom is not available.',
        ];
        yield 'webhook without events' => [
            static fn (self $test) => $test->html()->webhookUrl('https://url/success')->webhookErrorUrl('https://url/error'),
            'The webhook requires an events URL, which also receives the errors.',
        ];
    }

    /**
     * @param \Closure(self): AbstractBuilder $builder
     */
    #[DataProvider('provideUnsupportedOptions')]
    public function testUnsupportedOption(\Closure $builder, string $message): void
    {
        $builder = $builder($this);

        $this->expectException(VersionCompatibilityException::class);
        $this->expectExceptionMessage('Gotenberg < 9 required: '.$message);

        $builder->generate();
    }

    public function testWebhookErrorUrlIsLeftOutWithAnEventsUrl(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $messages = [];

            /** @param array<mixed> $context */
            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->messages[] = $context['message'] ?? (string) $message;
            }
        };

        $this->html($logger)
            ->webhookUrl('https://url/success', 'PUT')
            ->webhookErrorUrl('https://url/error', 'PUT')
            ->webhookEventsUrl('https://url/events')
            ->generate()
        ;

        self::assertSame([
            'Gotenberg-Webhook-Url' => 'https://url/success',
            'Gotenberg-Webhook-Method' => 'PUT',
            'Gotenberg-Webhook-Events-Url' => 'https://url/events',
        ], $this->client->getPayload()->getHeadersOptions());
        self::assertContains('The webhook error URL is not available, the events URL receives the errors.', $logger->messages);
    }

    private function html(AbstractLogger|null $logger = null): HtmlPdfBuilder
    {
        return $this->build(new HtmlPdfBuilder(), $logger)->contentFile('files/content.html');
    }

    private function office(): LibreOfficePdfBuilder
    {
        return $this->build(new LibreOfficePdfBuilder())->files('assets/office/document_1.docx');
    }

    /**
     * @template T of ConvertPdfBuilder|EmbedPdfBuilder|EncryptPdfBuilder|FacturXPdfBuilder|FlattenPdfBuilder|MergePdfBuilder|OptimizePdfBuilder|RotatePdfBuilder|SplitPdfBuilder|StampPdfBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    private function pdf(AbstractBuilder $builder): AbstractBuilder
    {
        $this->build($builder)->files(self::PDF);

        return $builder;
    }

    /**
     * @template T of AbstractBuilder
     *
     * @param T $builder
     *
     * @return T
     */
    private function build(AbstractBuilder $builder, AbstractLogger|null $logger = null): AbstractBuilder
    {
        $container = new Container();
        $container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));
        $container->set('sensiolabs_gotenberg.client', $this->client);
        $container->set('sensiolabs_gotenberg.version_fetcher', new StaticVersionFetcher('9.0.0'));
        $container->set('logger', $logger);
        $builder->setContainer($container);

        return $builder;
    }

    /**
     * @return array<string, string>
     */
    private function fields(): array
    {
        $fields = [];
        foreach ($this->client->getPayload()->getBodyOptions() as $option) {
            foreach ($option as $name => $value) {
                if (\is_string($value)) {
                    $fields[$name] = $value;
                }
            }
        }

        return $fields;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private function stages(array $fields): array
    {
        return json_decode($fields['stages'] ?? '[]', true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string|null>
     */
    private function filenames(): array
    {
        $filenames = [];
        foreach ($this->client->getBody() as $part) {
            if ($part instanceof DataPart) {
                self::assertSame('files', $part->getName());
                $filenames[] = $part->getFilename();
            }
        }

        return $filenames;
    }
}
