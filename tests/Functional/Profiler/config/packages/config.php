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
                    'extra_http_headers' => ['X-Config-Header' => 'SENSITIVE_DATA'],
                    'cookies' => [['name' => 'config_cookie', 'value' => 'SENSITIVE_DATA', 'domain' => 'example.invalid']],
                ],
                'office' => [
                    'password' => 'SENSITIVE_DATA',
                ],
            ],
        ],
    ]);
};
