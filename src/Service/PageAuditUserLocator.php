<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditRoleUser,
    PageAuditRun,
    PageAuditSettings,
    PageAuditUserReference,
    PageAuditUserReferenceCounts,
    PageAuditUserRow
};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\{
    ClassMetadata,
    ManyToManyOwningSideMapping
};
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\{
    PasswordAuthenticatedUserInterface,
    UserInterface,
    UserProviderInterface
};
use Throwable;

class PageAuditUserLocator
{
    private const int USER_LIMIT = 50_000;

    private ?PageAuditUserReferenceCounts $referenceCounts = null;

    /**
     * @param UserProviderInterface<UserInterface>|null $userProvider
     * @param array<string, list<string>> $hierarchyRoles
     */
    public function __construct(
        private readonly PageAuditSettings $settings,
        private readonly EntityManagerInterface $entityManager,
        private readonly PageAuditSandboxService $pageAuditSandboxService,
        #[Autowire(service: 'security.user_providers')]
        private readonly ?UserProviderInterface $userProvider = null,
        #[Autowire(service: 'security.role_hierarchy')]
        private readonly ?RoleHierarchyInterface $roleHierarchy = null,
        #[Autowire('%security.role_hierarchy.roles%')]
        private readonly array $hierarchyRoles = []
    ) {}

    /**
     * @return class-string|null
     */
    public function userClass(): ?string
    {
        $bestClass = null;
        $bestScore = -1;
        $allMetadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        foreach ($allMetadata as $metadata) {
            $class = $metadata->getName();
            $isUser = is_a($class, UserInterface::class, true) && !$metadata->isMappedSuperclass;
            if (!$isUser) {
                continue;
            }

            $isSupported = $this->userProvider?->supportsClass($class) ?? true;
            $hasRoles = $this->firstField($metadata, $this->settings->heuristics->userRoleFields) !== null;
            $hasPassword = is_a($class, PasswordAuthenticatedUserInterface::class, true);
            $references = count($this->userReferences($metadata, $class));
            $score = ($isSupported ? 1_000 : 0) + ($hasRoles ? 100 : 0) + ($hasPassword ? 10 : 0) + min($references, 9);
            $incomingReferences = $this->incomingReferenceCount($class);
            $score += min($incomingReferences, 999) * 1_000_000 * ($isSupported ? 1 : 0);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestClass = $class;
            }
        }

