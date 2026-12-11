<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Pdk;

use MyParcel\Shopware\Checkout\SalesChannelContextHolder;
use MyParcel\Shopware\Pdk\Account\Repository\PdkAccountRepository;
use MyParcel\Shopware\Pdk\Api\BackendEndpointService;
use MyParcel\Shopware\Pdk\Api\FrontendEndpointService;
use MyParcel\Shopware\Pdk\Api\Guzzle7ClientAdapter;
use MyParcel\Shopware\Pdk\Audit\Repository\NoopAuditRepository;
use MyParcel\Shopware\Pdk\Cart\Repository\PdkCartRepository;
use MyParcel\Shopware\Pdk\Cron\SynchronousCronService;
use MyParcel\Shopware\Pdk\Currency\EuroCurrency;
use MyParcel\Shopware\Pdk\Frontend\FrontendRenderService;
use MyParcel\Shopware\Pdk\Installer\MigrationService;
use MyParcel\Shopware\Pdk\Language\LanguageService;
use MyParcel\Shopware\Pdk\Language\LocaleResolverInterface;
use MyParcel\Shopware\Pdk\Logger\PdkLogger;
use MyParcel\Shopware\Pdk\Order\Repository\PdkOrderNoteRepository;
use MyParcel\Shopware\Pdk\Order\Repository\PdkOrderRepository;
use MyParcel\Shopware\Pdk\Order\Writer\OrderDataWriter;
use MyParcel\Shopware\Pdk\Product\Repository\PdkProductRepository;
use MyParcel\Shopware\Pdk\Product\Writer\ProductSettingsWriter;
use MyParcel\Shopware\Pdk\Routing\UrlResolverInterface;
use MyParcel\Shopware\Pdk\Settings\Repository\PdkSettingsRepository;
use MyParcel\Shopware\Pdk\ShippingMethod\Repository\PdkShippingMethodRepository;
use MyParcel\Shopware\Pdk\Storage\ConfigStorageInterface;
use MyParcel\Shopware\Pdk\Tax\TaxService;
use MyParcel\Shopware\Pdk\Webhook\Repository\PdkWebhooksRepository;
use MyParcel\Shopware\Pdk\Webhook\Service\PdkWebhookService;
use MyParcelNL\Pdk\Api\Contract\ClientAdapterInterface;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\App\Api\Contract\BackendEndpointServiceInterface;
use MyParcelNL\Pdk\App\Api\Contract\FrontendEndpointServiceInterface;
use MyParcelNL\Pdk\App\Cart\Contract\PdkCartRepositoryInterface;
use MyParcelNL\Pdk\App\Installer\Contract\MigrationServiceInterface;
use MyParcelNL\Pdk\App\Order\Contract\OrderStatusServiceInterface;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderNoteRepositoryInterface;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface;
use MyParcelNL\Pdk\App\Order\Contract\PdkProductRepositoryInterface;
use MyParcelNL\Pdk\App\ShippingMethod\Contract\PdkShippingMethodRepositoryInterface;
use MyParcelNL\Pdk\App\Tax\Contract\TaxServiceInterface;
use MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhookServiceInterface;
use MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface;
use MyParcelNL\Pdk\Audit\Contract\PdkAuditRepositoryInterface;
use MyParcelNL\Pdk\Base\Contract\CronServiceInterface;
use MyParcelNL\Pdk\Base\PdkBootstrapper as AbstractPdkBootstrapper;
use MyParcelNL\Pdk\Frontend\Contract\FrontendRenderServiceInterface;
use MyParcelNL\Pdk\Frontend\Contract\ViewServiceInterface;
use MyParcelNL\Pdk\Language\Contract\LanguageServiceInterface;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Shipping\ShippingMethodCollection;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

/**
 * Hands Shopware-owned services to the PDK.
 *
 * The PDK builds its own php-di container, so anything Shopware constructs has to
 * be reachable from there. Call the setters before boot(): the container reads
 * them through the static factories below when it first resolves an entry.
 */
final class PdkBootstrapper extends AbstractPdkBootstrapper
{
    private static ?LoggerInterface $shopwareLogger = null;

    private static ?ShopwareServices $shopwareServices = null;

    private static ?ConfigStorageInterface $configStorage = null;

    /**
     * A static seam because the PDK declares boot() final and static, so there is
     * no instance to inject into. Shopware autowires the logger into the caller.
     */
    public static function setLogger(LoggerInterface $logger): void
    {
        self::$shopwareLogger = $logger;
    }

    /**
     * The same kind of seam as setLogger(), for the services behind the settings,
     * account, language, webhook, endpoint, order, product, cart, shipping method
     * and tax contracts.
     */
    public static function setServices(ShopwareServices $services): void
    {
        self::$shopwareServices = $services;
        self::$configStorage    = $services->configStorage;
    }

