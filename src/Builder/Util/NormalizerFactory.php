<?php

namespace Sensiolabs\GotenbergBundle\Builder\Util;

use Psr\Log\LoggerInterface;
use Sensiolabs\GotenbergBundle\Builder\ValueObject\RenderedPart;
use Sensiolabs\GotenbergBundle\Builder\ValueObject\StreamedPart;
use Sensiolabs\GotenbergBundle\Enumeration\DownloadFromField;
use Sensiolabs\GotenbergBundle\Enumeration\Unit;
use Sensiolabs\GotenbergBundle\Exception\InvalidBuilderConfiguration;
use Sensiolabs\GotenbergBundle\Exception\JsonEncodingException;
use Sensiolabs\GotenbergBundle\Version\Version;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

class NormalizerFactory
{
    /**
     * @return (\Closure(string, mixed): list<array<string, mixed>>)
     */
    public static function noop(): \Closure
    {
        return static fn (string $key, mixed $value) => yield [$key => $value];
    }

    /**
     * @return (\Closure(string, mixed, Version, LoggerInterface|null): list<array<string, string>>)
     */
    public static function unit(): \Closure
    {
        return static function (string $key, mixed $value, Version $version, LoggerInterface|null $logger): \Generator {
            [$value, $unit] = Unit::parse($value, Unit::Inches);

            if ($version->isLowerThan('8.3')) {
                if (Unit::Inches !== $unit) {
                    $logger?->warning('Gotenberg {$operator} {$version} required: {$message}', [
                        'operator' => '>=',
                        'version' => '8.3',
                        'message' => "Forcing inches unit instead of '{$unit->value}'.",
                    ]);
                }

                yield [$key => (string) $value];

                return;
            }

            yield [$key => $value.$unit->value];
        };
    }

    /**
     * @return (\Closure(string, array<string, array{url: string, extraHttpHeaders?: array<string, string>, field?: DownloadFromField|string}>): list<array<string, string>>)
     */
    public static function downloadFrom(): \Closure
    {
        return static function (string $key, array $value) {
            $entries = [];
            foreach ($value as $entry) {
                if (isset($entry['field']) && $entry['field'] instanceof DownloadFromField) {
                    $entry['field'] = $entry['field']->value;
                }
                $entries[] = $entry;
            }

            try {
                yield [$key => json_encode($entries, \JSON_THROW_ON_ERROR)];
            } catch (\JsonException $exception) {
                throw new JsonEncodingException(previous: $exception);
            }
        };
    }

    /**
     * @return (\Closure(string, array<string, mixed>): list<array<string, string>>)
     */
    public static function json(bool $associative = true): \Closure
    {
        return static function (string $key, array $value) use ($associative) {
            try {
                yield [$key => json_encode($associative ? $value : array_values($value), \JSON_THROW_ON_ERROR)];
            } catch (\JsonException $exception) {
                throw new JsonEncodingException(previous: $exception);
            }
        };
    }

    /**
     * @return (\Closure(string, list<Cookie|array{name: string, value: string, domain: string, path?: string|null, secure?: bool|null, httpOnly?: bool|null, sameSite?: 'Strict'|'Lax'|null}>): list<array<string, string>>)
     */
    public static function cookie(): \Closure
    {
        return static function (string $key, array $value) {
            $cookies = [];
            foreach ($value as $cookie) {
                if ($cookie instanceof Cookie) {
                    $c = [
                        'name' => $cookie->getName(),
                        'value' => $cookie->getValue(),
                        'domain' => $cookie->getDomain(),
                        'path' => $cookie->getPath(),
                        'secure' => $cookie->isSecure(),
                        'httpOnly' => $cookie->isHttpOnly(),
                        'sameSite' => $cookie->getSameSite(),
                    ];

                    $cookies[] = $c;
                } else {
                    $cookies[] = $cookie;
                }
            }

            try {
                yield [$key => json_encode($cookies, \JSON_THROW_ON_ERROR)];
            } catch (\JsonException $exception) {
                throw new JsonEncodingException(previous: $exception);
            }
        };
    }

