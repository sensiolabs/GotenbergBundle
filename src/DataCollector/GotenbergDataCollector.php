<?php

namespace Sensiolabs\GotenbergBundle\DataCollector;

use Sensiolabs\GotenbergBundle\Builder\BuilderInterface;
use Sensiolabs\GotenbergBundle\Debug\Builder\TraceableBuilder;
use Sensiolabs\GotenbergBundle\Debug\Client\TraceableGotenbergClient;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergPdf;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergScreenshot;
use Sensiolabs\GotenbergBundle\Version\VersionFetcherInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\HttpKernel\DataCollector\LateDataCollectorInterface;
use Symfony\Component\VarDumper\Caster\ArgsStub;
use Symfony\Component\VarDumper\Caster\CutArrayStub;
use Symfony\Component\VarDumper\Cloner\Data;

final class GotenbergDataCollector extends DataCollector implements LateDataCollectorInterface
{
    private const MASK = '******';

    /**
     * Keys of secret values, in the payload, the method calls and the configuration.
     * Keep in sync with the #[\SensitiveParameter] parameters and the configuration nodes of the builders.
     */
    private const SECRET_KEYS = ['userPassword', 'ownerPassword', 'password', 'user_password', 'owner_password'];

    /**
     * Keys of HTTP headers. Header names stay visible, values are masked.
     */
    private const HEADERS_KEYS = ['headers', 'extraHttpHeaders', 'extra_http_headers', 'Gotenberg-Webhook-Extra-Http-Headers'];

    /**
     * Keys of values that the payload holds as JSON strings.
     */
    private const JSON_KEYS = ['extraHttpHeaders', 'cookies', 'downloadFrom', 'Gotenberg-Webhook-Extra-Http-Headers'];

    /**
     * @param ServiceLocator<TraceableBuilder|BuilderInterface> $builders
     * @param array<mixed>                                      $defaultOptions
     */
    public function __construct(
        private readonly VersionFetcherInterface $versionFetcher,
        private readonly TraceableGotenbergPdf $traceableGotenbergPdf,
        private readonly TraceableGotenbergScreenshot $traceableGotenbergScreenshot,
        private readonly ServiceLocator $builders,
        private readonly TraceableGotenbergClient $traceableGotenbergClient,
        private readonly array $defaultOptions,
    ) {
    }

    public function collect(Request $request, Response $response, \Throwable|null $exception = null): void
    {
        $this->data['version'] = 'N/A';
        $this->data['request_total_size'] = 0;
        $this->data['request_total_time'] = 0;
        $this->data['request_count'] = 0;
        $this->data['builders'] = [];

        foreach ($this->builders->getProvidedServices() as $id => $type) {
            $builder = $this->builders->get($id);

            if ($builder instanceof TraceableBuilder) {
                $builder = $builder->getInner();
            }

            if (str_starts_with($id, '.sensiolabs_gotenberg.pdf_builder.')) {
                [$id] = sscanf($id, '.sensiolabs_gotenberg.pdf_builder.%s');
            } elseif (str_starts_with($id, '.sensiolabs_gotenberg.screenshot_builder.')) {
                [$id] = sscanf($id, '.sensiolabs_gotenberg.screenshot_builder.%s') ?? [$id];
            }

            $this->data['builders'][$id] = [
                'class' => $builder::class,
                'default_options' => $this->defaultOptions[$id] ?? [],
            ];
        }
    }

    public function getName(): string
    {
        return 'sensiolabs_gotenberg';
    }

    public function lateCollect(): void
    {
        $this->lateCollectFiles($this->traceableGotenbergPdf->getBuilders(), 'pdf');
        $this->lateCollectFiles($this->traceableGotenbergScreenshot->getBuilders(), 'screenshot');

        if (\count($this->data['files'] ?? []) > 0) {
            $this->data['version'] = (string) $this->versionFetcher->get();
        }
    }

    /**
     * @param list<array{string, TraceableBuilder}> $builders
     */
    private function lateCollectFiles(array $builders, string $type): void
    {
        foreach ($builders as [$id, $builder]) {
            foreach ($builder->getFiles() as $request) {
                $this->data['request_total_time'] += $request['time'];
                $this->data['request_total_size'] += $request['size'] ?? 0;
                $this->data['files'][] = [
                    'builderClass' => $builder->getInner()::class,
                    'configuration' => [
                        'default_options' => $this->cloneVar($this->mask($this->defaultOptions[$type][$id] ?? [], $id)),
                    ],
                    'payload' => $this->cloneVar(
                        $this->maskPayload($this->traceableGotenbergClient->getPayload()[$this->getRequestCount()] ?? []),
                    ),
                    'type' => $type,
                    'request_type' => $request['type'],
                    'time' => $request['time'],
                    'memory' => $request['memory'],
                    'size' => $this->formatSize($request['size'] ?? 0),
                    'fileName' => $request['fileName'],
                    'calls' => array_map(function (array $call): array {
                        $args = array_map(static function (mixed $arg): mixed {
                            if (\is_array($arg)) {
                                return new CutArrayStub($arg, array_keys($arg));
                            }

                            return $arg;
                        }, $this->maskArguments($call['class'], $call['method'], $call['arguments']));

                        return [
                            'method' => $call['method'],
                            'stub' => $this->cloneVar(new ArgsStub($args, $call['method'], $call['class'])),
                        ];
                    }, $request['calls']),
                ];
            }

            $this->data['request_count'] += \count($builder->getFiles());
        }
    }

