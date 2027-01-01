<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Tests\CollectDeprecationsTrait;

/**
 * @template T of BuilderInterface
 */
trait MetadataTestCaseTrait
{
    /** @use BehaviorTrait<T> */
    use BehaviorTrait;

    use CollectDeprecationsTrait;

    abstract protected function assertGotenbergFormData(string $field, string $expectedValue): void;

    public function testSetMetadataWithArray(): void
    {
        $this->getDefaultBuilder()
            ->metadata([
                'Author' => 'SensioLabs',
                'Creator' => 'SensioLabs',
                'Title' => 'GotenbergBundle',
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('metadata', '{"Author":"SensioLabs","Creator":"SensioLabs","Title":"GotenbergBundle"}');
    }

    public function testAddMetadataToExistingMetadata(): void
    {
        $this->getDefaultBuilder()
            ->metadata([
                'Author' => 'SensioLabs',
                'Creator' => 'SensioLabs',
                'Title' => 'GotenbergBundle',
            ])
            ->addMetadata('Title', 'MyBundle')
            ->generate()
        ;

        $this->assertGotenbergFormData('metadata', '{"Title":"MyBundle","Author":"SensioLabs","Creator":"SensioLabs"}');
    }

    public function testSetCustomXmpMetadata(): void
    {
        $this->getDefaultBuilder()
            ->metadata([
                'Author' => 'SensioLabs',
                'XMP-fx:DocumentType' => 'INVOICE',
                'XMP-fx:DocumentFileName' => 'factur-x.xml',
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('metadata', '{"Author":"SensioLabs","XMP-fx:DocumentType":"INVOICE","XMP-fx:DocumentFileName":"factur-x.xml"}');
    }

    public function testAddCustomXmpMetadataToExisting(): void
    {
        $this->getDefaultBuilder()
            ->metadata([
                'Author' => 'SensioLabs',
            ])
            ->addMetadata('XMP-fx:DocumentType', 'INVOICE')
            ->generate()
        ;

        $this->assertGotenbergFormData('metadata', '{"XMP-fx:DocumentType":"INVOICE","Author":"SensioLabs"}');
    }

    public function testUnsupportedMetadataAreDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->metadata(['Author' => 'SensioLabs', 'Copyright' => 'SensioLabs', 'Trapped' => 'True'])->addMetadata('XMP-fx:DocumentType', 'INVOICE');
        });

        self::assertSame([
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Setting the "Copyright", "Trapped" metadata with "%s" is deprecated, only "Author", "CreationDate", "Creator", "Keywords", "ModDate", "Producer", "Subject", "Title" will be supported in 2.0.', $builder::class),
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Setting the "XMP-fx:DocumentType" metadata with "%s" is deprecated, only "Author", "CreationDate", "Creator", "Keywords", "ModDate", "Producer", "Subject", "Title" will be supported in 2.0.', $builder::class),
        ], $deprecations);
    }

    public function testStandardMetadataAreNotDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->metadata(['Author' => 'a', 'CreationDate' => 'b', 'Creator' => 'c', 'Keywords' => 'd', 'ModDate' => 'e', 'Producer' => 'f', 'Subject' => 'g', 'Title' => 'h'])->addMetadata('Title', 'i');
        });

        self::assertSame([], $deprecations);
    }
}
