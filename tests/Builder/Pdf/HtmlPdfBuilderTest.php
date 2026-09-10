<?php

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Pdf;

use PHPUnit\Framework\Attributes\TestWith;
use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Builder\Pdf\HtmlPdfBuilder;
use Sensiolabs\GotenbergBundle\Exception\MissingRequiredFieldException;
use Sensiolabs\GotenbergBundle\Exception\PartRenderingException;
use Sensiolabs\GotenbergBundle\Formatter\AssetBaseDirFormatter;
use Sensiolabs\GotenbergBundle\Test\Builder\GotenbergBuilderTestCase;
use Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors\ChromiumPdfTestCaseTrait;
use Sensiolabs\GotenbergBundle\Tests\Builder\Behaviors\EmbedTestCaseTrait;
use Sensiolabs\GotenbergBundle\Tests\CollectDeprecationsTrait;
use Sensiolabs\GotenbergBundle\Twig\GotenbergExtension;
use Sensiolabs\GotenbergBundle\Twig\GotenbergRuntime;
use Symfony\Component\DependencyInjection\Container;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * @extends GotenbergBuilderTestCase<HtmlPdfBuilder>
 */
final class HtmlPdfBuilderTest extends GotenbergBuilderTestCase
{
    /** @use ChromiumPdfTestCaseTrait<HtmlPdfBuilder> */
    use ChromiumPdfTestCaseTrait;
    use CollectDeprecationsTrait;

    /** @use EmbedTestCaseTrait<HtmlPdfBuilder> */
    use EmbedTestCaseTrait;

    protected function createBuilder(): HtmlPdfBuilder
    {
        return new HtmlPdfBuilder();
    }

    /**
     * @param HtmlPdfBuilder $builder
     */
    protected function initializeBuilder(BuilderInterface $builder, Container $container): HtmlPdfBuilder
    {
        return $builder
            ->contentFile('files/content.html')
        ;
    }

    public function testRequiredFormData(): void
    {
        $this->expectException(MissingRequiredFieldException::class);
        $this->expectExceptionMessage('Content is required');

        $this->getBuilder()
            ->generate()
        ;
    }

    public function testOutputFilename(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $this->getBuilder()
            ->contentFile('files/content.html')
            ->filename('test')
            ->generate()
        ;

        $this->assertGotenbergEndpoint('/forms/chromium/convert/html');
        $this->assertGotenbergHeader('Gotenberg-Output-Filename', 'test');
    }

    public function testWidth(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $this->getBuilder()
            ->contentFile('files/content.html')
            ->filename('test')
            ->paperWidth(200)
            ->paperHeight(150)
            ->generate()
        ;

        $this->assertGotenbergFormData('paperWidth', '200in');
        $this->assertGotenbergFormData('paperHeight', '150in');

        $this->assertGotenbergEndpoint('/forms/chromium/convert/html');
        $this->assertGotenbergHeader('Gotenberg-Output-Filename', 'test');
    }

