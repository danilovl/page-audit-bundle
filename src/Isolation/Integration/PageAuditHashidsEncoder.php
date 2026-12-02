<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\HashidsBundle\Interfaces\HashidsServiceInterface;
use Danilovl\PageAuditBundle\Encoder\PageAuditParameterEncoderInterface;
use Throwable;

readonly class PageAuditHashidsEncoder implements PageAuditParameterEncoderInterface
{
    public function __construct(private ?HashidsServiceInterface $hashidsService = null) {}

    public function encode(string $value): ?string
    {
        $isNumber = ctype_digit($value);
        if (!$isNumber || $this->hashidsService === null) {
            return null;
        }

        try {
            return $this->hashidsService->encode((int) $value);
        } catch (Throwable) {
            return null;
        }
    }
}
