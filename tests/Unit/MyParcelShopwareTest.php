<?php

declare(strict_types=1);

use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;
use MyParcel\Shopware\MyParcelShopware;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

/**
 * The lifecycle of the plug-in runs while Shopware has it inactive, so the
 * Monolog channel of the plug-in is not in the container there. Without a logger
 * of its own the PDK installer writes to a NullLogger, and a migration that
 * fails during an update leaves no trace for the merchant.
 */
it('gives the plug-in lifecycle a logger that writes to the myparcel log', function () {
    $container = new Container(new ParameterBag([
        'kernel.logs_dir'    => '/var/log/shopware',
        'kernel.environment' => 'prod',
    ]));

    $plugin = new MyParcelShopware(true, dirname(__DIR__, 2));
    $plugin->setContainer($container);

    $logger = (new ReflectionMethod($plugin, 'createLifecycleLogger'))->invoke($plugin);

    expect($logger)->toBeInstanceOf(Logger::class);
    expect($logger->getName())->toBe('myparcel');

    $handler = $logger->getHandlers()[0];

    expect($handler)->toBeInstanceOf(RotatingFileHandler::class);
    expect($handler->getUrl())->toStartWith('/var/log/shopware/myparcel_prod-');
    expect($handler->getUrl())->toEndWith('.log');
});
