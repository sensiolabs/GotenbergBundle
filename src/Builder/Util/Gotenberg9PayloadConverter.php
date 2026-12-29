<?php

namespace Sensiolabs\GotenbergBundle\Builder\Util;

use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Builder\Payload;
use Sensiolabs\GotenbergBundle\Builder\Pdf\ConvertPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\EmbedPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\EncryptPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\FacturXPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\FlattenPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\MergePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\OptimizePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\RotatePdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\SplitPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\StampPdfBuilder;
use Sensiolabs\GotenbergBundle\Builder\Pdf\WatermarkPdfBuilder;
use Sensiolabs\GotenbergBundle\Exception\InvalidBuilderConfiguration;
use Sensiolabs\GotenbergBundle\Exception\JsonEncodingException;
use Sensiolabs\GotenbergBundle\Exception\VersionCompatibilityException;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Converts a request built for Gotenberg 8 into its Gotenberg 9 counterpart.
 *
 * Gotenberg 9 rejects the form fields it does not know. It renamed some of them, and replaced both the PDF engines
 * routes and the fields editing the resulting PDF with a list of operations: the "stages" field.
 *
 * @see https://gotenberg.dev/docs/getting-started/upgrade
 *
 * @internal
 */
final class Gotenberg9PayloadConverter
{
    private const CHROMIUM_PREFIX = '/forms/chromium/';
    private const LIBRE_OFFICE_PREFIX = '/forms/libreoffice/';
    private const PIPE_ENDPOINT = '/forms/pdf/pipe';

    /** Endpoints replaced by {@see self::PIPE_ENDPOINT}. */
    private const PDF_ENGINES_ENDPOINTS = [
        ConvertPdfBuilder::ENDPOINT,
        EmbedPdfBuilder::ENDPOINT,
        EncryptPdfBuilder::ENDPOINT,
        FacturXPdfBuilder::ENDPOINT,
        FlattenPdfBuilder::ENDPOINT,
        MergePdfBuilder::ENDPOINT,
        OptimizePdfBuilder::ENDPOINT,
        RotatePdfBuilder::ENDPOINT,
        SplitPdfBuilder::ENDPOINT,
        StampPdfBuilder::ENDPOINT,
        WatermarkPdfBuilder::ENDPOINT,
    ];

    /** Quality Gotenberg 8 falls back to. */
    private const DEFAULT_IMAGE_QUALITY = '80';

    private const CHROMIUM_FIELDS = [
        'generateDocumentOutline' => 'nativeBookmarks',
        'generateTaggedPdf' => 'nativeTaggedPdf',
        'nativePageRanges' => 'nativePages',
    ];

    private const LIBRE_OFFICE_FIELDS = [
        'exportBookmarks' => 'nativeBookmarks',
        'generateTaggedPdf' => 'nativeTaggedPdf',
        'losslessImageCompression' => 'nativeLosslessImageCompression',
        'maxImageResolution' => 'nativeMaxImageResolution',
        'nativePageRanges' => 'nativePages',
        'nativeWatermarkFontHeight' => 'nativeWatermarkFontSize',
        'nativeWatermarkFontName' => 'nativeWatermarkFont',
        'nativeWatermarkRotateAngle' => 'nativeWatermarkRotation',
        'quality' => 'nativeQuality',
        'reduceImageResolution' => 'nativeReduceImageResolution',
        'singlePageSheets' => 'singlePage',
    ];

    /** LibreOffice ignores the first one, and Gotenberg 9 no longer converts to PDF/A with LibreOffice. */
    private const LIBRE_OFFICE_REMOVED_FIELDS = ['firstPageOnLeft', 'nativePdfFormats'];

    private const LIBRE_OFFICE_VALUES = [
        'initialView' => ['default', 'outline', 'thumbnails'],
        'magnification' => ['default', 'fitWindow', 'fitWidth', 'fitVisible', 'zoom'],
        'pageLayout' => ['default', 'singlePage', 'oneColumn', 'twoColumnRight'],
    ];

    private const PERMISSIONS = [
        'allowPrinting' => 'print',
        'allowCopying' => 'extractText',
        'allowModifying' => 'modifyContent',
        'allowAnnotating' => 'modifyAnnotations',
        'allowFillingForms' => 'fillForms',
        'allowAssembling' => 'assemble',
    ];

    private const METADATA = [
        'Title' => 'title',
        'Author' => 'author',
        'Subject' => 'subject',
        'Keywords' => 'keywords',
        'Creator' => 'creator',
        'Producer' => 'producer',
        'CreationDate' => 'creationDate',
        'ModDate' => 'modDate',
    ];

