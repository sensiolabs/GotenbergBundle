<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Sensiolabs\GotenbergBundle\GotenbergInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set('gotenberg.mock_client', MockHttpClient::class)
            ->args([
                inline_service(MockResponse::class)->args(['pdf content', ['response_headers' => ['content-type' => 'application/pdf']]]),
            ])
        ->alias('alias.gotenberg', GotenbergInterface::class)
            ->public()
        ->alias('alias.sensiolabs_gotenberg.data_collector', 'sensiolabs_gotenberg.data_collector')
            ->public()
    ;
};
