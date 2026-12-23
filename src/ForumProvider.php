<?php

declare(strict_types=1);

namespace Vasoft\Joke\Forum;

use Vasoft\Joke\Config\AbstractConfig;
use Vasoft\Joke\Config\Environment;
use Vasoft\Joke\Config\Exceptions\UnknownConfigException;
use Vasoft\Joke\Container\ServiceContainer;
use Vasoft\Joke\Contract\Provider\ConfigurableServiceProviderInterface;
use Vasoft\Joke\Db\Sql\ConnectionManager;
use Vasoft\Joke\Forum\Auth\Base\AuthRepository;
use Vasoft\Joke\Forum\Auth\Base\CookieAuthenticator;
use Vasoft\Joke\Forum\Auth\ForumUserRepository;
use Vasoft\Joke\Forum\Auth\LoginAttemptLimiter;
use Vasoft\Joke\Forum\Auth\PasswordHasher;
use Vasoft\Joke\Forum\Auth\PasswordResetLimiter;
use Vasoft\Joke\Forum\Auth\PasswordResetService;
use Vasoft\Joke\Forum\Component\ForumActivateComponent;
use Vasoft\Joke\Forum\Component\ForumAgreementsComponent;
use Vasoft\Joke\Forum\Component\ForumAgreementsFormComponent;
use Vasoft\Joke\Forum\Component\ForumDocumentComponent;
use Vasoft\Joke\Forum\Component\ForumDocumentsComponent;
use Vasoft\Joke\Forum\Component\ForumDocumentVersionsComponent;
use Vasoft\Joke\Forum\Component\ForumPasswordResetComponent;
use Vasoft\Joke\Forum\Component\ForumPublicationsComponent;
use Vasoft\Joke\Forum\Component\ForumRegisterComponent;
use Vasoft\Joke\Forum\Component\ForumTopicComponent;
use Vasoft\Joke\Forum\Component\ForumTopicsComponent;
use Vasoft\Joke\Forum\Component\PagerComponent;
use Vasoft\Joke\Forum\Legal\AccountLifecycle;
use Vasoft\Joke\Forum\Legal\AgreementRepository;
use Vasoft\Joke\Forum\Legal\AgreementService;
use Vasoft\Joke\Forum\Legal\DeliveryService;
use Vasoft\Joke\Forum\Legal\DocumentCatalog;
use Vasoft\Joke\Forum\Legal\LegalRepository;
use Vasoft\Joke\Forum\Legal\MailQueue;
use Vasoft\Joke\Forum\Legal\PublicationService;
use Vasoft\Joke\Forum\Legal\RegistrationService;
use Vasoft\Joke\Forum\Legal\RetentionService;
use Vasoft\Joke\Forum\Menu\MenuComponent;
use Vasoft\Joke\Forum\Menu\MenuConfig;
use Vasoft\Joke\Forum\Menu\MenuManager;
use Vasoft\Joke\Forum\Repository\MessageRepository;
use Vasoft\Joke\Forum\Repository\SectionRepository;
use Vasoft\Joke\Forum\Repository\TopicRepository;
use Vasoft\Joke\Mail\Address;
use Vasoft\Joke\Mail\NativeTransport;
use Vasoft\Joke\Provider\AbstractProvider;
use Vasoft\Joke\Templator\Component\ComponentCollection;

class ForumProvider extends AbstractProvider implements ConfigurableServiceProviderInterface
{
    public function __construct(
        private readonly ServiceContainer $serviceContainer,
    ) {}

    public static function provideConfigs(): array
    {
        return [
            MenuConfig::class,
        ];
    }

    public static function buildConfig(string $configClass, ServiceContainer $container): AbstractConfig
    {
        if (MenuConfig::class === $configClass) {
            return new MenuConfig();
        }

        throw new UnknownConfigException($configClass);
    }

