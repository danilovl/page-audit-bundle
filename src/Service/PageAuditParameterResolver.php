<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Service;

use Danilovl\PageAuditBundle\DTO\{
    PageAuditEntityParameter,
    PageAuditJoinStep,
    PageAuditMetadataIndex,
    PageAuditRun,
    PageAuditSettings,
    PageAuditValues
};
use BackedEnum;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Routing\{
    Route,
    RouterInterface
};
use Throwable;

class PageAuditParameterResolver
{
    private const int MAX_JOIN_DEPTH = 3;


    private const string SUFFIX_PATTERN = '~_(ids?|to|from|source|target|new|old|parent|child)$~';

    private const string DEFAULT_REQUIREMENT = '[^/]++';

    private ?PageAuditMetadataIndex $metadataByTable = null;

    public function __construct(
        private readonly PageAuditRouteNameResolver $pageAuditRouteNameResolver,
        private readonly PageAuditSettings $settings,
        private readonly RouterInterface $router,
        private readonly EntityManagerInterface $entityManager,
        private readonly PageAuditSandboxService $pageAuditSandboxService
    ) {}

    /**
     * @param list<string> $variables
     */
    public function entityValues(
        PageAuditRun $run,
        string $routeName,
        array $variables,
        int $offset
    ): PageAuditValues {
        $empty = new PageAuditValues;
        $route = $this->router->getRouteCollection()->get($routeName);

        if ($route === null || $variables === []) {
            return $empty;
        }

        $parameters = $this->entityParameters($routeName, $route, $variables);
        if ($parameters === []) {
            return $empty;
        }

        try {
            return $this->queryValues($run, $parameters, $offset);
        } catch (Throwable) {
            return $empty;
        }
    }

    /**
     * @param list<string> $variables
     * @return list<string>
     */
    public function entityVariables(string $routeName, array $variables): array
    {
        $route = $this->router->getRouteCollection()->get($routeName);
        if ($route === null) {
            return [];
        }

        $parameters = $this->entityParameters($routeName, $route, $variables);

        return array_map(static fn (PageAuditEntityParameter $parameter): string => $parameter->variable, $parameters);
    }

    public function scalarValue(string $routeName, string $variable): ?string
    {
        $route = $this->router->getRouteCollection()->get($routeName);
        if ($route === null) {
            return null;
        }

        $requirement = $route->getRequirement($variable) ?? self::DEFAULT_REQUIREMENT;
        $candidates = $this->enumValues($route, $variable);
        $isAlternation = preg_match('~^[\w-]+(\|[\w-]+)*$~', $requirement) === 1;
        if ($isAlternation) {
            $candidates[] = explode('|', $requirement)[0];
        }

        $today = new DateTimeImmutable;
        $candidates = [...$candidates, '1', $today->format('Y-m-d'), $today->format('Y-m'), $today->format('Y')];
        $pattern = '~^(?:' . $requirement . ')$~';
        foreach ($candidates as $candidate) {
            $isMatched = @preg_match($pattern, $candidate) === 1;
            if ($isMatched) {
                return $candidate;
            }
        }

        return null;
    }

    public function idForName(
        PageAuditRun $run,
        string $name,
        int $offset = 0
    ): ?string {
        $metadata = $this->metadataForName($name);
        if ($metadata === null) {
            return null;
        }

        $identifier = $metadata->getSingleIdentifierFieldName();
        $parameter = new PageAuditEntityParameter(variable: $name, class: $metadata->getName(), field: $identifier);

        try {
            $values = $this->queryValues($run, [$parameter], $offset);
        } catch (Throwable) {
            return null;
        }

        return $values->get($name);
    }

    /**
     * @return ClassMetadata<object>|null
     */
    private function metadataForName(string $name): ?ClassMetadata
    {
        $snake = preg_replace('~(?<!^)[A-Z]~', '_$0', $name) ?? $name;
        $snake = mb_strtolower($snake);
        $snake = preg_replace('~^id_~', '', $snake) ?? $snake;
        $withoutId = preg_replace('~_ids?$~', '', $snake) ?? $snake;
        $withoutSuffix = preg_replace(self::SUFFIX_PATTERN, '', $withoutId) ?? $withoutId;
        $singular = preg_replace('~(?<!s)s$~', '', $withoutSuffix) ?? $withoutSuffix;
        $candidates = [$snake, $withoutId, $withoutSuffix, $singular];
        $metadataByTable = $this->metadataByTable();
        foreach ($candidates as $candidate) {
            $metadata = $metadataByTable->find($candidate);
            if ($metadata !== null) {
                return $metadata;
            }
        }

        $fieldName = preg_replace('~(_ids?|Ids?)$~', '', $name) ?? $name;
        $allMetadata = $metadataByTable->all();
        foreach ($allMetadata as $metadata) {
            $hasAssociation = $fieldName !== '' && $metadata->hasAssociation($fieldName);
            if (!$hasAssociation) {
                continue;
            }

            $targetClass = $metadata->getAssociationTargetClass($fieldName);
            foreach ($allMetadata as $targetMetadata) {
                if ($targetMetadata->getName() === $targetClass) {
                    return $targetMetadata;
                }
            }
        }

        return null;
    }

