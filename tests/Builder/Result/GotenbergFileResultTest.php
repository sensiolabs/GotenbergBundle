<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Builder\Result;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Sensiolabs\GotenbergBundle\Exception\ProcessorException;
use Sensiolabs\GotenbergBundle\Processor\InMemoryProcessor;
use Sensiolabs\GotenbergBundle\Processor\ProcessorInterface;
use Symfony\Component\HttpClient\Chunk\ErrorChunk;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Response\ResponseStream;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

class GotenbergFileResultTest extends TestCase
{
    private function getGotenbergFileResult(
        ResponseStreamInterface|null $stream = null,
        ProcessorInterface|null $processor = null,
        string $disposition = HeaderUtils::DISPOSITION_ATTACHMENT,
    ): GotenbergFileResult {
        if (null === $stream) {
            $mockResponse = new MockResponse((static function (): \Generator {
                yield 'first';
                yield 'second';
                yield 'last';
            })(), [
                'response_headers' => [
                    'content-type' => 'application/pdf',
                    'content-disposition' => 'inline; filename=test.pdf',
                ],
            ]);

            $client = new MockHttpClient([$mockResponse]);

            $response = $client->request('GET', '/dummy');

            $stream = $client->stream($response);
        }

        if (null === $processor) {
            $processor = new class(self::assertSame(...)) implements ProcessorInterface {
                public function __construct(
                    private readonly \Closure $assertSame,
                ) {
                }

                public function __invoke(string|null $fileName): \Generator
                {
                    $expectedContent = ['', 'first', 'second'];

                    foreach ($expectedContent as $value) {
                        $chunk = yield;

                        ($this->assertSame)($value, $chunk->getContent());
                    }

                    return 'finished';
                }
            };
        }

        return new GotenbergFileResult($stream, $processor, $disposition);
    }

    public function testProcessorIsCalledWithEveryChunkOnProcess(): void
    {
        $fileResult = $this->getGotenbergFileResult();

        $result = $fileResult->process();
        self::assertSame('finished', $result);
    }

    public function testProcessorIsCalledWithEveryChunkOnStream(): void
    {
        $fileResult = $this->getGotenbergFileResult(disposition: HeaderUtils::DISPOSITION_ATTACHMENT);

        $streamResponse = $fileResult->stream();

        $headers = $streamResponse->headers->all();

        self::assertArrayHasKey('x-accel-buffering', $headers);
        self::assertSame('no', $headers['x-accel-buffering'][0]);

        self::assertArrayHasKey('content-disposition', $headers);
        self::assertSame('attachment; filename=test.pdf', $headers['content-disposition'][0]);

        ob_start();
        $streamResponse->sendContent();

        $output = ob_get_clean();

        self::assertSame('firstsecondlast', $output);
    }

    public function testStreamDoesNotForwardStaleTransportHeaders(): void
    {
        $mockResponse = new MockResponse('decompressed pdf content', [
            'response_headers' => [
                'content-type' => 'application/pdf',
                'content-disposition' => 'inline; filename=test.pdf',
                'content-encoding' => 'gzip',
                'content-length' => '42',
                'transfer-encoding' => 'chunked',
                'connection' => 'keep-alive, X-Proxy-Hop',
                'keep-alive' => 'timeout=5',
                'upgrade' => 'h2c',
                'x-proxy-hop' => 'foo',
                'x-end-to-end' => 'bar',
            ],
        ]);

        $client = new MockHttpClient([$mockResponse]);
        $stream = $client->stream($client->request('GET', '/dummy'));

        $fileResult = new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);

        $headers = $fileResult->stream()->headers;

