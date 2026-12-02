<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditJoinStep
{
    /**
     * @param class-string $class
     * @param list<string> $path
     */
    public function __construct(
        public string $class,
        public array $path
    ) {}
}
