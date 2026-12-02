<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Isolation\Integration;

use Danilovl\PageAuditBundle\Encoder\PageAuditParameterEncoderInterface;
use Sqids\SqidsInterface;
use Throwable;

readonly class PageAuditSqidsEncoder implements PageAuditParameterEncoderInterface
{
    public function __construct(private ?SqidsInterface $sqids = null) {}

    public function encode(string $value): ?string
    {
        $isNumber = ctype_digit($value);
        if (!$isNumber || $this->sqids === null) {
            return null;
        }

        try {
            return $this->sqids->encode([(int) $value]);
        } catch (Throwable) {
            return null;
        }
    }
}
