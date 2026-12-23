<?php

namespace Sensiolabs\GotenbergBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\GotenbergInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfilerTest extends AbstractGotenbergWebTestCase
{
    /**
     * @return iterable<string, array{\Closure(GotenbergInterface): void}>
     */
    public static function provideBuilder(): iterable
    {
        yield 'html' => [
            static function (GotenbergInterface $gotenberg): void {
                $gotenberg->pdf()->html()
                    ->contentFile(__DIR__.'/../Fixtures/files/content.html')
                    ->userPassword(userPassword: 'SENSITIVE_DATA')
                    ->ownerPassword('SENSITIVE_DATA')
                    ->generate()
                ;
            },
        ];

        yield 'office' => [
            static function (GotenbergInterface $gotenberg): void {
                $gotenberg->pdf()->office()
                    ->downloadFrom([['url' => 'http://example.invalid/document.docx']])
                    ->password('SENSITIVE_DATA')
                    ->generate()
                ;
            },
        ];
    }

    /**
     * @param \Closure(GotenbergInterface): void $generate
     */
    #[DataProvider('provideBuilder')]
    public function testProfileMasksSecrets(\Closure $generate): void
    {
        static::bootKernel(['test_case' => 'Profiler', 'debug' => true]);

        $gotenberg = static::getContainer()->get('alias.gotenberg');
        self::assertInstanceOf(GotenbergInterface::class, $gotenberg);

        $generate($gotenberg);

        $collector = static::getContainer()->get('alias.sensiolabs_gotenberg.data_collector');
        self::assertInstanceOf(GotenbergDataCollector::class, $collector);

        $collector->collect(new Request(), new Response());
        $collector->lateCollect();
        self::assertCount(1, $collector->getFiles());

        $profile = serialize($collector);

        self::assertFalse(str_contains($profile, 'SENSITIVE_DATA'), 'The profile contains sensitive data.');
        self::assertTrue(str_contains($profile, '******'), 'The profile does not contain masked values.');
    }
}
