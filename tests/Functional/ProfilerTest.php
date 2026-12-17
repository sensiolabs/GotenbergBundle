<?php

namespace Sensiolabs\GotenbergBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\GotenbergInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfilerTest extends AbstractGotenbergWebTestCase
{
    /**
     * @return iterable<string, array{\Closure(GotenbergInterface): void, list<string>}>
     */
    public static function provideBuilder(): iterable
    {
        yield 'html' => [
            static function (GotenbergInterface $gotenberg): void {
                $gotenberg->pdf()->html()
                    ->contentFile(__DIR__.'/../Fixtures/files/content.html')
                    ->userPassword('SENSITIVE_DATA')
                    ->ownerPassword('SENSITIVE_DATA')
                    ->extraHttpHeaders(['X-Header' => 'SENSITIVE_DATA'])
                    ->cookies([['name' => 'array_cookie', 'value' => 'SENSITIVE_DATA', 'domain' => 'example.invalid']])
                    ->setCookie('object_cookie', Cookie::create('object_cookie', 'SENSITIVE_DATA', domain: 'example.invalid'))
                    ->generate()
                ;
            },
            ['X-Header', 'array_cookie', 'object_cookie', 'X-Config-Header', 'config_cookie'],
        ];

        yield 'office' => [
            static function (GotenbergInterface $gotenberg): void {
                $gotenberg->pdf()->office()
                    ->downloadFrom([['url' => 'http://example.invalid/document.docx', 'extraHttpHeaders' => ['X-Download-Header' => 'SENSITIVE_DATA']]])
                    ->password('SENSITIVE_DATA')
                    ->generate()
                ;
            },
            ['X-Download-Header'],
        ];

        yield 'url' => [
            static function (GotenbergInterface $gotenberg): void {
                $gotenberg->pdf()->url()
                    ->url('http://example.invalid')
                    ->webhookUrl('http://example.invalid/webhook')
                    ->webhookExtraHeaders(['X-Webhook-Header' => 'SENSITIVE_DATA'])
                    ->generateAsync()
                ;
            },
            ['X-Webhook-Header'],
        ];
    }

    /**
     * @param \Closure(GotenbergInterface): void $generate
     * @param list<string>                       $names
     */
    #[DataProvider('provideBuilder')]
    public function testProfileMasksSecrets(\Closure $generate, array $names): void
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

        foreach ($names as $name) {
            self::assertTrue(str_contains($profile, $name), \sprintf('The profile does not contain the name "%s".', $name));
        }

        self::assertTrue(str_contains($profile, '******'), 'The profile does not contain masked values.');
    }
}