        self::assertFalse($headers->has('content-encoding'));
        self::assertFalse($headers->has('content-length'));
        self::assertFalse($headers->has('transfer-encoding'));
        self::assertFalse($headers->has('connection'));
        self::assertFalse($headers->has('keep-alive'));
        self::assertFalse($headers->has('upgrade'));
        self::assertFalse($headers->has('x-proxy-hop'));
        self::assertSame('application/pdf', $headers->get('content-type'));
        self::assertSame('bar', $headers->get('x-end-to-end'));
    }

    public function testGetGotenbergVersion(): void
    {
        $mockResponse = new MockResponse('pdf content', [
            'response_headers' => [
                'content-type' => 'application/pdf',
                'gotenberg-version' => '8.39.0',
            ],
        ]);

        $client = new MockHttpClient([$mockResponse]);
        $stream = $client->stream($client->request('GET', '/dummy'));

        $fileResult = new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);

        self::assertSame('8.39.0', $fileResult->getGotenbergVersion());
    }

    public function testGetGotenbergVersionIsNullWhenHeaderIsMissing(): void
    {
        $fileResult = $this->getGotenbergFileResult();

        self::assertNull($fileResult->getGotenbergVersion());
    }

    public function testCannotProcessedAnAlreadyProcessedQuery(): void
    {
        $fileResult = $this->getGotenbergFileResult();

        $result = $fileResult->process();
        self::assertSame('finished', $result);

        self::expectException(ProcessorException::class);
        self::expectExceptionMessage('Already processed query.');
        $fileResult->process();
    }

    public function testCanChangeProcessorOnTheFly(): void
    {
        $fileResult = $this->getGotenbergFileResult();
        $fileResult->processor(new InMemoryProcessor());
        $fileResult->processor(new InMemoryProcessor());

        self::addToAssertionCount(1);
    }

    public function testCannotChangeProcessorOnTheFlyIfAlreadyProcessed(): void
    {
        $fileResult = $this->getGotenbergFileResult();

        $fileResult->process();

        self::expectException(ProcessorException::class);
        self::expectExceptionMessage('Already processed query.');
        $fileResult->processor(new InMemoryProcessor());
    }

    public function testCanChangeDispositionOnTheFly(): void
    {
        $fileResult = $this->getGotenbergFileResult();
        $fileResult->setDisposition(HeaderUtils::DISPOSITION_ATTACHMENT);
        $fileResult->setDisposition(HeaderUtils::DISPOSITION_INLINE);

        self::addToAssertionCount(1);
    }

    public function testCannotChangeDispositionOnTheFlyIfAlreadyProcessed(): void
    {
        $fileResult = $this->getGotenbergFileResult();

        $fileResult->process();

        self::expectException(ProcessorException::class);
        self::expectExceptionMessage('Already processed query.');
        $fileResult->setDisposition(HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    public function testClientExceptionContainsGotenbergErrorMessage(): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse('Invalid HTTP status code from the main page: 404: Not Found', [
            'http_code' => 409,
            'response_headers' => ['content-type' => 'text/plain; charset=UTF-8'],
        ]));

        try {
            $fileResult->process();
            self::fail('A ClientException should have been thrown.');
        } catch (ClientException $e) {
            self::assertSame('HTTP 409 returned for "https://example.com/forms/chromium/convert/url": Invalid HTTP status code from the main page: 404: Not Found', $e->getMessage());
            self::assertSame(409, $e->getCode());
            self::assertInstanceOf(HttpExceptionInterface::class, $e->getPrevious());
        }
    }

    public function testClientExceptionKeepsHttpClientMessageForGenericGotenbergError(): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse('Internal Server Error', [
            'http_code' => 500,
            'response_headers' => ['content-type' => 'text/plain; charset=UTF-8'],
        ]));

        self::expectException(ClientException::class);
        self::expectExceptionCode(500);
        self::expectExceptionMessage('HTTP 500 returned for "https://example.com/forms/chromium/convert/url": Internal Server Error');
        $fileResult->process();
    }

    public function testClientExceptionIgnoresNonPlainTextBody(): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse('<html><body><h1>502 Bad Gateway</h1></body></html>', [
            'http_code' => 502,
            'response_headers' => ['content-type' => 'text/html'],
        ]));

        self::expectException(ClientException::class);
        self::expectExceptionCode(502);
        self::expectExceptionMessageMatches('/^HTTP 502 returned for "[^"]+"\.$/');
        $fileResult->process();
    }

    public function testClientExceptionIsThrownWhenErrorBodyCannotBeRead(): void
    {
        $body = (static function (): \Generator {
            yield 'Invalid HTTP status';
            throw new TransportException('Connection closed.');
        })();

        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse($body, [
            'http_code' => 409,
            'response_headers' => ['content-type' => 'text/plain; charset=UTF-8'],
        ]));

        self::expectException(ClientException::class);
        self::expectExceptionCode(409);
        self::expectExceptionMessage('HTTP 409 returned for "https://example.com/forms/chromium/convert/url".');
        $fileResult->process();
    }

    public function testTransportErrorIsOnlyThrownAsClientException(): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse(info: ['error' => 'Connection refused']));

        try {
            $fileResult->process();
            self::fail('A ClientException should have been thrown.');
        } catch (ClientException $e) {
            self::assertSame('Connection refused', $e->getMessage());
            self::assertInstanceOf(TransportExceptionInterface::class, $e->getPrevious());
        }

        // Destroying the result must not throw the same error again.
        unset($fileResult);
    }

    public function testClientExceptionIsThrownAgainOnTheNextCall(): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse(info: ['error' => 'Connection refused']));

        try {
            $fileResult->getFileName();
            self::fail('A ClientException should have been thrown.');
        } catch (ClientException $e) {
        }

        try {
            $fileResult->process();
            self::fail('A ClientException should have been thrown again.');
        } catch (ClientException $again) {
            self::assertSame($e, $again);
        }
    }

    public function testClientExceptionIsKeptWhenTheStreamFailsBeforeItsFirstChunk(): void
    {
        $stream = new ResponseStream((static function (): \Generator {
            yield from [];

            throw new TransportException('Circuit open.');
        })());

        $fileResult = new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);

        self::expectException(ClientException::class);
        self::expectExceptionMessage('Circuit open.');
        $fileResult->process();
    }

    public function testPendingTimeoutIsNotThrownAgainAfterAnHttpError(): void
    {
        $client = new MockHttpClient([new MockResponse('Internal Server Error', ['http_code' => 500])]);
        $response = $client->request('POST', '/forms/chromium/convert/url');

        // Headers received after a first idle timeout leave a timeout chunk at the head of the stream.
        $stream = new ResponseStream((static function () use ($response): \Generator {
            yield $response => new ErrorChunk(0, 'Idle timeout reached.');
        })());

        $fileResult = new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);

        try {
            $fileResult->process();
            self::fail('A ClientException should have been thrown.');
        } catch (ClientException $e) {
            self::assertSame(500, $e->getCode());
            self::assertInstanceOf(HttpExceptionInterface::class, $e->getPrevious());
        }

        // Destroying the result and its stream must not throw the pending timeout.
        unset($fileResult, $stream);
    }

    #[DataProvider('provideGotenbergErrorMessages')]
    public function testClientExceptionCapsGotenbergErrorMessage(string $body, string $expected): void
    {
        $fileResult = $this->getFailingGotenbergFileResult(new MockResponse($body, [
            'http_code' => 409,
            'response_headers' => ['content-type' => 'text/plain; charset=UTF-8'],
        ]));

        self::expectException(ClientException::class);
        self::expectExceptionMessageMatches('/^HTTP 409 returned for "[^"]+": '.preg_quote($expected, '/').'$/');
        $fileResult->process();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideGotenbergErrorMessages(): iterable
    {
        yield 'at the limit' => [str_repeat('a', 4096), str_repeat('a', 4096)];
        yield 'over the limit' => [str_repeat('a', 4097), str_repeat('a', 4096).'…'];
        yield 'multi-byte character on the limit' => [str_repeat('a', 4095).'éb', str_repeat('a', 4095).'…'];
    }

    private function getFailingGotenbergFileResult(MockResponse $mockResponse): GotenbergFileResult
    {
        $client = new MockHttpClient([$mockResponse]);
        $stream = $client->stream($client->request('POST', '/forms/chromium/convert/url'));

        return new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);
    }
}
