<?php

use Sensiolabs\GotenbergBundle\DataCollector\GotenbergDataCollector;
use Sensiolabs\GotenbergBundle\Debug\Client\TraceableGotenbergClient;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergPdf;
use Sensiolabs\GotenbergBundle\Debug\TraceableGotenbergScreenshot;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use function Symfony\Component\DependencyInjection\Loader\Configurator\abstract_arg;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('sensiolabs_gotenberg.traceable_pdf', TraceableGotenbergPdf::class)
        ->decorate('sensiolabs_gotenberg.pdf')
        ->args([
            new Reference('.inner'),
        ])
    ;

    $services->set('sensiolabs_gotenberg.traceable_screenshot', TraceableGotenbergScreenshot::class)
        ->decorate('sensiolabs_gotenberg.screenshot')
        ->args([
            new Reference('.inner'),
        ])
    ;

    $services->set('sensiolabs_gotenberg.traceable_client', TraceableGotenbergClient::class)
        ->decorate('sensiolabs_gotenberg.client')
        ->args([
            new Reference('.inner'),
        ])
    ;

    $services->set('sensiolabs_gotenberg.data_collector', GotenbergDataCollector::class)
        ->args([
            service('sensiolabs_gotenberg.version_fetcher'),
            service('sensiolabs_gotenberg.pdf'),
            service('sensiolabs_gotenberg.screenshot'),
            abstract_arg('All builder classes, by type and name, will be set by the extension.'),
            service('sensiolabs_gotenberg.client'),
            abstract_arg('All default options, by builder class, will be set by the extension.'),
        ])
        ->tag('data_collector', ['template' => '@SensiolabsGotenberg/Collector/sensiolabs_gotenberg.html.twig', 'id' => 'sensiolabs_gotenberg'])
    ;
};