    /**
     * @return (\Closure(string, bool): list<array<string, string>>)
     */
    public static function bool(): \Closure
    {
        return static fn (string $key, bool $value) => yield [$key => $value ? 'true' : 'false'];
    }

    /**
     * @return (\Closure(string, int): list<array<string, string>>)
     */
    public static function int(): \Closure
    {
        return static fn (string $key, int $value) => yield [$key => (string) $value];
    }

    /**
     * @return (\Closure(string, string): list<array<string, string>>)
     */
    public static function hexColor(): \Closure
    {
        return static fn (string $key, string $value) => yield [$key => (string) hexdec(ltrim($value, '#'))];
    }

    /**
     * @return (\Closure(string, float): list<array<string, string>>)
     */
    public static function float(): \Closure
    {
        return static function (string $key, mixed $value) {
            [$left, $right] = sscanf((string) $value, '%d.%s') ?? [$value, ''];

            return yield [$key => $left.'.'.($right ?? '0')];
        };
    }

    /**
     * @return (\Closure(string, \BackedEnum): list<array<string, string>>)
     */
    public static function enum(): \Closure
    {
        return static fn (string $key, \BackedEnum $value) => yield [$key => (string) $value->value];
    }

    /**
     * @return (\Closure(string, RenderedPart|StreamedPart|\SplFileInfo): list<array{files: DataPart}>)
     */
    public static function content(): \Closure
    {
        return static function (string $key, RenderedPart|StreamedPart|\SplFileInfo $value) {
            if ($value instanceof RenderedPart) {
                yield ['files' => new DataPart($value->body, $value->type->value, 'text/html')];
            } elseif ($value instanceof StreamedPart) {
                yield ['files' => new StreamedDataPart($value->renderer, $value->type->value, 'text/html')];
            } else {
                yield ['files' => new DataPart(new File($value, $key))];
            }
        };
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array{files: DataPart}>)
     */
    public static function asset(): \Closure
    {
        /** @var \Closure(string, array<string, \SplFileInfo>): list<array{files: DataPart}> */
        return self::files('files');
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array{embeds: DataPart}>)
     */
    public static function embed(): \Closure
    {
        /** @var \Closure(string, array<string, \SplFileInfo>): list<array{embeds: DataPart}> */
        return self::files('embeds');
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array{stamp: DataPart}>)
     */
    public static function stamp(): \Closure
    {
        /** @var \Closure(string, array<string, \SplFileInfo>): list<array{stamp: DataPart}> */
        return self::files('stamp');
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array{watermark: DataPart}>)
     */
    public static function watermark(): \Closure
    {
        /** @var \Closure(string, array<string, \SplFileInfo>): list<array{watermark: DataPart}> */
        return self::files('watermark');
    }

    /**
     * @return (\Closure(string, array<string, mixed>): list<array<string, string>>)
     */
    public static function stampOptions(): \Closure
    {
        return self::options('stamp');
    }

    /**
     * @return (\Closure(string, array<string, mixed>): list<array<string, string>>)
     */
    public static function watermarkOptions(): \Closure
    {
        return self::options('watermark');
    }

    /**
     * @return (\Closure(string, array<string, mixed>): list<array<string, string>>)
     */
    private static function options(string $prefix): \Closure
    {
        return static function (string $key, array $options) use ($prefix) {
            yield [$key => self::encodeOptions($prefix, $options)];
        };
    }

    /**
     * @return (\Closure(string, list<array{
     *     source: \BackedEnum,
     *     expression?: string,
     *     pages?: string,
     *     options?: array<string, mixed>,
     *     file?: \SplFileInfo,
     * }>): list<array<string, string|DataPart>>)
     */
    public static function stamps(): \Closure
    {
        return self::stampEntries('stamp');
    }