    /**
     * @param list<string> $variables
     * @return list<PageAuditEntityParameter>
     */
    private function entityParameters(
        string $routeName,
        Route $route,
        array $variables
    ): array {
        $parameters = [];
        $reflectionParameters = $this->controllerParameters($route);
        foreach ($reflectionParameters as $reflectionParameter) {
            $class = $this->entityClass($reflectionParameter);
            if ($class === null) {
                continue;
            }

            $mapped = $this->mapParameter($reflectionParameter, $class, $variables, $parameters);
            $parameters = [...$parameters, ...$mapped];
        }

        foreach ($variables as $variable) {
            $isMapped = $this->isMapped($parameters, $variable);
            $metadata = $this->metadataForVariable($routeName, $variable);

            if ($isMapped || $metadata === null) {
                continue;
            }

            $parameters[] = new PageAuditEntityParameter(
                variable: $variable,
                class: $metadata->getName(),
                field: $metadata->getSingleIdentifierFieldName()
            );
        }

        return $parameters;
    }

    /**
     * @return ClassMetadata<object>|null
     */
    private function metadataForVariable(string $routeName, string $variable): ?ClassMetadata
    {
        $family = $this->pageAuditRouteNameResolver->familyFromVariable($variable);
        if ($family === null) {
            return null;
        }

        $metadataByTable = $this->metadataByTable();
        $metadata = $metadataByTable->find($family);
        if ($metadata !== null) {
            return $metadata;
        }

        $suffix = '_' . $family;
        $routeFamilies = $this->pageAuditRouteNameResolver->families($routeName);
        foreach ($routeFamilies as $routeFamily) {
            $isSuffix = str_ends_with($routeFamily, $suffix);
            $routeMetadata = $metadataByTable->find($routeFamily);

            if ($isSuffix && $routeMetadata !== null) {
                return $routeMetadata;
            }
        }

        return null;
    }

    /**
     * @param class-string $class
     * @param list<string> $variables
     * @param list<PageAuditEntityParameter> $parameters
     * @return list<PageAuditEntityParameter>
     */
    private function mapParameter(
        ReflectionParameter $reflectionParameter,
        string $class,
        array $variables,
        array $parameters
    ): array {
        $identifier = $this->entityManager->getClassMetadata($class)->getSingleIdentifierFieldName();
        $attributes = $reflectionParameter->getAttributes(MapEntity::class);
        $mapEntity = $attributes === [] ? null : $attributes[0]->newInstance();

        $mapping = $mapEntity->mapping ?? [];
        if ($mapping !== []) {
            $mapped = [];
            foreach ($mapping as $variable => $field) {
                $variable = (string) $variable;
                $isRequired = in_array($variable, $variables, true);

                if ($isRequired) {
                    $mapped[] = new PageAuditEntityParameter(variable: $variable, class: $class, field: $field);
                }
            }

            return $mapped;
        }

        $mapEntityId = $mapEntity?->id;
        $candidates = is_string($mapEntityId) ? [$mapEntityId] : [$reflectionParameter->getName(), 'id'];
        foreach ($candidates as $variable) {
            $isRequired = in_array($variable, $variables, true);
            $isMapped = $this->isMapped($parameters, $variable);

            if ($isRequired && !$isMapped) {
                return [new PageAuditEntityParameter(variable: $variable, class: $class, field: $identifier)];
            }
        }

        return [];
    }

