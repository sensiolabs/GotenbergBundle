<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Exception\InvalidBuilderConfiguration;
use Sensiolabs\GotenbergBundle\Tests\CollectDeprecationsTrait;

/**
 * @template T of BuilderInterface
 */
trait BookmarksTestCaseTrait
{
    /** @use BehaviorTrait<T> */
    use BehaviorTrait;

    use CollectDeprecationsTrait;

    abstract protected function assertGotenbergFormData(string $field, string $expectedValue): void;

    public function testBookmarksAsList(): void
    {
        $this->getDefaultBuilder()
            ->bookmarks([
                ['title' => 'Introduction', 'page' => 1, 'children' => []],
                ['title' => 'Appendix', 'page' => 5, 'children' => []],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('bookmarks', '[{"title":"Introduction","page":1,"children":[]},{"title":"Appendix","page":5,"children":[]}]');
    }

    public function testBookmarksWithChildren(): void
    {
        $this->getDefaultBuilder()
            ->bookmarks([
                ['title' => 'Introduction', 'page' => 1, 'children' => [
                    ['title' => 'Overview', 'page' => 1, 'children' => []],
                    ['title' => 'Getting Started', 'page' => 2, 'children' => []],
                ]],
                ['title' => 'Appendix', 'page' => 5, 'children' => []],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('bookmarks', '[{"title":"Introduction","page":1,"children":[{"title":"Overview","page":1,"children":[]},{"title":"Getting Started","page":2,"children":[]}]},{"title":"Appendix","page":5,"children":[]}]');
    }

    public function testBookmarksAsMap(): void
    {
        $this->getDefaultBuilder()
            ->bookmarks([
                '1_pdf.pdf' => [['title' => 'Introduction', 'page' => 1, 'children' => []]],
                '2_pdf.pdf' => [['title' => 'Appendix', 'page' => 1, 'children' => []]],
            ])
            ->generate()
        ;

        $this->assertGotenbergFormData('bookmarks', '{"1_pdf.pdf":[{"title":"Introduction","page":1,"children":[]}],"2_pdf.pdf":[{"title":"Appendix","page":1,"children":[]}]}');
    }

    public function testAddBookmark(): void
    {
        $this->getDefaultBuilder()
            ->addBookmark('Introduction', 1)
            ->addBookmark('Appendix', 5, [['title' => 'Sub-section', 'page' => 5]])
            ->generate()
        ;

        $this->assertGotenbergFormData('bookmarks', '[{"title":"Introduction","page":1},{"title":"Appendix","page":5,"children":[{"title":"Sub-section","page":5}]}]');
    }

    public function testAddBookmarkThrowsOnInvalidPage(): void
    {
        $this->expectException(InvalidBuilderConfiguration::class);
        $this->expectExceptionMessage('Page number must be greater than or equal to 1, 0 given.');

        $this->getDefaultBuilder()->addBookmark('Introduction', 0);
    }

    public function testAutoIndexBookmarks(): void
    {
        $this->getDefaultBuilder()
            ->autoIndexBookmarks()
            ->generate()
        ;

        $this->assertGotenbergFormData('autoIndexBookmarks', 'true');
    }

    public function testAutoIndexBookmarksFalse(): void
    {
        $this->getDefaultBuilder()
            ->autoIndexBookmarks(false)
            ->generate()
        ;

        $this->assertGotenbergFormData('autoIndexBookmarks', 'false');
    }

    public function testTitleBookmarks(): void
    {
        $this->getDefaultBuilder()
            ->titleBookmarks()
            ->generate()
        ;

        $this->assertGotenbergFormData('titleBookmarks', 'true');
    }

    public function testTitleBookmarksFalse(): void
    {
        $this->getDefaultBuilder()
            ->titleBookmarks(false)
            ->generate()
        ;

        $this->assertGotenbergFormData('titleBookmarks', 'false');
    }

    public function testBookmarksAsMapIsDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->bookmarks(['1_pdf.pdf' => [['title' => 'Introduction', 'page' => 1]]]);
        });

        self::assertSame([
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Passing a map of filename to bookmarks to "%s::bookmarks()" is deprecated, pass a list with the page numbers of the merged PDF instead. It will be removed in 2.0.', $builder::class),
        ], $deprecations);
    }

    public function testBookmarksAsListIsNotDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->bookmarks([])->bookmarks([['title' => 'Introduction', 'page' => 1]])->addBookmark('Appendix', 5);
        });

        self::assertSame([], $deprecations);
    }

    public function testAutoIndexBookmarksIsDeprecated(): void
    {
        $builder = $this->getDefaultBuilder();

        $deprecations = $this->collectDeprecations(static function () use ($builder): void {
            $builder->autoIndexBookmarks();
        });

        self::assertSame([
            \sprintf('Since sensiolabs/gotenberg-bundle 1.5: Calling "%s::autoIndexBookmarks()" is deprecated. It will be removed in 2.0.', $builder::class),
        ], $deprecations);
    }
}
