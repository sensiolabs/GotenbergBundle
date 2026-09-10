<?php

namespace Sensiolabs\GotenbergBundle\Builder\Behaviors\Chromium;

use Sensiolabs\GotenbergBundle\Builder\Attributes\WithConfigurationNode;
use Sensiolabs\GotenbergBundle\Builder\Behaviors\Dependencies\AssetBaseDirFormatterAwareTrait;
use Sensiolabs\GotenbergBundle\Builder\Behaviors\Dependencies\TwigAwareTrait;
use Sensiolabs\GotenbergBundle\Builder\BodyBag;
use Sensiolabs\GotenbergBundle\Builder\ValueObject\RenderedPart;
use Sensiolabs\GotenbergBundle\Builder\ValueObject\StreamedPart;
use Sensiolabs\GotenbergBundle\Enumeration\Part;
use Sensiolabs\GotenbergBundle\Exception\PartRenderingException;
use Sensiolabs\GotenbergBundle\NodeBuilder\BooleanNodeBuilder;
use Sensiolabs\GotenbergBundle\Twig\GotenbergRuntime;

/**
 * Rendering helpers shared by the Chromium content traits.
 *
 * @internal
 */
trait PartTrait
{
    use AssetBaseDirFormatterAwareTrait;
    use TwigAwareTrait;

    private bool $lazy = false;

    abstract protected function getBodyBag(): BodyBag;

    /**
     * Only render templates when the HTTP request is sent, streaming the HTML chunk by chunk to keep memory usage
     * minimal. Rendering errors are then thrown during the request instead of when calling this method.
     *
     * @example lazy()
     */
    #[WithConfigurationNode(new BooleanNodeBuilder('lazy'))]
    public function lazy(bool $lazy = true): static
    {
        $this->lazy = $lazy;

        return $this;
    }

    /**
     * @param string               $template #Template
     * @param array<string, mixed> $context
     *
     * @throws PartRenderingException if the template could not be rendered
     */
    protected function withRenderedPart(Part $part, string $template, array $context = []): static
    {
        $twig = $this->getTwig();
        $context['_builder'] = $this;

        try {
            $loadedTemplate = $twig->load($template);
        } catch (\Throwable $t) {
            throw new PartRenderingException(\sprintf('Could not render template "%s" into PDF part "%s". %s', $template, $part->value, $t->getMessage()), previous: $t);
        }

        // Rendering is deferred until the request body is sent, so the HTML is streamed chunk by chunk to Gotenberg
        // instead of being buffered in memory.
        $renderer = function () use ($twig, $loadedTemplate, $template, $part, $context): \Generator {
            $runtime = $twig->getRuntime(GotenbergRuntime::class);
            $runtime->setBuilder($this);

            try {
                foreach ($loadedTemplate->stream($context) as $chunk) {
                    yield $chunk;

                    // The runtime is shared: another streamed part may have rendered - and reset it - while this
                    // generator was suspended on the yield above.
                    $runtime->setBuilder($this);
                }
            } catch (\Throwable $t) {
                throw new PartRenderingException(\sprintf('Could not render template "%s" into PDF part "%s". %s', $template, $part->value, $t->getMessage()), previous: $t);
            } finally {
                $runtime->setBuilder(null);
            }
        };

        if (false === $this->lazy) {
            $html = '';
            foreach ($renderer() as $chunk) {
                $html .= $chunk;
            }

            $this->getBodyBag()->set($part->value, new RenderedPart($part, $html));

            return $this;
        }

        $this->getBodyBag()->set($part->value, new StreamedPart($part, $renderer));

        return $this;
    }

    protected function withRawPart(Part $part, string $html): static
    {
        $this->getBodyBag()->set($part->value, new RenderedPart($part, $html));

        return $this;
    }

    /**
     * @throws PartRenderingException if the template could not be rendered
     */
    protected function withFilePart(Part $part, string $path): static
    {
        $resolvedPath = $this->getAssetBaseDirFormatter()->resolve($path);
        if (!file_exists($resolvedPath)) {
            throw new PartRenderingException(\sprintf('Could not render file into PDF part "%s". File located at "%s" is not found.', $part->value, $resolvedPath));
        }

        $this->getBodyBag()->set($part->value, new \SplFileInfo($resolvedPath));

        return $this;
    }
}
