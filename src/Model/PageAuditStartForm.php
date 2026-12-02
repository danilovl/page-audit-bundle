<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Model;

use Symfony\Component\Serializer\Attribute\SerializedName;

readonly class PageAuditStartForm
{
    /**
     * @param array<string, string> $isolation
     */
    public function __construct(
        #[SerializedName('database_mode')]
        public string $databaseMode = '',
        #[SerializedName('source_database')]
        public string $sourceDatabase = '',
        #[SerializedName('existing_database')]
        public string $existingDatabase = '',
        #[SerializedName('run_as')]
        public string $runAs = '',
        public int $concurrency = 0,
        #[SerializedName('isolation_mode')]
        public string $isolationMode = '',
        #[SerializedName('isolation_profile')]
        public string $isolationProfile = '',
        public array $isolation = [],
        #[SerializedName('base_url')]
        public string $baseUrl = ''
    ) {}
}