    /**
     * Hands the PDK its storage on its own, for the plug-in lifecycle. Shopware
     * does not have the plug-in's services in its container while it installs,
     * updates or uninstalls, so setServices() cannot run there, and the PDK
     * installer needs somewhere to read and write the settings.
     */
    public static function setConfigStorage(ConfigStorageInterface $storage): void
    {
        self::$configStorage = $storage;
    }

    /**
     * Container factory. Static, because php-di cannot compile an object value,
     * and the compiled container moves a closure body into another class.
     *
     * @internal Only the PDK container calls this.
     */
    public static function createLogger(): PdkLogger
    {
        return new PdkLogger(self::$shopwareLogger ?? new NullLogger());
    }

    /**
     * @internal Only the PDK container calls this.
     *
     * @throws \LogicException when neither setServices() nor setConfigStorage() has run
     */
    public static function getConfigStorage(): ConfigStorageInterface
    {
        return self::$configStorage
            ?? throw new \LogicException('PdkBootstrapper::setServices() or setConfigStorage() was not called');
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getLocaleResolver(): LocaleResolverInterface
    {
        return self::getShopwareServices()->localeResolver;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getUrlResolver(): UrlResolverInterface
    {
        return self::getShopwareServices()->urlResolver;
    }

    /**
     * @internal Only the PDK container calls this.
     *
     * @return EntityRepository<OrderCollection>
     */
    public static function getOrderRepository(): EntityRepository
    {
        return self::getShopwareServices()->orderRepository;
    }

    /**
     * @internal Only the PDK container calls this.
     *
     * @return EntityRepository<ProductCollection>
     */
    public static function getProductRepository(): EntityRepository
    {
        return self::getShopwareServices()->productRepository;
    }

    /**
     * @internal Only the PDK container calls this.
     *
     * @return EntityRepository<ShippingMethodCollection>
     */
    public static function getShippingMethodRepository(): EntityRepository
    {
        return self::getShopwareServices()->shippingMethodRepository;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getContextHolder(): SalesChannelContextHolder
    {
        return self::getShopwareServices()->contextHolder;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getCartService(): CartService
    {
        return self::getShopwareServices()->cartService;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getOrderStatusService(): OrderStatusServiceInterface
    {
        return self::getShopwareServices()->orderStatusService;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getEuroCurrency(): EuroCurrency
    {
        return self::getShopwareServices()->euroCurrency;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getOrderDataWriter(): OrderDataWriter
    {
        return self::getShopwareServices()->orderDataWriter;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getProductSettingsWriter(): ProductSettingsWriter
    {
        return self::getShopwareServices()->productSettingsWriter;
    }

    /**
     * @internal Only the PDK container calls this.
     */
    public static function getViewService(): ViewServiceInterface
    {
        return self::getShopwareServices()->viewService;
    }

    /**
     * These definitions are merged last, so they win over config/pdk.php.
     *
     * @return array<string, mixed>
     */
    protected function getAdditionalConfig(
        string $name,
        string $title,
        string $version,
        string $path,
        string $url
    ): array {
        // A compiled container is built once and cached, so its definitions must
        // not depend on which caller booted first. The Shopware-service entries
        // are therefore always bound, and fail only when something resolves them
        // without setServices(). The plug-in lifecycle boots without the
        // services and resolves only the config storage, which setConfigStorage()
        // supplies, and what the PDK installer reaches through it.
        return [
            // The PDK's own template binds PdkLoggerInterface to the (deprecated)
            // scoped PSR key, so both have to give the same instance. The
            // prefixed name is what exists at runtime: config/pdk.php is not
            // scoped, and neither is our src.
            PdkLoggerInterface::class                   => \_MyParcel\DI\factory([PdkBootstrapper::class, 'createLogger']),
            \_MyParcel\Psr\Log\LoggerInterface::class => \_MyParcel\DI\get(PdkLoggerInterface::class),
            ClientAdapterInterface::class               => \_MyParcel\DI\autowire(Guzzle7ClientAdapter::class),
            CronServiceInterface::class                 => \_MyParcel\DI\autowire(SynchronousCronService::class),
            // The PDK puts "myparcelcom_" before every settings key by default.
            // SystemConfigStorage already prefixes with MyParcelShopware.pdk., so
            // keep one prefix only.
            'settingKeyPrefix'                          => \_MyParcel\DI\value(''),

            // The PDK's own migrations of plugin data go here, apart from the
            // Shopware migrations in src/Migration (see "Migrations" in CONTRIBUTING.md).
            // The PDK installer finds them by their file name, so the plug-in
            // registers none of them in MigrationService.
            'migrationDirectory'                        => \_MyParcel\DI\value(rtrim($path, '/') . '/src/Pdk/Migration'),
            MigrationServiceInterface::class            => \_MyParcel\DI\autowire(MigrationService::class),

            // Settings that do nothing in Shopware, so the admin does not show
            // them. The widget has one place, below the shipping methods on the
            // confirm page. Shopware has one street field, which AddressMapper
            // splits, and the plug-in has no address widget. No code applies the
            // setting for a product that is not in stock.
            'disabledSettings'                          => \_MyParcel\DI\value([
                CheckoutSettings::ID => [
                    CheckoutSettings::DELIVERY_OPTIONS_POSITION,
                    CheckoutSettings::USE_SEPARATE_ADDRESS_FIELDS,
                    CheckoutSettings::ENABLE_ADDRESS_WIDGET,
                    CheckoutSettings::ENABLE_DELIVERY_OPTIONS_WHEN_NOT_IN_STOCK,
                ],
            ]),

            PdkCartRepositoryInterface::class           => \_MyParcel\DI\autowire(PdkCartRepository::class),
            PdkShippingMethodRepositoryInterface::class => \_MyParcel\DI\autowire(PdkShippingMethodRepository::class)
                ->constructorParameter('shippingMethodRepository', \_MyParcel\DI\factory([PdkBootstrapper::class, 'getShippingMethodRepository'])),
            TaxServiceInterface::class                  => \_MyParcel\DI\autowire(TaxService::class),
            SalesChannelContextHolder::class            => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getContextHolder']),
            CartService::class                          => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getCartService']),

            ConfigStorageInterface::class               => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getConfigStorage']),
            LocaleResolverInterface::class              => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getLocaleResolver']),
            UrlResolverInterface::class                 => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getUrlResolver']),
            EuroCurrency::class                         => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getEuroCurrency']),
            OrderDataWriter::class                      => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getOrderDataWriter']),
            ProductSettingsWriter::class                => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getProductSettingsWriter']),
            ViewServiceInterface::class                 => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getViewService']),
            FrontendRenderServiceInterface::class       => \_MyParcel\DI\autowire(FrontendRenderService::class),
            OrderStatusServiceInterface::class          => \_MyParcel\DI\factory([PdkBootstrapper::class, 'getOrderStatusService']),
            PdkSettingsRepositoryInterface::class       => \_MyParcel\DI\autowire(PdkSettingsRepository::class),
            // EntityRepository is one class for every entity, so php-di cannot pick
            // the right one by type: name it per constructor parameter.
            // PdkBootstrapperRepositoryBindingTest fails when a name no longer matches.
            PdkOrderRepositoryInterface::class          => \_MyParcel\DI\autowire(PdkOrderRepository::class)
                ->constructorParameter('orderRepository', \_MyParcel\DI\factory([PdkBootstrapper::class, 'getOrderRepository'])),
            PdkOrderNoteRepositoryInterface::class      => \_MyParcel\DI\autowire(PdkOrderNoteRepository::class)
                ->constructorParameter('orderRepository', \_MyParcel\DI\factory([PdkBootstrapper::class, 'getOrderRepository'])),
            PdkProductRepositoryInterface::class        => \_MyParcel\DI\autowire(PdkProductRepository::class)
                ->constructorParameter('productRepository', \_MyParcel\DI\factory([PdkBootstrapper::class, 'getProductRepository'])),
            // The admin view renders a product with find(), which is not in the PDK contract.
            PdkProductRepository::class                 => \_MyParcel\DI\get(PdkProductRepositoryInterface::class),
            PdkAuditRepositoryInterface::class          => \_MyParcel\DI\autowire(NoopAuditRepository::class),
            PdkAccountRepositoryInterface::class        => \_MyParcel\DI\autowire(PdkAccountRepository::class),
            LanguageServiceInterface::class             => \_MyParcel\DI\autowire(LanguageService::class),
            PdkWebhooksRepositoryInterface::class       => \_MyParcel\DI\autowire(PdkWebhooksRepository::class),
            PdkWebhookServiceInterface::class           => \_MyParcel\DI\autowire(PdkWebhookService::class),
            BackendEndpointServiceInterface::class      => \_MyParcel\DI\autowire(BackendEndpointService::class),
            FrontendEndpointServiceInterface::class     => \_MyParcel\DI\autowire(FrontendEndpointService::class),
        ];
    }

    private static function getShopwareServices(): ShopwareServices
    {
        return self::$shopwareServices
            ?? throw new \LogicException('PdkBootstrapper::setServices() was not called');
    }
}
