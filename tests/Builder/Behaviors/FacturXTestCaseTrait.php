<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Enumeration\FacturXConformanceLevel;
use Sensiolabs\GotenbergBundle\Enumeration\FacturXDocumentType;
use Sensiolabs\GotenbergBundle\Tests\CollectDeprecationsTrait;
use Symfony\Component\Filesystem\Path;

/**
 * @template T of BuilderInterface
 */
trait FacturXTestCaseTrait
{
    /** @use BehaviorTrait<T> */
    use BehaviorTrait;

    use CollectDeprecationsTrait;

    abstract protected function assertGotenbergFormData(string $field, string $expectedValue): void;

    abstract protected function assertGotenbergFormDataFile(string $name, string $contentType, string $path): void;

    public function testFacturxXml(): void
    {
        $this->withGotenbergVersion('8.34.0');

        $this->getDefaultBuilder()
            ->facturxXml('embed/factur-x.xml', FacturXConformanceLevel::EN16931)
            ->generate()
        ;

        $this->assertGotenbergFormDataFile('facturxXml', 'application/xml', self::FIXTURE_DIR.'/embed/factur-x.xml');
    }

    public function testFacturxXmlFromSplFileInfo(): void
    {
        $this->withGotenbergVersion('8.34.0');

        $this->getDefaultBuilder()
            ->facturxXml(new \SplFileInfo(Path::canonicalize(self::FIXTURE_DIR.'/embed/factur-x.xml')), FacturXConformanceLevel::EN16931)
            ->generate()
        ;

        $this->assertGotenbergFormDataFile('facturxXml', 'application/xml', self::FIXTURE_DIR.'/embed/factur-x.xml');
    }

    public function testFacturxConformanceLevel(): void
    {
        $this->withGotenbergVersion('8.34.0');

        $this->getDefaultBuilder()
            ->facturxXml('embed/factur-x.xml', FacturXConformanceLevel::BasicWL)
            ->generate()
        ;

        $this->assertGotenbergFormDataFile('facturxXml', 'application/xml', self::FIXTURE_DIR.'/embed/factur-x.xml');
        $this->assertGotenbergFormData('facturxConformanceLevel', 'BASIC WL');
    }

    public function testFacturxDocumentType(): void
    {
        $this->withGotenbergVersion('8.34.0');

        $this->getDefaultBuilder()
            ->facturxXml('embed/factur-x.xml', FacturXConformanceLevel::EN16931)
            ->facturxDocumentType(FacturXDocumentType::Order)
            ->generate()
        ;

        $this->assertGotenbergFormData('facturxDocumentType', 'ORDER');
    }

    public function testFacturxVersion(): void
    {
        $this->withGotenbergVersion('8.34.0');

        $this->getDefaultBuilder()
            ->facturxXml('embed/factur-x.xml', FacturXConformanceLevel::EN16931)
            ->facturxVersion('1.0')
            ->generate()
        ;

        $this->assertGotenbergFormData('facturxVersion', '1.0');
    }

    public function testFacturxVersionIsDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->facturxVersion('1.0');
        });

        self::assertSame([
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Calling "%s::facturxVersion()" is deprecated. It will be removed in 2.0.', $builder::class),
        ], $deprecations);
    }
}