    /** Fields replaced by a stage. */
    private const STAGE_FIELDS = [
        'merge',
        'titleBookmarks',
        'autoIndexBookmarks',
        'bookmarks',
        'splitMode',
        'splitSpan',
        'splitUnify',
        'rotateAngle',
        'rotatePages',
        'flatten',
        'optimizeImages',
        'imageQuality',
        'metadata',
        'embedsMetadata',
        'pdfa',
        'pdfua',
        'facturxConformanceLevel',
        'facturxDocumentType',
        'facturxVersion',
        'userPassword',
        'ownerPassword',
        'allowPrinting',
        'allowCopying',
        'allowModifying',
        'allowAnnotating',
        'allowFillingForms',
        'allowAssembling',
    ];

    public static function convertEndpoint(string $endpoint): string
    {
        return \in_array($endpoint, self::PDF_ENGINES_ENDPOINTS, true) ? self::PIPE_ENDPOINT : $endpoint;
    }

    public static function convertPayload(string $endpoint, Payload $payload, LoggerInterface|null $logger = null): Payload
    {
        return new Payload(
            self::convertBody($endpoint, $payload->getBodyOptions()),
            self::convertHeaders($payload->getHeadersOptions(), $logger),
        );
    }

    /**
     * @param list<array<string, string|DataPart>> $options
     *
     * @return list<array<string, string|DataPart>>
     */
    private static function convertBody(string $endpoint, array $options): array
    {
        if (
            !str_starts_with($endpoint, self::CHROMIUM_PREFIX)
            && !str_starts_with($endpoint, self::LIBRE_OFFICE_PREFIX)
            && !\in_array($endpoint, self::PDF_ENGINES_ENDPOINTS, true)
        ) {
            return $options;
        }

        $body = [];
        $stageFields = [];
        $attachments = [];
        $facturXXml = null;

        foreach ($options as $option) {
            foreach ($option as $name => $value) {
                if ($value instanceof DataPart && 'embeds' === $name) {
                    $filename = (string) $value->getFilename();
                    // Files are told apart by their name only, which an attachment may share with a file to process.
                    $uploadedName = \sprintf('attachment-%d-%s', \count($attachments) + 1, $filename);
                    $attachments[$uploadedName] = $filename;
                    $body[] = ['files' => self::rename($value, $uploadedName)];
                } elseif ($value instanceof DataPart && 'facturxXml' === $name) {
                    $facturXXml = (string) $value->getFilename();
                    $body[] = ['files' => $value];
                } elseif (str_starts_with($name, 'stamp') || str_starts_with($name, 'watermark')) {
                    throw self::unsupported(\sprintf('The %s options are not available.', str_starts_with($name, 'stamp') ? 'stamp' : 'watermark'));
                } elseif (!\is_string($value)) {
                    $body[] = [$name => $value];
                } elseif (\in_array($name, self::STAGE_FIELDS, true)) {
                    $stageFields[$name] = $value;
                } elseif ('downloadFrom' === $name) {
                    $body[] = [$name => self::convertDownloadFrom($value)];
                } else {
                    $body = [...$body, ...self::convertField($endpoint, $name, $value)];
                }
            }
        }

        $stages = self::createStages($endpoint, $stageFields, $attachments, $facturXXml);
        if ([] !== $stages) {
            $body[] = ['stages' => self::encode($stages)];
        }

        return $body;
    }

    /**
     * @return list<array<string, string>>
     */
    private static function convertField(string $endpoint, string $name, string $value): array
    {
        if (str_starts_with($endpoint, self::CHROMIUM_PREFIX)) {
            return [[self::CHROMIUM_FIELDS[$name] ?? $name => $value]];
        }

        if (!str_starts_with($endpoint, self::LIBRE_OFFICE_PREFIX)) {
            return [[$name => $value]];
        }

        if (\in_array($name, self::LIBRE_OFFICE_REMOVED_FIELDS, true)) {
            return [];
        }

        $value = match ($name) {
            'initialView', 'magnification', 'pageLayout' => self::LIBRE_OFFICE_VALUES[$name][(int) $value] ?? $value,
            'nativeWatermarkColor' => \sprintf('#%06x', (int) $value),
            // From tenths of a degree to degrees.
            'nativeWatermarkRotateAngle' => (string) ((int) $value / 10),
            default => $value,
        };

        return [[self::LIBRE_OFFICE_FIELDS[$name] ?? $name => $value]];
    }