    public function register(): void
    {
        $this->serviceContainer->registerSingleton(MenuManager::class, MenuManager::class);
        $this->serviceContainer->registerSingleton(CookieAuthenticator::class, CookieAuthenticator::class);

        $this->serviceContainer->registerSingleton(AuthRepository::class, AuthRepository::class);
        $container = $this->serviceContainer;
        $container->registerSingleton(
            LegalRepository::class,
            static fn(ConnectionManager $manager) => new LegalRepository($manager->connection()),
        );
        $container->registerSingleton(DocumentCatalog::class, DocumentCatalog::class);
        $container->registerSingleton(
            AgreementRepository::class,
            static fn(LegalRepository $repo, Environment $env) => new AgreementRepository($repo, (int) $env->getOrFail('FORUM_EVIDENCE_YEARS')),
        );
        $container->registerSingleton(AgreementService::class, AgreementService::class);
        $container->registerSingleton(MailQueue::class, MailQueue::class);
        $container->registerSingleton(PasswordResetLimiter::class, PasswordResetLimiter::class);
        $container->registerSingleton(
            PasswordResetService::class,
            static fn(LegalRepository $repo, MailQueue $queue, PasswordHasher $hasher, PasswordResetLimiter $limiter, Environment $env) => new PasswordResetService($repo, $queue, $hasher, $limiter, (int) $env->getOrFail('FORUM_MAIL_ATTEMPTS')),
        );
        $container->registerSingleton(
            RegistrationService::class,
            static fn(LegalRepository $repo, DocumentCatalog $catalog, AgreementRepository $events, PasswordHasher $hasher, Environment $env, MailQueue $mailQueue, DeliveryService $delivery) => new RegistrationService($repo, $catalog, $events, $hasher, (int) $env->getOrFail('FORUM_PENDING_HOURS'), $mailQueue, static fn(int $id) => $delivery->sendNext(new NativeTransport(), new Address((string) $env->getOrFail('FORUM_EMAIL_FROM')), $id)),
        );
        $container->registerSingleton(
            DeliveryService::class,
            static fn(LegalRepository $repo, PasswordHasher $hasher, Environment $env) => new DeliveryService(
                $repo,
                $hasher,
                (string) $env->getOrFail('FORUM_ORIGIN'),
                (int) $env->getOrFail('FORUM_LINK_MINUTES'),
                (int) $env->getOrFail('FORUM_MAIL_ATTEMPTS'),
            ),
        );
        $container->registerSingleton(
            AccountLifecycle::class,
            static fn(LegalRepository $repo, AgreementRepository $events, PasswordHasher $hasher, Environment $env) => new AccountLifecycle(
                $repo,
                $events,
                $hasher,
                (int) $env->getOrFail('FORUM_PURGE_DAYS'),
                (int) $env->getOrFail('FORUM_WITHDRAWAL_DAYS'),
            ),
        );
        $container->registerSingleton(RetentionService::class, RetentionService::class);
        $container->registerSingleton(PublicationService::class, PublicationService::class);

        $this->serviceContainer->registerSingleton(ForumUserRepository::class, ForumUserRepository::class);
        $this->serviceContainer->registerSingleton(LoginAttemptLimiter::class, LoginAttemptLimiter::class);
        $this->serviceContainer->registerSingleton(TopicRepository::class, TopicRepository::class);
        $this->serviceContainer->registerSingleton(MessageRepository::class, MessageRepository::class);
        $this->serviceContainer->registerSingleton(SectionRepository::class, SectionRepository::class);
    }

    public function boot(): void
    {
        /** @var ComponentCollection $components */
        $components = $this->serviceContainer->get(ComponentCollection::class);
        $components->set(MenuComponent::componentName(), MenuComponent::class);
        $components->set(ForumTopicsComponent::componentName(), ForumTopicsComponent::class);
        $components->set(PagerComponent::componentName(), PagerComponent::class);
        $components->set(ForumTopicComponent::componentName(), ForumTopicComponent::class);
        $components->set(ForumDocumentsComponent::componentName(), ForumDocumentsComponent::class);
        $components->set(ForumDocumentComponent::componentName(), ForumDocumentComponent::class);
        $components->set(ForumDocumentVersionsComponent::componentName(), ForumDocumentVersionsComponent::class);
        $components->set(ForumAgreementsFormComponent::componentName(), ForumAgreementsFormComponent::class);
        $components->set(ForumRegisterComponent::componentName(), ForumRegisterComponent::class);
        $components->set(ForumActivateComponent::componentName(), ForumActivateComponent::class);
        $components->set(ForumPasswordResetComponent::componentName(), ForumPasswordResetComponent::class);
        $components->set(ForumAgreementsComponent::componentName(), ForumAgreementsComponent::class);
        $components->set(ForumPublicationsComponent::componentName(), ForumPublicationsComponent::class);


        /** @var Environment $env */
        $env = $this->serviceContainer->get(Environment::class);
        $this->serviceContainer->registerSingleton(
            PasswordHasher::class,
            new PasswordHasher($env->get('PASSWORD_PEPPER', '')),
        );
    }

    public function provides(): array
    {
        return [
            SectionRepository::class,
            MenuManager::class,
            ForumUserRepository::class,
            LoginAttemptLimiter::class,
            AuthRepository::class,
        ];
    }
}
