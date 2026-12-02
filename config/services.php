<?php declare(strict_types=1);

use Danilovl\PageAuditBundle\Controller\PageAuditController;
use Danilovl\PageAuditBundle\HttpClient\PageAuditExternalHttpClient;
use Danilovl\HashidsBundle\Interfaces\HashidsServiceInterface;
use Danilovl\PageAuditBundle\Encoder\{PageAuditParameterEncoderInterface, PageAuditTwigEncoder};
use Danilovl\PageAuditBundle\Isolation\Integration\{
    PageAuditElasticsearch,
    PageAuditHashidsEncoder,
    PageAuditMailerTransport,
    PageAuditSqidsEncoder
};
use Danilovl\PageAuditBundle\Isolation\PageAuditSendersLocator;
use Danilovl\PageAuditBundle\Service\PageAuditIsolationService;
use Danilovl\PageAuditBundle\Service\{
    PageAuditHttpExecutor,
    PageAuditMetricsStorage,
    PageAuditRequester,
    PageAuditRunStorage
};
use Danilovl\PageAuditBundle\EventListener\PageAuditRequestListener;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use function Symfony\Component\DependencyInjection\Loader\Configurator\{
    inline_service,
    service,
    service_closure,
    tagged_locator
};

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $excludes = [
        '../src/{Attribute,Constant,DTO,Enum,Helper,Model,Scenario}',
        '../src/Doctrine/PageAuditDbal{Driver,Connection,Statement}.php',
        '../src/Command/Input',
        '../src/DependencyInjection',
        '../src/Isolation/Integration',
        '../src/Isolation/PageAuditSendersLocator.php',
        '../src/Isolation/PageAuditSyncSender.php',
        '../src/Isolation/PageAuditDropSender.php',
        '../src/PageAuditBundle.php'
    ];

    $isFormInstalled = interface_exists(FormTypeExtensionInterface::class);
    if (!$isFormInstalled) {
        $excludes[] = '../src/Form';
    }

    $isMessengerInstalled = interface_exists(MessageBusInterface::class);
    if (!$isMessengerInstalled) {
        $excludes[] = '../src/MessageHandler';
        $excludes[] = '../src/EventListener/PageAuditWorkerListener.php';
    }

    $services->load('Danilovl\\PageAuditBundle\\', '../src/')
        ->exclude($excludes);

    $services->set(PageAuditController::class)
        ->tag('controller.service_arguments');

    $services->set(PageAuditRunStorage::class)
        ->arg('$cachePool', service('page_audit.cache'));

    $services->set(PageAuditMetricsStorage::class)
        ->arg('$cachePool', service('page_audit.cache'));

    $profilerReference = service('profiler')->nullOnInvalid();

    $services->set(PageAuditRequestListener::class)
        ->arg('$profiler', $profilerReference);

    $jwtManagerReference = service('lexik_jwt_authentication.jwt_manager')->nullOnInvalid();

    $services->set(PageAuditRequester::class)
        ->arg('$jwtTokenManager', $jwtManagerReference);

    $auditHttpClient = inline_service(HttpClientInterface::class)->factory([HttpClient::class, 'create']);

    $services->set(PageAuditHttpExecutor::class)
        ->arg('$httpClient', $auditHttpClient);

    $services->set(PageAuditExternalHttpClient::class)
        ->decorate('http_client.transport', null, -1_024)
        ->arg('$client', service('.inner'));

    if ($isMessengerInstalled) {
        $transportFactoryReference = service('messenger.transport_factory')->nullOnInvalid();
        $serializerReference = service('messenger.default_serializer')->nullOnInvalid();

        $services->set(PageAuditSendersLocator::class)
            ->decorate('messenger.senders_locator', null, -1_024, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
            ->arg('$sendersLocator', service('.inner'))
            ->arg('$busClosure', service_closure('messenger.routable_message_bus'))
            ->arg('$transports', tagged_locator('messenger.receiver', 'alias'))
            ->arg('$transportFactory', $transportFactoryReference)
            ->arg('$serializer', $serializerReference);
    }

    $isMailerInstalled = interface_exists(TransportInterface::class);
    if ($isMailerInstalled) {
        $services->set(PageAuditMailerTransport::class)
            ->decorate('mailer.transports', null, -1_024, ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
            ->arg('$transport', service('.inner'));
    }

    $isHashidsInstalled = interface_exists(HashidsServiceInterface::class);
    if ($isHashidsInstalled) {
        $hashidsReference = service(HashidsServiceInterface::class)->nullOnInvalid();
        $services->set(PageAuditHashidsEncoder::class)
            ->arg('$hashidsService', $hashidsReference)
            ->tag(PageAuditParameterEncoderInterface::TAG, ['priority' => 10]);
    }

    $sqidsInterface = 'Sqids\\SqidsInterface';
    $isSqidsInstalled = interface_exists($sqidsInterface);
    if ($isSqidsInstalled) {
        $sqidsReference = service($sqidsInterface)->nullOnInvalid();
        $services->set(PageAuditSqidsEncoder::class)
            ->arg('$sqids', $sqidsReference)
            ->tag(PageAuditParameterEncoderInterface::TAG, ['priority' => 10]);
    }

    $twigReference = service('twig')->nullOnInvalid();

    $services->set(PageAuditTwigEncoder::class)
        ->arg('$twig', $twigReference)
        ->tag(PageAuditParameterEncoderInterface::TAG, ['priority' => -100]);

    $elasticsearchReference = service(PageAuditElasticsearch::class)->nullOnInvalid();

    $services->set(PageAuditIsolationService::class)
        ->arg('$elasticsearch', $elasticsearchReference)
        ->arg('$transports', tagged_locator('messenger.receiver', 'alias'));
};
