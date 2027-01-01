<?php

namespace Sensiolabs\GotenbergBundle\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\Attributes\NormalizeGotenbergPayload;
use Sensiolabs\GotenbergBundle\Builder\Attributes\WithConfigurationNode;
use Sensiolabs\GotenbergBundle\Builder\BodyBag;
use Sensiolabs\GotenbergBundle\Builder\Util\NormalizerFactory;
use Sensiolabs\GotenbergBundle\NodeBuilder\BooleanNodeBuilder;
use Sensiolabs\GotenbergBundle\NodeBuilder\EnumNodeBuilder;
use Sensiolabs\GotenbergBundle\NodeBuilder\MetadataNodeBuilder;
use Sensiolabs\GotenbergBundle\NodeBuilder\ScalarNodeBuilder;

trait MetadataTrait
{
    abstract protected function getBodyBag(): BodyBag;

    /**
     * Resets the metadata.
     *
     * Common PDF metadata keys: Author, Copyright, CreationDate, Creator, Keywords,
     * Marked, ModDate, PDFVersion, Producer, Subject, Title, Trapped.
     *
     * Any ExifTool-compatible key is accepted, including custom XMP namespaces.
     *
     * For Factur-X/ZUGFeRD specifically, prefer `FacturXTrait::facturxXml()`, which uses
     * Gotenberg's dedicated `facturx*` form fields (>= 8.34) instead of raw `XMP-fx:*`
     * metadata keys.
     *
     * The keys other than Author, CreationDate, Creator, Keywords, ModDate, Producer, Subject
     * and Title are deprecated since 1.5 and will be removed in 2.0.
     *
     * @see https://gotenberg.dev/docs/8.x/convert-with-chromium/convert-html-to-pdf#metadata-pdf-engines
     * @see https://exiftool.org/TagNames/XMP.html#pdf
     *
     * @param array<string, mixed>&array{
     *      Author?: string,
     *      Copyright?: string,
     *      CreationDate?: string,
     *      Creator?: string,
     *      Keywords?: string,
     *      Marked?: bool,
     *      ModDate?: string,
     *      PDFVersion?: string,
     *      Producer?: string,
     *      Subject?: string,
     *      Title?: string,
     *      Trapped?: 'True'|'False'|'Unknown',
     *  } $metadata
     *
     * @example metadata(['Author' => 'SensioLabs', 'Subject' => 'Gotenberg'])
     */
    #[WithConfigurationNode(new MetadataNodeBuilder('metadata', children: [
        new ScalarNodeBuilder('Author'),
        new ScalarNodeBuilder('Copyright'),
        new ScalarNodeBuilder('CreationDate'),
        new ScalarNodeBuilder('Creator'),
        new ScalarNodeBuilder('Keywords'),
        new BooleanNodeBuilder('Marked'),
        new ScalarNodeBuilder('ModDate'),
        new ScalarNodeBuilder('PDFVersion'),
        new ScalarNodeBuilder('Producer'),
        new ScalarNodeBuilder('Subject'),
        new ScalarNodeBuilder('Title'),
        new EnumNodeBuilder('Trapped', values: ['True', 'False', 'Unknown']),
    ]))]
    public function metadata(array $metadata): static
    {
        $this->logWarningIfVersionIs('<', '8.3', 'The metadata option is not available.');

        $this->deprecateMetadataKeys($metadata);

        $this->getBodyBag()->set('metadata', $metadata);

        return $this;
    }

    /**
     * If you want to add metadata from the ones already loaded in the configuration.
     *
     * @example addMetadata('key', 'value')
     */
    public function addMetadata(string $key, string $value): static
    {
        $this->logWarningIfVersionIs('<', '8.3', 'The metadata option is not available.');

        $this->deprecateMetadataKeys([$key => $value]);

        $this->getBodyBag()->set('metadata', [$key => $value] + $this->getBodyBag()->get('metadata', []));

        return $this;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function deprecateMetadataKeys(array $metadata): void
    {
        $supported = ['Author', 'CreationDate', 'Creator', 'Keywords', 'ModDate', 'Producer', 'Subject', 'Title'];

        $deprecated = array_diff(array_keys($metadata), $supported);
        if ([] === $deprecated) {
            return;
        }

        trigger_deprecation('sensiolabs/gotenberg-bundle', '1.5', 'Setting the "%s" metadata with "%s" is deprecated, only "%s" will be supported in 2.0.', implode('", "', $deprecated), static::class, implode('", "', $supported));
    }

    #[NormalizeGotenbergPayload]
    private function normalizeMetadata(): \Generator
    {
        yield 'metadata' => NormalizerFactory::json();
    }
}