    /**
     * @param array{'headers'?: array<string, mixed>, 'body'?: list<array<string, mixed>>} $payload
     *
     * @return array{'headers'?: array<string, mixed>, 'body'?: list<array<string, mixed>>}
     */
    private function maskPayload(array $payload): array
    {
        foreach ($payload['body'] ?? [] as $index => $field) {
            foreach ($field as $name => $value) {
                $payload['body'][$index][$name] = $this->mask($value, $name);
            }
        }

        foreach ($payload['headers'] ?? [] as $name => $value) {
            $payload['headers'][$name] = $this->mask($value, $name);
        }

        return $payload;
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array<mixed>
     */
    private function maskArguments(string $class, string $method, array $arguments): array
    {
        if (!method_exists($class, $method)) {
            return $arguments;
        }

        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $sensitive = [] !== $parameter->getAttributes(\SensitiveParameter::class);

            foreach ([$parameter->getPosition(), $parameter->getName()] as $key) {
                if (!\array_key_exists($key, $arguments) || null === $arguments[$key]) {
                    continue;
                }

                $arguments[$key] = $sensitive ? self::MASK : $this->mask($arguments[$key], $parameter->getName());
            }
        }

        return $arguments;
    }

    /**
     * Replaces secret values with "******". Keeps the names of HTTP headers and cookies.
     */
    private function mask(mixed $value, int|string $key): mixed
    {
        if (null === $value) {
            return null;
        }

        if (\in_array($key, self::SECRET_KEYS, true)) {
            return self::MASK;
        }

        if (\is_string($value) && \in_array($key, self::JSON_KEYS, true)) {
            $decoded = json_decode($value, true);

            return \is_array($decoded) ? json_encode($this->mask($decoded, $key)) : $value;
        }

        if ($value instanceof Cookie) {
            return $value->withValue(self::MASK);
        }

        if (!\is_array($value)) {
            return $value;
        }

        if (\in_array($key, self::HEADERS_KEYS, true)) {
            return array_map(static fn (): string => self::MASK, $value);
        }

        if ('cookie' === $key) {
            return array_replace($value, ['value' => self::MASK]);
        }

        if ('cookies' === $key) {
            return array_map(fn (mixed $cookie): mixed => $this->mask($cookie, 'cookie'), $value);
        }

        foreach ($value as $name => $item) {
            $value[$name] = $this->mask($item, $name);
        }

        return $value;
    }

    /**
     * @param int<0, max> $size
     *
     * @return array{float, string}
     */
    private function formatSize(int $size): array
    {
        return match (true) {
            ($size / 1024 < 1) => [$size, 'B'],
            ($size / (1024 ** 2) < 1) => [round($size / 1024, 2), 'kB'],
            ($size / (1024 ** 3) < 1) => [round($size / (1024 ** 2), 2), 'MB'],
            ($size / (1024 ** 4) < 1) => [round($size / (1024 ** 3), 2), 'GB'],
            ($size / (1024 ** 5) < 1) => [round($size / (1024 ** 4), 2), 'TB'],
            default => throw new \LogicException('File too big'),
        };
    }

    public function getVersion(): string
    {
        return $this->data['version'] ?? '';
    }

    /**
     * @return list<array{
     *      builderClass: string,
     *      type: string,
     *      time: float,
     *      memory: int,
     *      size: int<0, max>|null,
     *      fileName: string,
     *      configuration: array<string, array<mixed, mixed>>,
     *      payload: Data,
     *      calls: list<array{
     *          method: string,
     *          stub: Data,
     *      }>
     * }>
     */
    public function getFiles(): array
    {
        return $this->data['files'] ?? [];
    }

    public function getRequestCount(): int
    {
        return $this->data['request_count'] ?? 0;
    }

    public function getRequestTotalTime(): int|float
    {
        return $this->data['request_total_time'] ?? 0.0;
    }

    /**
     * @return array{float, string}
     */
    public function getRequestTotalSize(): array
    {
        return $this->formatSize($this->data['request_total_size'] ?? 0);
    }
}
