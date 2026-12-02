<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\DTO;

readonly class PageAuditException
{
    private const string VENDOR_PREFIX = 'vendor/';

    private const string INTERNAL_PREFIX = '[internal]';

    private const string PUBLIC_PREFIX = 'public/';

    /**
     * @param list<string> $trace
     */
    public function __construct(
        public string $class,
        public string $message,
        public string $file,
        public int $line,
        public array $trace = [],
        public ?string $previous = null
    ) {}

    public function getShortClass(): string
    {
        $segments = explode('\\', $this->class);

        return end($segments);
    }

    public function getLocation(): string
    {
        return $this->file . ':' . $this->line;
    }

    public function getApplicationFrame(): ?string
    {
        $isVendorFile = str_starts_with($this->file, self::VENDOR_PREFIX);
        if (!$isVendorFile) {
            return null;
        }

        foreach ($this->trace as $frame) {
            $isVendor = str_starts_with($frame, self::VENDOR_PREFIX) || str_starts_with($frame, self::INTERNAL_PREFIX) || str_starts_with($frame, self::PUBLIC_PREFIX) || str_starts_with($frame, '/');
            if (!$isVendor) {
                return $frame;
            }
        }

        return null;
    }
}
