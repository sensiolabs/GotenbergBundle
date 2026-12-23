<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'test' => true,
    ]);

    $container->extension('sensiolabs_gotenberg', [
        'http_client' => 'gotenberg.mock_client',
        'version' => '50000.0.0',
        'default_options' => [
            'pdf' => [
                'html' => [
                    'user_password' => 'SENSITIVE_DATA',
                ],
                'office' => [
                    'password' => 'SENSITIVE_DATA',
                ],
            ],
        ],
    ]);
};
