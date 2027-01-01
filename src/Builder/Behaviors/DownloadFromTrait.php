<?php

namespace Sensiolabs\GotenbergBundle\Builder\Behaviors;

use Sensiolabs\GotenbergBundle\Builder\Attributes\NormalizeGotenbergPayload;
use Sensiolabs\GotenbergBundle\Builder\Attributes\WithConfigurationNode;
use Sensiolabs\GotenbergBundle\Builder\Behaviors\Dependencies\LoggerAwareTrait;
use Sensiolabs\GotenbergBundle\Builder\BodyBag;
use Sensiolabs\GotenbergBundle\Builder\Util\NormalizerFactory;
use Sensiolabs\GotenbergBundle\Builder\Util\ValidatorFactory;
use Sensiolabs\GotenbergBundle\Enumeration\DownloadFromField;
use Sensiolabs\GotenbergBundle\NodeBuilder\ArrayNodeBuilder;
use Sensiolabs\GotenbergBundle\NodeBuilder\EnumNodeBuilder;
use Sensiolabs\GotenbergBundle\NodeBuilder\ScalarNodeBuilder;

trait DownloadFromTrait
{
    use LoggerAwareTrait;

    abstract protected function getBodyBag(): BodyBag;

    /**
     * Sets download from to download each entry (file) in parallel (URLs MUST return a Content-Disposition header with a filename parameter.).
     *
     * The "field" option is deprecated since 1.5 and will be removed in 2.0.
     *
     * @param list<array{url: string, extraHttpHeaders?: array<string, string>, field?: DownloadFromField|string}> $downloadFrom
     *
     * @see https://gotenberg.dev/docs/8.x/webhook-download#download-from
     *
     * @example downloadFrom([['url' => 'http://example.com/url/to/file', 'extraHttpHeaders' => ['MyHeader' => 'MyValue']], ['url' => 'http://example.com/url/to/file', 'extraHttpHeaders' => ['MyHeaderOne' => 'MyValue', 'MyHeaderTwo' => 'MyValue']]])
     */
    #[WithConfigurationNode(new ArrayNodeBuilder('download_from', prototype: 'array', children: [
        new ScalarNodeBuilder('url', required: true, restrictTo: 'string'),
        new ArrayNodeBuilder('extraHttpHeaders', useAttributeAsKey: 'name', prototype: 'array', children: [
            new ScalarNodeBuilder('name', required: true),
            new ScalarNodeBuilder('value', required: true),
        ]),
        new EnumNodeBuilder('field', callback: DownloadFromField::class),
    ]))]
    public function downloadFrom(array $downloadFrom): static
    {
        ValidatorFactory::download($downloadFrom);
        if ([] === $downloadFrom) {
            $this->getBodyBag()->unset('downloadFrom');

            return $this;
        }

        $this->logWarningIfVersionIs('<', '8.10', 'The option downloadFrom is not available.');

        foreach ($downloadFrom as $file) {
            if (\array_key_exists('field', $file)) {
                trigger_deprecation('sensiolabs/gotenberg-bundle', '1.5', 'Passing the "field" option to "%s::%s()" is deprecated. It will be removed in 2.0.', static::class, __FUNCTION__);

                $this->logWarningIfVersionIs('<', '8.28', 'The option "field" in downloadFrom is not available.');
                break;
            }
        }

        $value = $this->getBodyBag()->get('downloadFrom', []);

        foreach ($downloadFrom as $file) {
            $value[$file['url']] = $file;
        }

        $this->getBodyBag()->set('downloadFrom', $value);

        return $this;
    }

    #[NormalizeGotenbergPayload]
    private function normalizeDownloadFrom(): \Generator
    {
        yield 'downloadFrom' => NormalizerFactory::downloadFrom();
    }
}