    /**
     * @param list<PageAuditEntityParameter> $parameters
     */
    private function isMapped(array $parameters, string $variable): bool
    {
        foreach ($parameters as $parameter) {
            if ($parameter->variable === $variable) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ReflectionParameter>
     */
    private function controllerParameters(Route $route): array
    {
        $controller = $route->getDefault('_controller');
        if (!is_string($controller)) {
            return [];
        }

        $parts = explode('::', $controller, 2);
        $class = $parts[0];
        $method = $parts[1] ?? '__invoke';
        $isMethodExists = class_exists($class) && method_exists($class, $method);
        if (!$isMethodExists) {
            return [];
        }

        $reflectionMethod = new ReflectionMethod($class, $method);

        return $reflectionMethod->getParameters();
    }

    /**
     * @return class-string|null
     */
    private function entityClass(ReflectionParameter $reflectionParameter): ?string
    {
        $type = $reflectionParameter->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        $class = $type->getName();
        if (!class_exists($class)) {
            return null;
        }

        $isTransient = $this->entityManager->getMetadataFactory()->isTransient($class);

        return $isTransient ? null : $class;
    }

    /**
     * @return list<string>
     */
    private function enumValues(Route $route, string $variable): array
    {
        $reflectionParameters = $this->controllerParameters($route);
        foreach ($reflectionParameters as $reflectionParameter) {
            $type = $reflectionParameter->getType();
            $isNamed = $type instanceof ReflectionNamedType && $reflectionParameter->getName() === $variable;
            $enumClass = $isNamed ? $type->getName() : null;
            $isEnum = $enumClass !== null && is_subclass_of($enumClass, BackedEnum::class);
            if (!$isEnum) {
                continue;
            }

            $values = [];
            $reflectionEnum = new ReflectionEnum($enumClass);
            $cases = $reflectionEnum->getCases();
            foreach ($cases as $case) {
                $value = $case->getValue();
                if ($value instanceof BackedEnum) {
                    $values[] = (string) $value->value;
                }
            }

            return $values;
        }

        return [];
    }

    /**
     * @param list<PageAuditEntityParameter> $parameters
     */
    private function queryValues(
        PageAuditRun $run,
        array $parameters,
        int $offset
    ): PageAuditValues {
        $connection = $this->pageAuditSandboxService->getConnection($run);
        $root = $this->findRoot($parameters);
        if ($root === null) {
            $values = new PageAuditValues;
            foreach ($parameters as $parameter) {
                $parameterValues = $this->queryJoined($connection, $run, $parameter, [$parameter], $offset);
                $values = $values->merge($parameterValues);
            }

            return $values;
        }

        return $this->queryJoined($connection, $run, $root, $parameters, $offset);
    }

    /**
     * @param list<PageAuditEntityParameter> $parameters
     */
    private function findRoot(array $parameters): ?PageAuditEntityParameter
    {
        foreach ($parameters as $candidate) {
            $isRoot = true;
            foreach ($parameters as $parameter) {
                $path = $this->joinPath($candidate->class, $parameter->class);
                if ($path === null) {
                    $isRoot = false;

                    break;
                }
            }

            if ($isRoot) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param class-string $from
     * @param class-string $to
     * @return list<string>|null
     */
    private function joinPath(string $from, string $to): ?array
    {
        $queue = [new PageAuditJoinStep(class: $from, path: [])];
        $visited = [$from => true];
        while ($queue !== []) {
            $step = array_shift($queue);
            $path = $step->path;

            if ($step->class === $to) {
                return $path;
            }

            if (count($path) >= self::MAX_JOIN_DEPTH) {
                continue;
            }

            $metadata = $this->entityManager->getClassMetadata($step->class);
            $associationNames = $metadata->getAssociationNames();
            foreach ($associationNames as $associationName) {
                $isJoinable = $metadata->isAssociationWithSingleJoinColumn($associationName);
                $target = $metadata->getAssociationTargetClass($associationName);

                if (!$isJoinable || isset($visited[$target])) {
                    continue;
                }

                $visited[$target] = true;
                $queue[] = new PageAuditJoinStep(class: $target, path: [...$path, $associationName]);
            }
        }

        return null;
    }

    /**
     * @param list<PageAuditEntityParameter> $parameters
     */
    private function queryJoined(
        Connection $connection,
        PageAuditRun $run,
        PageAuditEntityParameter $root,
        array $parameters,
        int $offset
    ): PageAuditValues {
        $rootMetadata = $this->entityManager->getClassMetadata($root->class);
        $rootTable = $connection->quoteSingleIdentifier($rootMetadata->getTableName());
        $joins = [];
        $selects = [];
        $aliasIndex = 0;

        $userColumns = $this->userColumns($rootMetadata, $run, 't0');
        foreach ($parameters as $index => $parameter) {
            $path = $this->joinPath($root->class, $parameter->class) ?? [];
            $alias = 't0';
            $metadata = $rootMetadata;
            foreach ($path as $associationName) {
                $aliasIndex++;
                $targetAlias = 't' . $aliasIndex;
                $joinColumn = $metadata->getSingleAssociationJoinColumnName($associationName);
                $referencedColumn = $metadata->getSingleAssociationReferencedJoinColumnName($associationName);
                $metadata = $this->entityManager->getClassMetadata($metadata->getAssociationTargetClass($associationName));
                $targetTable = $connection->quoteSingleIdentifier($metadata->getTableName());
                $joins[] = sprintf('INNER JOIN %s AS %s ON %s.%s = %s.%s', $targetTable, $targetAlias, $targetAlias, $referencedColumn, $alias, $joinColumn);
                $alias = $targetAlias;
                $joinedUserColumns = $this->userColumns($metadata, $run, $targetAlias);
                $userColumns = [...$userColumns, ...$joinedUserColumns];
            }

            $column = $metadata->getColumnName($parameter->field);
            $selects[] = sprintf('%s.%s AS v%d', $alias, $column, $index);
        }

        $rootIdentifier = $rootMetadata->getSingleIdentifierColumnName();
        $orders = [];
        $queryParameters = [];
        $ownerAssociation = $this->ownerAssociation($rootMetadata, $run);

        if ($ownerAssociation !== null && $run->userId !== null) {
            $ownerColumn = $rootMetadata->getSingleAssociationJoinColumnName($ownerAssociation);
            $orders[] = sprintf('(t0.%s = ?) DESC', $ownerColumn);
            $queryParameters[] = $run->userId;
        }

        if ($userColumns !== [] && $run->userId !== null) {
            $conditions = [];
            foreach ($userColumns as $userColumn) {
                $conditions[] = $userColumn . ' = ?';
                $queryParameters[] = $run->userId;
            }

            $orders[] = '(' . implode(' OR ', $conditions) . ') DESC';
        }

        $orders[] = sprintf('t0.%s DESC', $rootIdentifier);
        $sql = sprintf(
            'SELECT %s FROM %s AS t0 %s ORDER BY %s LIMIT 1 OFFSET %d',
            implode(', ', $selects),
            $rootTable,
            implode(' ', $joins),
            implode(', ', $orders),
            $offset
        );

        $values = new PageAuditValues;
        $row = $connection->fetchNumeric($sql, $queryParameters);
        if ($row === false) {
            return $values;
        }

        foreach ($parameters as $index => $parameter) {
            $value = $row[$index] ?? null;
            if (is_scalar($value)) {
                $values = $values->with($parameter->variable, (string) $value);
            }
        }

        return $values;
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @return list<string>
     */
    private function userColumns(
        ClassMetadata $metadata,
        PageAuditRun $run,
        string $alias
    ): array {
        $userClass = $run->userClass;
        if ($userClass === null) {
            return [];
        }

        $columns = [];
        $associationNames = $metadata->getAssociationNames();
        foreach ($associationNames as $associationName) {
            $isSingle = $metadata->isAssociationWithSingleJoinColumn($associationName);
            $target = $metadata->getAssociationTargetClass($associationName);
            $isUser = $target === $userClass || is_a($userClass, $target, true);

            if ($isSingle && $isUser) {
                $columns[] = $alias . '.' . $metadata->getSingleAssociationJoinColumnName($associationName);
            }
        }

        return $columns;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function ownerAssociation(ClassMetadata $metadata, PageAuditRun $run): ?string
    {
        $userClass = $run->userClass;
        if ($userClass === null) {
            return null;
        }

        $owners = [];
        $associationNames = $metadata->getAssociationNames();
        foreach ($associationNames as $associationName) {
            $isSingle = $metadata->isAssociationWithSingleJoinColumn($associationName);
            $target = $metadata->getAssociationTargetClass($associationName);
            $isUser = $target === $userClass || is_a($userClass, $target, true);

            if ($isSingle && $isUser) {
                $owners[] = $associationName;
            }
        }

        foreach ($this->settings->heuristics->ownerAssociations as $ownerName) {
            $isOwner = in_array($ownerName, $owners, true);
            if ($isOwner) {
                return $ownerName;
            }
        }

        return $owners[0] ?? null;
    }

    private function metadataByTable(): PageAuditMetadataIndex
    {
        if ($this->metadataByTable !== null) {
            return $this->metadataByTable;
        }

        $index = new PageAuditMetadataIndex;
        $allMetadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        foreach ($allMetadata as $metadata) {
            $isSimple = !$metadata->isMappedSuperclass && !$metadata->isEmbeddedClass && count($metadata->getIdentifierFieldNames()) === 1;
            if (!$isSimple) {
                continue;
            }

            $table = $metadata->getTableName();
            $shortName = $metadata->getReflectionClass()->getShortName();
            $snakeName = preg_replace('~(?<!^)[A-Z]~', '_$0', $shortName) ?? $shortName;
            $snakeName = mb_strtolower($snakeName);
            $index->add($table, $metadata);
            $index->add($snakeName, $metadata);
        }

        $this->metadataByTable = $index;

        return $index;
    }
}
