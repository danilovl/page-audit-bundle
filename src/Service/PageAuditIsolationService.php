<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\PageAuditSettings;
use Danilovl\PageAuditBundle\DTO\{
    PageAuditDatabaseTarget,
    PageAuditIsolationChoice,
    PageAuditIsolationComponent,
    PageAuditIsolationGroup,
    PageAuditIsolationModes,
    PageAuditIsolationSettings,
    PageAuditRun
};
use Danilovl\PageAuditBundle\Isolation\Integration\PageAuditElasticsearch;
use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ServiceProviderInterface;

readonly class PageAuditIsolationService
{
    public const string INTEGRATION_MESSENGER = 'messenger';

    public const string INTEGRATION_MAILER = 'mailer';

    public const string INTEGRATION_MERCURE = 'mercure';

    public const string INTEGRATION_AWS = 'aws';

    /**
     * @param list<string> $integrations
     * @param ServiceProviderInterface<mixed>|null $transports
     */
    public function __construct(
        private PageAuditSettings $settings,
        #[Autowire('%page_audit.isolation%')]
        private array $integrations = [],
        private ?PageAuditElasticsearch $elasticsearch = null,
        private ?ServiceProviderInterface $transports = null
    ) {}

    /**
     * @return list<PageAuditIsolationComponent>
     */
    public function components(): array
    {
        $components = [
            new PageAuditIsolationComponent('database', PageAuditIsolationComponent::MODE_COPY),
            $this->component(PageAuditIsolationKey::DOCTRINE_CACHE, PageAuditIsolationComponent::MODE_MEMORY)
        ];

        if ($this->elasticsearch !== null) {
            $names = $this->elasticsearch->names();
            $components[] = $this->component(PageAuditIsolationKey::ELASTICSEARCH, PageAuditIsolationComponent::MODE_COPY, implode(', ', $names));
        }

        $hasMessenger = in_array(self::INTEGRATION_MESSENGER, $this->integrations, true);
        if ($hasMessenger) {
            $components[] = $this->component(PageAuditIsolationKey::MESSENGER, PageAuditIsolationComponent::MODE_SANDBOX);
        }

        $hasMailer = in_array(self::INTEGRATION_MAILER, $this->integrations, true);
        if ($hasMailer) {
            $components[] = $this->component(PageAuditIsolationKey::MAILER, PageAuditIsolationComponent::MODE_SIMULATED);
        }

        $hasMercure = in_array(self::INTEGRATION_MERCURE, $this->integrations, true);
        if ($hasMercure) {
            $components[] = $this->component(PageAuditIsolationKey::MERCURE, PageAuditIsolationComponent::MODE_SIMULATED);
        }

        $hasAws = in_array(self::INTEGRATION_AWS, $this->integrations, true);
        if ($hasAws) {
            $components[] = $this->component(PageAuditIsolationKey::AWS, PageAuditIsolationComponent::MODE_SIMULATED);
        }

        $autoModes = $this->autoModes();
        $autoHttpMode = $autoModes->mode(PageAuditIsolationKey::HTTP);
        $httpMode = $autoHttpMode === PageAuditIsolationKey::MODE_BLOCK
            ? PageAuditIsolationComponent::MODE_BLOCKED
            : PageAuditIsolationComponent::MODE_SANDBOX;
        $components[] = $this->component(PageAuditIsolationKey::HTTP, $httpMode);

        $attributeNames = array_keys($this->settings->sandboxRequestAttributes);
        if ($attributeNames !== []) {
            $components[] = new PageAuditIsolationComponent('attributes', PageAuditIsolationComponent::MODE_ATTRIBUTE, implode(', ', $attributeNames));
        }

        return $components;
    }

    /**
     * @return list<PageAuditIsolationGroup>
     */
    public function groups(): array
    {
        $components = $this->components();
        $groups = [];
        foreach (PageAuditIsolationComponent::GROUPS as $groupKey) {
            $groupComponents = array_filter($components, static fn (PageAuditIsolationComponent $component): bool => $component->getGroupKey() === $groupKey);
            if ($groupComponents !== []) {
                $groups[] = new PageAuditIsolationGroup($groupKey, array_values($groupComponents));
            }
        }

        return $groups;
    }

    /**
     * @return list<string>
     */
    public function transportNames(): array
    {
        $services = $this->transports?->getProvidedServices() ?? [];
        $names = array_keys($services);
        $names = array_map(strval(...), $names);
        sort($names);

        return $names;
    }

    public function resolve(PageAuditIsolationChoice $choice): PageAuditIsolationModes
    {
        $isolation = $this->autoModes();
        $mode = $choice->mode ?? $this->settings->isolation->mode;
        $isManual = $mode === PageAuditIsolationSettings::MODE_MANUAL;
        if ($isManual) {
            $configuredModes = $this->validModes($this->settings->isolation->services);
            $isolation = $isolation->merge($configuredModes);
        }

        $profile = $this->settings->isolation->findProfile($choice->profile);
        if ($profile !== null) {
            $profileModes = $this->validModes($profile->services);
            $isolation = $isolation->merge($profileModes);
        }

        if ($isManual) {
            $overrideModes = $this->validModes($choice->overrides->values);
            $isolation = $isolation->merge($overrideModes);
        }

        return $isolation;
    }

    private function autoModes(): PageAuditIsolationModes
    {
        $modes = new PageAuditIsolationModes;
        foreach (PageAuditIsolationKey::cases() as $key) {
            $modes = $modes->with($key->value, $key->autoMode());
        }

        if (!$this->settings->isExternalHttpBlocked) {
            $modes = $modes->with(PageAuditIsolationKey::HTTP->value, PageAuditIsolationKey::MODE_ALLOW);
        }

        $allowHosts = $this->settings->isolation->services[PageAuditIsolationKey::OPTION_HTTP_ALLOW_HOSTS] ?? '';
        if ($allowHosts !== '') {
            $modes = $modes->with(PageAuditIsolationKey::OPTION_HTTP_ALLOW_HOSTS, $allowHosts);
        }

        return $modes;
    }

    /**
     * @param array<string, string> $values
     */
    private function validModes(array $values): PageAuditIsolationModes
    {
        $valid = new PageAuditIsolationModes;
        foreach ($values as $name => $value) {
            $key = PageAuditIsolationKey::tryFrom($name);
            $isOption = in_array($name, PageAuditIsolationKey::OPTIONS, true);
            $isValid = $isOption || ($key !== null && $key->isMode($value));
            if ($isValid) {
                $valid = $valid->with($name, $value);
            }
        }

        return $valid;
    }

    private function component(
        PageAuditIsolationKey $key,
        string $displayMode,
        string $detail = ''
    ): PageAuditIsolationComponent {
        $keyName = $key->value;
        $configuredMode = $this->settings->isolation->services[$keyName] ?? null;
        $isConfigured = $configuredMode !== null && $key->isMode($configuredMode);
        $selectedMode = $isConfigured ? $configuredMode : $key->autoMode();

        $extras = $key->extras();
        $extraValues = [];
        foreach ($extras as $extra) {
            $option = $extra->option;
            $extraValues[$option] = $this->settings->isolation->services[$option] ?? '';
        }

        return new PageAuditIsolationComponent(
            key: $key->value,
            mode: $displayMode,
            detail: $detail,
            isolationKey: $key->value,
            modes: $key->modes(),
            selectedMode: $selectedMode,
            extras: $extras,
            extraValues: $extraValues
        );
    }

    public function check(string $elasticsearchPrefix): ?string
    {
        if ($this->elasticsearch === null) {
            return null;
        }

        $missing = $this->elasticsearch->missingSources($elasticsearchPrefix);

        return $missing === [] ? null : 'Elasticsearch index not found: ' . implode(', ', $missing);
    }

    public function prepare(PageAuditRun $run, PageAuditDatabaseTarget $target): void
    {
        $elasticsearchMode = $run->isolation->get(PageAuditIsolationKey::ELASTICSEARCH->value) ?? PageAuditIsolationKey::MODE_COPY;
        if ($this->elasticsearch === null || $elasticsearchMode !== PageAuditIsolationKey::MODE_COPY) {
            return;
        }

        $documentCount = $this->elasticsearch->copy($target->elasticsearchPrefix);
        $names = $this->elasticsearch->names();
        $sourceNames = [];
        foreach ($names as $name) {
            $sourceNames[] = $this->elasticsearch->sourceName($name, $target->elasticsearchPrefix);
        }

        $note = sprintf('Elasticsearch: %s → *%s, %d documents', implode(', ', $sourceNames), PageAuditElasticsearch::SUFFIX, $documentCount);
        $run->isolationNotes[] = $note;
    }
}
