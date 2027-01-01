<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Enumeration\DownloadFromField;
use Sensiolabs\GotenbergBundle\Tests\CollectDeprecationsTrait;

/**
 * @template T of BuilderInterface
 */
trait DownloadFromTestCaseTrait
{
    /** @use BehaviorTrait<T> */
    use BehaviorTrait;

    use CollectDeprecationsTrait;

    abstract protected function assertGotenbergFormData(string $field, string $expectedValue): void;

    public function testAddAnExternalResource(): void
    {
        $this->getDefaultBuilder()
            ->downloadFrom([
                [
                    'url' => 'http://url/to/file.com',
                    'extraHttpHeaders' => ['MyHeader' => 'MyValue', 'User-Agent' => 'MyValue'],
                ],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('downloadFrom', '[{"url":"http:\/\/url\/to\/file.com","extraHttpHeaders":{"MyHeader":"MyValue","User-Agent":"MyValue"}}]');
    }

    public function testAddAnExternalResourceWithField(): void
    {
        $this->getDefaultBuilder()
            ->downloadFrom([
                [
                    'url' => 'http://url/to/file.com',
                    'field' => 'watermark',
                ],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('downloadFrom', '[{"url":"http:\/\/url\/to\/file.com","field":"watermark"}]');
    }

    public function testAddAnExternalResourceWithFieldEnum(): void
    {
        $this->getDefaultBuilder()
            ->downloadFrom([
                [
                    'url' => 'http://url/to/file.com',
                    'field' => DownloadFromField::Watermark,
                ],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('downloadFrom', '[{"url":"http:\/\/url\/to\/file.com","field":"watermark"}]');
    }

    public function testUnsetDownloadResource(): void
    {
        $builder = $this->getDefaultBuilder()
            ->downloadFrom([
                [
                    'url' => 'http://url/to/file.com',
                    'extraHttpHeaders' => ['MyHeader' => 'MyValue', 'User-Agent' => 'MyValue'],
                ],
            ])
        ;

        self::assertArrayHasKey('downloadFrom', $builder->getBodyBag()->all());

        $builder->downloadFrom([]);
        self::assertArrayNotHasKey('downloadFrom', $builder->getBodyBag()->all());
    }

    public function testDownloadFromFieldIsDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->downloadFrom([['url' => 'http://url/to/file.com', 'field' => DownloadFromField::Watermark], ['url' => 'http://url/to/other.com', 'field' => 'stamp']]);
        });

        self::assertSame([
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Passing the "field" option to "%s::downloadFrom()" is deprecated. It will be removed in 2.0.', $builder::class),
        ], $deprecations);
    }

    public function testDownloadFromWithoutFieldIsNotDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->downloadFrom([['url' => 'http://url/to/file.com']]);
        });

        self::assertSame([], $deprecations);
    }
}