    /**
     * @return (\Closure(string, list<array{
     *     source: \BackedEnum,
     *     expression?: string,
     *     pages?: string,
     *     options?: array<string, mixed>,
     *     file?: \SplFileInfo,
     * }>): list<array<string, string|DataPart>>)
     */
    public static function watermarks(): \Closure
    {
        return self::stampEntries('watermark');
    }

    /**
     * Gotenberg pairs the repeated {prefix}Source, {prefix}Expression, {prefix}Pages and {prefix}Options fields by index,
     * so gaps are filled with empty values. Uploaded files are consumed in order by the "image" and "pdf" entries.
     *
     * @return (\Closure(string, list<array{
     *     source: \BackedEnum,
     *     expression?: string,
     *     pages?: string,
     *     options?: array<string, mixed>,
     *     file?: \SplFileInfo,
     * }>): list<array<string, string|DataPart>>)
     */
    private static function stampEntries(string $prefix): \Closure
    {
        return static function (string $key, array $entries) use ($prefix) {
            $fields = ['Pages' => [], 'Options' => []];

            foreach ($entries as $index => $entry) {
                yield [$prefix.'Source' => (string) $entry['source']->value];
                // Image and pdf entries send their filename, as expected by Gotenberg < 8.36.
                yield [$prefix.'Expression' => $entry['expression'] ?? (isset($entry['file']) ? $entry['file']->getFilename() : '')];

                if (isset($entry['pages'])) {
                    $fields['Pages'][$index] = $entry['pages'];
                }

                if (isset($entry['options'])) {
                    $fields['Options'][$index] = self::encodeOptions($prefix, $entry['options']);
                }

                if (isset($entry['file'])) {
                    yield [$prefix => new DataPart(new File($entry['file']))];
                }
            }

            foreach ($fields as $suffix => $values) {
                if ([] === $values) {
                    continue;
                }

                foreach (array_keys($entries) as $index) {
                    yield [$prefix.$suffix => $values[$index] ?? ''];
                }
            }
        };
    }

    /**
     * Gotenberg decodes the options as a map of strings: numbers are cast, other values are rejected.
     *
     * @param array<string, mixed> $options
     */
    private static function encodeOptions(string $prefix, array $options): string
    {
        $strings = [];
        foreach ($options as $name => $value) {
            $strings[$name] = match (true) {
                \is_string($value) => $value,
                \is_int($value), \is_float($value) => (string) $value,
                default => throw new InvalidBuilderConfiguration(\sprintf('The "%s" %s option must be a string or a number, "%s" given.', $name, $prefix, get_debug_type($value))),
            };
        }

        try {
            return json_encode($strings, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new JsonEncodingException(previous: $exception);
        }
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array{facturxXml: DataPart}>)
     */
    public static function facturxXml(): \Closure
    {
        /** @var \Closure(string, array<string, \SplFileInfo>): list<array{facturxXml: DataPart}> */
        return self::files('facturxXml');
    }

    /**
     * @return (\Closure(string, array<string, \SplFileInfo>): list<array<string, DataPart>>)
     */
    private static function files(string $type): \Closure
    {
        return static function (string $key, array $assets) use ($type) {
            foreach ($assets as $asset) {
                yield [$type => new DataPart(new File($asset))];
            }
        };
    }

    /**
     * @return (\Closure(string, array<string, mixed>): list<array<string, string>>)
     */
    public static function route(RequestContext|null $requestContext, UrlGeneratorInterface $urlGenerator): \Closure
    {
        return static function (string $key, array $value) use ($requestContext, $urlGenerator) {
            [$route, $parameters] = $value;

            $context = $urlGenerator->getContext();

            if (null !== $requestContext) {
                $urlGenerator->setContext($requestContext);
            }

            try {
                yield ['url' => $urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL)];
            } finally {
                $urlGenerator->setContext($context);
            }
        };
    }
}