        return $bestClass;
    }

    private function incomingReferenceCount(string $userClass): int
    {
        $count = 0;
        $allMetadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        foreach ($allMetadata as $metadata) {
            $references = $this->userReferences($metadata, $userClass);
            $count += count($references);
        }

        return $count;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        $roles = [];
        foreach ($this->hierarchyRoles as $role => $children) {
            $roles[] = (string) $role;
        }

        $userClass = $this->userClass();
        if ($userClass !== null) {
            try {
                $connection = $this->entityManager->getConnection();
                $rows = $this->userRows($connection, $userClass);
                foreach ($rows as $row) {
                    $rowRoles = $this->rawRoles($row->roles);
                    $roles = [...$roles, ...$rowRoles];
                }
            } catch (Throwable) {
            }
        }

        $roles = array_unique($roles);
        $roles = array_diff($roles, $this->settings->heuristics->serviceRoles);
        sort($roles);

        return $roles;
    }

    public function resolve(PageAuditRun $run): void
    {
        $userClass = $run->userClass ?? $this->userClass();
        if ($userClass === null || !class_exists($userClass)) {
            return;
        }

        $run->userClass = $userClass;
        $connection = $this->pageAuditSandboxService->getConnection($run);
        $this->referenceCounts = null;

        if ($run->role !== null) {
            $roleUser = $this->findByRole($connection, $userClass, $run->role);
            if ($roleUser === null) {
                $message = sprintf('No active user with role %s was found in database %s.', $run->role, (string) $run->sandboxDatabase);

                throw new LogicException($message);
            }

            $run->username = $roleUser->username;
            $run->userId = $roleUser->id;
            $run->userNote = $roleUser->note();
            $run->userRoles = $roleUser->roles;

            return;
        }

        $row = $this->findByIdentifier($connection, $userClass, $run->username);
        if ($row === null) {
            $message = sprintf('User %s was not found in database %s.', $run->username, (string) $run->sandboxDatabase);

            throw new LogicException($message);
        }

        $run->userId = $row->id;
        $rawRoles = $this->rawRoles($row->roles);
        $run->userRoles = $this->reachableRoles($rawRoles);
    }

    /**
     * @param list<string> $rawRoles
     * @return list<string>
     */
    private function reachableRoles(array $rawRoles): array
    {
        $roles = $this->roleHierarchy?->getReachableRoleNames($rawRoles) ?? $rawRoles;
        $roles = array_unique($roles);

        return array_values($roles);
    }

    /**
     * @param class-string $userClass
     */
    private function findByRole(
        Connection $connection,
        string $userClass,
        string $role
    ): ?PageAuditRoleUser {
        $rows = $this->userRows($connection, $userClass);
        $counts = $this->referenceCounts($connection, $userClass);
        $best = null;
        foreach ($rows as $row) {
            $isEnabled = $row->isEnabled();
            $rawRoles = $this->rawRoles($row->roles);
            $reachableRoles = $this->reachableRoles($rawRoles);
            $hasRole = in_array($role, $reachableRoles, true);

            if (!$isEnabled || !$hasRole) {
                continue;
            }

            $id = $row->id;
            $score = $counts->get($id);

            if ($best === null || $score > $best->score) {
                $best = new PageAuditRoleUser(
                    id: $id,
                    username: $row->identifier,
                    role: $role,
                    score: $score,
                    roles: $reachableRoles
                );
            }
        }

        return $best;
    }

    /**
     * @param class-string $userClass
     */
    private function findByIdentifier(
        Connection $connection,
        string $userClass,
        string $identifier
    ): ?PageAuditUserRow {
        $rows = $this->userRows($connection, $userClass);
        foreach ($rows as $row) {
            if ($row->identifier === $identifier) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param class-string $userClass
     * @return list<PageAuditUserRow>
     */
    private function userRows(Connection $connection, string $userClass): array
    {
        $metadata = $this->entityManager->getClassMetadata($userClass);
        $identifierField = $this->firstField($metadata, $this->settings->heuristics->userIdentifierFields);
        if ($identifierField === null) {
            return [];
        }

        $columns = [
            'id' => $metadata->getSingleIdentifierColumnName(),
            'identifier' => $metadata->getColumnName($identifierField)
        ];

        $roleField = $this->firstField($metadata, $this->settings->heuristics->userRoleFields);
        if ($roleField !== null) {
            $columns['roles'] = $metadata->getColumnName($roleField);
        }

        $enabledField = $this->firstField($metadata, $this->settings->heuristics->userEnabledFields);
        if ($enabledField !== null) {
            $columns['enabled'] = $metadata->getColumnName($enabledField);
        }

        $selects = [];
        foreach ($columns as $alias => $column) {
            $quotedColumn = $connection->quoteSingleIdentifier($column);
            $selects[] = $quotedColumn . ' AS ' . $alias;
        }

        $table = $this->quoteQualifiedIdentifier($connection, $metadata->getTableName());
        $quotedIdColumn = $connection->quoteSingleIdentifier($columns['id']);
        $sql = 'SELECT ' . implode(', ', $selects) . ' FROM ' . $table . ' ORDER BY ' . $quotedIdColumn;
        $sql = $connection->getDatabasePlatform()->modifyLimitQuery($sql, self::USER_LIMIT);
        $rows = $connection->fetchAllAssociative($sql);
        $result = [];
        foreach ($rows as $row) {
            $result[] = new PageAuditUserRow(
                id: $this->stringValue($row['id'] ?? null) ?? '',
                identifier: $this->stringValue($row['identifier'] ?? null) ?? '',
                roles: $this->stringValue($row['roles'] ?? null),
                enabled: $this->stringValue($row['enabled'] ?? null)
            );
        }

        return $result;
    }

    private function quoteQualifiedIdentifier(Connection $connection, string $identifier): string
    {
        $parts = explode('.', $identifier);
        $quotedParts = array_map($connection->quoteSingleIdentifier(...), $parts);

        return implode('.', $quotedParts);
    }

    private function stringValue(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @param class-string $userClass
     */
    private function referenceCounts(Connection $connection, string $userClass): PageAuditUserReferenceCounts
    {
        if ($this->referenceCounts !== null) {
            return $this->referenceCounts;
        }

        $counts = new PageAuditUserReferenceCounts;
        $seen = [];
        $allMetadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        foreach ($allMetadata as $metadata) {
            $references = $this->userReferences($metadata, $userClass);
            foreach ($references as $reference) {
                $key = $reference->getKey();

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $quotedColumn = $connection->quoteSingleIdentifier($reference->column);
                $quotedTable = $this->quoteQualifiedIdentifier($connection, $reference->table);
                $sql = 'SELECT ' . $quotedColumn . ' AS user_id, COUNT(*) AS total FROM ' . $quotedTable . ' WHERE ' . $quotedColumn . ' IS NOT NULL GROUP BY ' . $quotedColumn;

                try {
                    $rows = $connection->fetchAllAssociative($sql);
                } catch (Throwable) {
                    continue;
                }

                foreach ($rows as $row) {
                    $userId = is_scalar($row['user_id'] ?? null) ? (string) $row['user_id'] : '';
                    $total = is_numeric($row['total'] ?? null) ? (int) $row['total'] : 0;
                    $counts->add($userId, $total);
                }
            }
        }

        $this->referenceCounts = $counts;

        return $counts;
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @return list<PageAuditUserReference>
     */
    private function userReferences(ClassMetadata $metadata, string $userClass): array
    {
        $references = [];
        foreach ($metadata->associationMappings as $mapping) {
            $target = $mapping->targetEntity;
            $isUserTarget = $target === $userClass || is_a($userClass, $target, true);
            if (!$isUserTarget) {
                continue;
            }

            if ($mapping->isToOneOwningSide()) {
                $joinColumn = $mapping->joinColumns[0] ?? null;
                if ($joinColumn !== null) {
                    $tableName = $metadata->getTableName();
                    $references[] = new PageAuditUserReference($tableName, $joinColumn->name);
                }

                continue;
            }

            if ($mapping instanceof ManyToManyOwningSideMapping) {
                $inverseJoinColumn = $mapping->joinTable->inverseJoinColumns[0] ?? null;
                if ($inverseJoinColumn !== null) {
                    $joinTableName = $mapping->joinTable->name;
                    $references[] = new PageAuditUserReference($joinTableName, $inverseJoinColumn->name);
                }
            }
        }

        return $references;
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<string> $candidates
     */
    private function firstField(ClassMetadata $metadata, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            $hasField = $metadata->hasField($candidate);
            if ($hasField) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function rawRoles(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        preg_match_all($this->settings->heuristics->rolePattern, $value, $matches);
        $roles = array_unique($matches[0]);

        return array_values($roles);
    }
}
