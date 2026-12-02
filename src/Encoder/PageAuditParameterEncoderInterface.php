<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Encoder;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(self::TAG)]
interface PageAuditParameterEncoderInterface
{
    public const string TAG = 'page_audit.parameter_encoder';

    public function encode(string $value): ?string;
}
