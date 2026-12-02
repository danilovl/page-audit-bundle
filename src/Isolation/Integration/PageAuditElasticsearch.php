<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\PageAuditBundle\Enum\PageAuditIsolationKey;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Elastica\{
    Client,
    Index,
    Reindex
};
use LogicException;
use Throwable;

readonly class PageAuditElasticsearch
{
    public const string SUFFIX = '_page_audit';

    private const array COPIED_SETTINGS = [
        'analysis',
        'number_of_shards',
        'max_result_window',
        'max_ngram_diff',
        'max_shingle_diff',
        'similarity'
    ];

    /**
     * @param list<Client> $clients
     * @param list<string> $names
     */
    public function __construct(
        private PageAuditCollector $pageAuditCollector,
        private array $clients = [],
        private array $names = []
    ) {}

    public function index(string $name): Index
    {
        $position = array_search($name, $this->names, true);
        $client = $position === false ? null : $this->clients[$position] ?? null;
        if ($client === null) {
            $message = 'Elasticsearch index ' . $name . ' is not registered for the page audit.';

            throw new LogicException($message);
        }

        $isActive = $this->pageAuditCollector->isActive();
        $mode = $this->pageAuditCollector->mode(PageAuditIsolationKey::ELASTICSEARCH);
        $url = $this->pageAuditCollector->isolationOption(PageAuditIsolationKey::OPTION_ELASTICSEARCH_URL);
        $isUrl = $isActive && $mode === PageAuditIsolationKey::MODE_URL && $url !== '';
        if ($isUrl) {
            $clientClass = $client::class;
            $clientConfig = [
                'hosts' => [$url]
            ];
            $urlClient = new $clientClass($clientConfig);

            return $urlClient->getIndex($name);
        }

        $isCopy = $isActive && $mode === PageAuditIsolationKey::MODE_COPY;
        $indexName = $isCopy ? $name . self::SUFFIX : $name;

        return $client->getIndex($indexName);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names;
    }

    public function sourceName(string $name, string $prefix): string
    {
        return $prefix . $name;
    }

    public function sandboxName(string $name): string
    {
        return $name . self::SUFFIX;
    }

    /**
     * @return list<string>
     */
    public function missingSources(string $prefix): array
    {
        $missing = [];
        foreach ($this->clients as $position => $client) {
            $name = $this->names[$position] ?? '';
            $sourceName = $this->sourceName($name, $prefix);

            try {
                $isExisting = $client->getIndex($sourceName)->exists();
            } catch (Throwable) {
                $isExisting = false;
            }

            if (!$isExisting) {
                $missing[] = $sourceName;
            }
        }

        return $missing;
    }

    public function copy(string $prefix): int
    {
        $documentCount = 0;
        foreach ($this->clients as $position => $client) {
            $name = $this->names[$position] ?? '';
            $sourceName = $this->sourceName($name, $prefix);
            $sandboxName = $this->sandboxName($name);
            $source = $client->getIndex($sourceName);
            $target = $client->getIndex($sandboxName);
            $isTargetExisting = $target->exists();
            if ($isTargetExisting) {
                $target->delete();
            }

            $settings = $source->getSettings()->get();
            $copiedSettingNames = array_flip(self::COPIED_SETTINGS);
            $copiedSettings = is_array($settings) ? array_intersect_key($settings, $copiedSettingNames) : [];
            $copiedSettings['number_of_replicas'] = 0;
            $mapping = $source->getMapping();
            $body = [
                'settings' => [
                    'index' => $copiedSettings
                ]
            ];

            if ($mapping !== []) {
                $body['mappings'] = $mapping;
            }

            $target->create($body);
            $reindex = new Reindex($source, $target, [Reindex::REFRESH => Reindex::REFRESH_TRUE]);
            $reindex->run();
            $documentCount += $target->count();
        }

        return $documentCount;
    }
}