    public function testWithTwigContentFile(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $twig = new Environment(new FilesystemLoader(self::FIXTURE_DIR), [
            'strict_variables' => true,
        ]);

        $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
            public function load(string $class): object|null
            {
                return GotenbergRuntime::class === $class ? new GotenbergRuntime() : null;
            }
        });

        $this->container->set('twig', $twig);

        $this->getBuilder()
            ->content('templates/content.html.twig', ['name' => 'world'])
            ->generate()
        ;

        $expected = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My PDF</title>
            </head>
            <body>
                <h1>Hello world!</h1>
                <img src="logo.png" />
            </body>
        </html>

        HTML;

        $this->assertContentFile('index.html', 'text/html', $expected);
    }

    public function testWithLazyTwigContent(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $twig = new Environment(new FilesystemLoader(self::FIXTURE_DIR), [
            'strict_variables' => true,
        ]);

        $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
            public function load(string $class): object|null
            {
                return GotenbergRuntime::class === $class ? new GotenbergRuntime() : null;
            }
        });

        $this->container->set('twig', $twig);

        $this->getBuilder()
            ->lazy()
            ->header('templates/header.html.twig', ['name' => 'world'])
            ->content('templates/content.html.twig', ['name' => 'world'])
            ->footer('templates/footer.html.twig', ['name' => 'world'])
            ->generate()
        ;

        $this->assertContentFileIsStreamed('header.html');
        $this->assertContentFileIsStreamed('index.html');
        $this->assertContentFileIsStreamed('footer.html');

        $this->assertContentFileContains('header.html', 'text/html', 'My Header');
        $this->assertContentFileContains('index.html', 'text/html', 'My PDF');
        $this->assertContentFileContains('footer.html', 'text/html', 'My Footer');
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testTwigContentRegistersAssetsFromTheTemplate(bool $lazy): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $twig = new Environment(new FilesystemLoader(self::FIXTURE_DIR), [
            'strict_variables' => true,
        ]);
        $twig->addExtension(new GotenbergExtension());
        $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
            public function load(string $class): object|null
            {
                return GotenbergRuntime::class === $class ? new GotenbergRuntime() : null;
            }
        });

        $this->container->set('twig', $twig);

        $this->getBuilder()
            ->lazy($lazy)
            ->content('templates/header_with_asset.html.twig', ['name' => 'world'])
            ->generate()
        ;

        $this->assertGotenbergFormDataFile('files', 'image/png', self::FIXTURE_DIR.'/assets/logo.png');
    }

    public function testWithRawHtmlWithHeaderAndFooterParts(): void
    {
        $this->getBuilder()
            ->headerRaw(<<<HTML
            <!DOCTYPE html>
            <html lang="en">
                <head>
                    <meta charset="utf-8" />
                    <title>My PDF Header</title>
                </head>
                <body>
                    <h1>Hello world!</h1>
                    <img src="logo.png" />
                </body>
            </html>
            HTML)
            ->contentRaw(<<<HTML
            <!DOCTYPE html>
            <html lang="en">
                <head>
                    <meta charset="utf-8" />
                    <title>My PDF</title>
                </head>
                <body>
                    <h2>Hello world!</h2>
                    <img src="logo.png" />
                </body>
            </html>
            HTML)
            ->footerRaw(<<<HTML
            <!DOCTYPE html>
            <html lang="en">
                <head>
                    <meta charset="utf-8" />
                    <title>My PDF Footer</title>
                </head>
                <body>
                    <h6>Hello world!</h6>
                    <img src="logo.png" />
                </body>
            </html>
            HTML)
            ->generate()
        ;

        $this->assertContentFile('header.html', 'text/html', <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My PDF Header</title>
            </head>
            <body>
                <h1>Hello world!</h1>
                <img src="logo.png" />
            </body>
        </html>
        HTML);

        $this->assertContentFile('index.html', 'text/html', <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My PDF</title>
            </head>
            <body>
                <h2>Hello world!</h2>
                <img src="logo.png" />
            </body>
        </html>
        HTML);

        $this->assertContentFile('footer.html', 'text/html', <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My PDF Footer</title>
            </head>
            <body>
                <h6>Hello world!</h6>
                <img src="logo.png" />
            </body>
        </html>
        HTML);
    }

    public function testWithTwigAndHeaderFooterParts(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $twig = new Environment(new FilesystemLoader(self::FIXTURE_DIR), [
            'strict_variables' => true,
        ]);

        $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
            public function load(string $class): object|null
            {
                return GotenbergRuntime::class === $class ? new GotenbergRuntime() : null;
            }
        });

        $this->container->set('twig', $twig);

        $this->getBuilder()
            ->header('templates/header.html.twig', ['name' => 'header'])
            ->content('templates/content.html.twig', ['name' => 'world'])
            ->footer('templates/footer.html.twig', ['name' => 'footer'])
            ->generate()
        ;

        $expectedHeader = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My Header</title>
            </head>
            <body>
                <h1>Hello header!</h1>
            </body>
        </html>

        HTML;

        $expectedContent = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My PDF</title>
            </head>
            <body>
                <h1>Hello world!</h1>
                <img src="logo.png" />
            </body>
        </html>

        HTML;

        $expectedFooter = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
            <head>
                <meta charset="utf-8" />
                <title>My Footer</title>
            </head>
            <body>
                <h1>Hello footer!</h1>
            </body>
        </html>

        HTML;

        $this->assertContentFile('header.html', 'text/html', $expectedHeader);
        $this->assertContentFile('index.html', 'text/html', $expectedContent);
        $this->assertContentFile('footer.html', 'text/html', $expectedFooter);
    }

    public function testFilesAsHeaderAndFooter(): void
    {
        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $this->getBuilder()
            ->headerFile('files/header.html')
            ->contentFile('files/content.html')
            ->footerFile('files/footer.html')
            ->filename('test')
            ->generate()
        ;

        $this->assertGotenbergEndpoint('/forms/chromium/convert/html');
        $this->assertGotenbergHeader('Gotenberg-Output-Filename', 'test');

        $this->assertContentFile('header.html');
        $this->assertContentFile('index.html');
        $this->assertContentFile('footer.html');
    }

    public function testWithInvalidTwigTemplate(): void
    {
        $this->expectException(PartRenderingException::class);

        $this->container->set('asset_base_dir_formatter', new AssetBaseDirFormatter(self::FIXTURE_DIR, [self::FIXTURE_DIR]));

        $twig = new Environment(new FilesystemLoader(self::FIXTURE_DIR), [
            'strict_variables' => true,
        ]);

        $twig->addRuntimeLoader(new class implements RuntimeLoaderInterface {
            public function load(string $class): object|null
            {
                return GotenbergRuntime::class === $class ? new GotenbergRuntime() : null;
            }
        });

        $this->container->set('twig', $twig);

        $this->getBuilder()
            ->content('templates/invalid.html.twig', ['name' => 'world'])
            ->generate()
        ;
    }

    public function testTwigDependencyRequirement(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Twig is required to use "Sensiolabs\GotenbergBundle\Builder\Behaviors\Dependencies\TwigAwareTrait::getTwig" method. Try to run "composer require symfony/twig-bundle".');

        $this->getBuilder()
            ->content('templates/content.html.twig', ['name' => 'world'])
            ->generate()
        ;
    }

    /**
     * Counterpart of the screenshot builders: PDF builders keep the real header*() and footer*()
     * implementation, no deprecation must be triggered.
     */
    public function testContentHeaderAndFooterAreNotDeprecated(): void
    {
        $deprecations = $this->collectDeprecations(function (): void {
            $this->getBuilder()
                ->contentRaw('<h2>The content</h2>')
                ->headerRaw('<h1>The header</h1>')
                ->footerRaw('<h6>The footer</h6>')
                ->generate()
            ;
        });

        self::assertSame([], $deprecations);

        $this->assertContentFile('header.html', 'text/html', '<h1>The header</h1>');
        $this->assertContentFile('index.html', 'text/html', '<h2>The content</h2>');
        $this->assertContentFile('footer.html', 'text/html', '<h6>The footer</h6>');
    }
}
