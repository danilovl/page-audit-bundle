<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditThresholds
{
    public function __construct(
        public int $timeWarningMs,
        public int $timeCriticalMs,
        public int $queryWarning,
        public int $queryCritical,
        public int $repeatWarning,
        public int $repeatCritical,
        public int $slowQueryMs,
        public int $queryTimeWarningMs,
        public int $queryTimeCriticalMs,
        public int $memoryWarningBytes,
        public int $memoryCriticalBytes,
        public int $sizeWarningBytes,
        public int $sizeCriticalBytes,
        public int $elementWarning,
        public int $elementCritical
    ) {}
}
