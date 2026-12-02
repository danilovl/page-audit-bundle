<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Unit\Attribute\Fixture;

use Danilovl\PageAuditBundle\Attribute\PageAudit;

#[PageAudit(skip: true)]
readonly class PageAuditTestController
{
    #[PageAudit(
        params: ['id' => '{sql:SELECT id FROM product LIMIT 1}'],
        query: ['page' => '2'],
        form: ['name' => 'Milk'],
        json: [
            'items' => [1, 2]
        ],
        files: ['image' => 'image.png'],
        method: 'POST',
        formId: 'product_form',
        bearer: true
    )]
    public function create(): void {}
}