    /**
     * The stages follow the order in which Gotenberg 8 applied the matching fields, except for the PDF/A and PDF/UA
     * conversions: any later change would break the conformance.
     *
     * @param array<string, string> $fields
     * @param array<string, string> $attachments
     *
     * @return list<array<string, mixed>>
     */
    private static function createStages(string $endpoint, array $fields, array $attachments, string|null $facturXXml): array
    {
        $metadata = self::createMetadata($fields);

        $assembleStages = [
            ...self::createMergeStages($endpoint, $fields),
            ...self::createSplitStages($fields),
        ];

        return [
            // Gotenberg 8 merged and split the files restricted by an owner password only. Gotenberg 9 refuses to merge
            // them as they are. Without a password, this stage leaves the other files untouched.
            ...([] !== $assembleStages ? [['op' => 'decrypt']] : []),
            ...$assembleStages,
            ...self::createRotateStages($fields),
            ...(FlattenPdfBuilder::ENDPOINT === $endpoint || self::isEnabled($fields, 'flatten') ? [['op' => 'flatten-form']] : []),
            ...self::createOptimizeStages($endpoint, $fields),
            ...self::createBookmarksStages($fields),
            ...([] !== $metadata ? [['op' => 'set-metadata', ...$metadata]] : []),
            ...self::createAttachStages($fields, $attachments),
            ...self::createRemediateStages($fields, $facturXXml, $metadata['title'] ?? null),
            ...self::createEncryptStages($fields),
        ];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createMergeStages(string $endpoint, array $fields): array
    {
        if (MergePdfBuilder::ENDPOINT !== $endpoint && !self::isEnabled($fields, 'merge')) {
            return [];
        }

        // Without bookmarks by file, Gotenberg 9 keeps those of the merged files, as "autoIndexBookmarks" asked for.
        return [self::isEnabled($fields, 'titleBookmarks') ? ['op' => 'merge', 'fileBookmarks' => new \stdClass()] : ['op' => 'merge']];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createSplitStages(array $fields): array
    {
        $span = $fields['splitSpan'] ?? '';

        return match ($fields['splitMode'] ?? null) {
            null => [],
            'intervals' => [['op' => 'split', 'every' => (int) $span]],
            default => [
                ['op' => 'select', 'pages' => $span],
                ...(self::isEnabled($fields, 'splitUnify') ? [] : [['op' => 'split', 'every' => 1]]),
            ],
        };
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createRotateStages(array $fields): array
    {
        if (!isset($fields['rotateAngle'])) {
            return [];
        }

        $stage = ['op' => 'rotate', 'angle' => (int) $fields['rotateAngle']];
        if (isset($fields['rotatePages'])) {
            $stage['pages'] = $fields['rotatePages'];
        }

        return [$stage];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createOptimizeStages(string $endpoint, array $fields): array
    {
        if (OptimizePdfBuilder::ENDPOINT !== $endpoint && !self::isEnabled($fields, 'optimizeImages')) {
            return [];
        }

        return [['op' => 'optimize', 'imageQuality' => (int) ($fields['imageQuality'] ?? self::DEFAULT_IMAGE_QUALITY)]];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createBookmarksStages(array $fields): array
    {
        $bookmarks = self::decode($fields['bookmarks'] ?? '[]');
        if ([] === $bookmarks) {
            return [];
        }

        if (!array_is_list($bookmarks)) {
            throw self::unsupported('The bookmarks by filename are not available.');
        }

        return [['op' => 'set-bookmarks', 'bookmarks' => self::convertBookmarks($bookmarks)]];
    }

    /**
     * @param array<mixed> $bookmarks
     *
     * @return list<array<string, mixed>>
     */
    private static function convertBookmarks(array $bookmarks): array
    {
        $converted = [];
        foreach ($bookmarks as $bookmark) {
            $entry = ['title' => $bookmark['title'], 'pageNumber' => $bookmark['page']];
            if ([] !== ($bookmark['children'] ?? [])) {
                $entry['children'] = self::convertBookmarks($bookmark['children']);
            }
            $converted[] = $entry;
        }

        return $converted;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<string, string>
     */
    private static function createMetadata(array $fields): array
    {
        $metadata = self::decode($fields['metadata'] ?? '[]');

        $unsupported = array_diff(array_keys($metadata), array_keys(self::METADATA));
        if ([] !== $unsupported) {
            throw self::unsupported(\sprintf('The metadata "%s" are not available.', implode('", "', $unsupported)));
        }

        $converted = [];
        foreach ($metadata as $name => $value) {
            if (null === $value) {
                continue;
            }

            $value = \is_array($value) ? implode(', ', $value) : (string) $value;
            $converted[self::METADATA[$name]] = \in_array($name, ['CreationDate', 'ModDate'], true) ? self::convertDate($name, $value) : $value;
        }

        return $converted;
    }

    /**
     * Gotenberg 9 only knows the dates of the PDF specification, such as "D:20261001090000+02'00'".
     */
    private static function convertDate(string $name, string $date): string
    {
        if (str_starts_with($date, 'D:')) {
            return $date;
        }

        try {
            // ExifTool, which Gotenberg 8 relied on, separates the parts of a day with colons.
            $dateTime = new \DateTimeImmutable(preg_replace('/^(\d{4}):(\d{2}):(\d{2})/', '$1-$2-$3', $date) ?? $date);
        } catch (\Exception $exception) {
            throw new InvalidBuilderConfiguration(\sprintf('The "%s" metadata must be a date, "%s" given.', $name, $date), previous: $exception);
        }

        return $dateTime->format('\D:YmdHis').str_replace(':', "'", $dateTime->format('P'))."'";
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $attachments
     *
     * @return list<array<string, mixed>>
     */
    private static function createAttachStages(array $fields, array $attachments): array
    {
        $metadata = self::decode($fields['embedsMetadata'] ?? '[]');

        $stages = [];
        foreach ($attachments as $uploadedName => $name) {
            $stages[] = ['op' => 'attach', 'file' => $uploadedName, 'name' => $name, ...array_filter($metadata[$name] ?? [])];
        }

        return $stages;
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createRemediateStages(array $fields, string|null $facturXXml, string|null $title): array
    {
        $format = $fields['pdfa'] ?? null;
        $universalAccess = self::isEnabled($fields, 'pdfua');

        if (null !== $facturXXml) {
            if (null !== $format && 'PDF/A-3b' !== $format) {
                throw self::unsupported(\sprintf('A Factur-X document cannot follow "%s", only "PDF/A-3b".', $format));
            }

            $format = 'Factur-X';
        }

        $profiles = array_values(array_filter([
            $format,
            $universalAccess ? ('PDF/A-4' === $format ? 'PDF/UA-2' : 'PDF/UA-1') : null,
        ]));
        if ([] === $profiles) {
            return [];
        }

        $stage = ['op' => 'remediate', 'profile' => 1 === \count($profiles) ? $profiles[0] : $profiles];
        if ($universalAccess && null !== $title) {
            $stage['title'] = $title;
        }

        if (null !== $facturXXml) {
            $stage['xml'] = $facturXXml;
            $stage['level'] = $fields['facturxConformanceLevel'] ?? '';
            if (isset($fields['facturxDocumentType'])) {
                $stage['documentType'] = $fields['facturxDocumentType'];
            }
        }

        return [$stage];
    }

    /**
     * @param array<string, string> $fields
     *
     * @return list<array<string, mixed>>
     */
    private static function createEncryptStages(array $fields): array
    {
        $stage = array_intersect_key($fields, ['userPassword' => true, 'ownerPassword' => true]);
        if ([] === $stage) {
            return [];
        }

        $permissions = [];
        foreach (self::PERMISSIONS as $field => $permission) {
            if (isset($fields[$field])) {
                $permissions[$permission] = self::isEnabled($fields, $field);
            }
        }

        return [['op' => 'encrypt', ...$stage, ...([] !== $permissions ? ['permissions' => $permissions] : [])]];
    }

    private static function convertDownloadFrom(string $value): string
    {
        $entries = [];
        foreach (self::decode($value) as $entry) {
            if ('' !== ($entry['field'] ?? '')) {
                throw self::unsupported('The option "field" in downloadFrom is not available.');
            }
            unset($entry['field']);
            $entries[] = $entry;
        }

        return self::encode($entries);
    }

    /**
     * @param array<string, mixed> $headers
     *
     * @return array<string, mixed>
     */
    private static function convertHeaders(array $headers, LoggerInterface|null $logger): array
    {
        if (isset($headers['Gotenberg-Webhook-Url']) && !isset($headers['Gotenberg-Webhook-Events-Url'])) {
            throw self::unsupported('The webhook requires an events URL, which also receives the errors.');
        }

        if (isset($headers['Gotenberg-Webhook-Error-Url'])) {
            $logger?->warning('Gotenberg {$operator} {$version} required: {$message}', [
                'operator' => '<',
                'version' => '9',
                'message' => 'The webhook error URL is not available, the events URL receives the errors.',
            ]);
        }

        unset($headers['Gotenberg-Webhook-Error-Url'], $headers['Gotenberg-Webhook-Error-Method']);

        return $headers;
    }

    private static function rename(DataPart $part, string $filename): DataPart
    {
        return new DataPart($part->getBody(), $filename, $part->getContentType());
    }

    /**
     * @param array<string, string> $fields
     */
    private static function isEnabled(array $fields, string $name): bool
    {
        return 'true' === ($fields[$name] ?? null);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $json): array
    {
        return json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<mixed> $value
     */
    private static function encode(array $value): string
    {
        try {
            return json_encode($value, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new JsonEncodingException(previous: $exception);
        }
    }

    private static function unsupported(string $message): VersionCompatibilityException
    {
        return VersionCompatibilityException::requires('<', '9', $message);
    }
}
