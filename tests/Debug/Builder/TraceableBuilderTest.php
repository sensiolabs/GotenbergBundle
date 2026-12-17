<?php

declare(strict_types=1);

namespace Sensiolabs\GotenbergBundle\Tests\Debug\Builder;

use PHPUnit\Framework\TestCase;
use Sensiolabs\GotenbergBundle\Builder\BuilderFileInterface;
use Sensiolabs\GotenbergBundle\Builder\Result\GotenbergFileResult;
use Sensiolabs\GotenbergBundle\Debug\Builder\TraceableBuilder;
use Sensiolabs\GotenbergBundle\Exception\ClientException;
use Sensiolabs\GotenbergBundle\Processor\InMemoryProcessor;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

class TraceableBuilderTest extends TestCase
{
    public function testProcessThrowsTheClientExceptionOnTransportError(): void
    {
        $inner = new class implements BuilderFileInterface {
            public function generate(): GotenbergFileResult
            {
                $client = new MockHttpClient([new MockResponse(info: ['error' => 'Connection refused'])]);
                $stream = $client->stream($client->request('POST', '/forms/chromium/convert/url'));

                return new GotenbergFileResult($stream, new InMemoryProcessor(), HeaderUtils::DISPOSITION_ATTACHMENT);
            }
        };

        $builder = new TraceableBuilder($inner, null);
        $result = $builder->generate();

        self::assertNull($builder->getFiles()[0]['size']);
        self::assertNull($builder->getFiles()[0]['fileName']);

        try {
            $result->process();
            self::fail('A ClientException should have been thrown.');
        } catch (ClientException $e) {
            self::assertSame('Connection refused', $e->getMessage());
            self::assertInstanceOf(TransportExceptionInterface::class, $e->getPrevious());
        }
    }
}
