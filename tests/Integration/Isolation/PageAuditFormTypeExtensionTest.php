<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\Integration\Isolation;

use Danilovl\PageAuditBundle\DTO\PageAuditIsolationModes;
use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Danilovl\PageAuditBundle\Tests\Integration\HttpSupport\PageAuditCollectorFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\{
    FormType,
    TextType
};
use Symfony\Component\Form\{
    FormFactoryInterface,
    FormInterface
};
use Symfony\Component\Validator\Constraints\{
    Length,
    NotBlank
};

class PageAuditFormTypeExtensionTest extends KernelTestCase
{
    private PageAuditCollector $collector;

    protected function setUp(): void
    {
        self::bootKernel();
        $collector = static::getContainer()->get(PageAuditCollector::class);
        $this->assertInstanceOf(PageAuditCollector::class, $collector);
        $this->collector = $collector;
    }

    public function testRecordsFieldErrors(): void
    {
        $this->startCollector();
        $form = $this->createForm();

        $submittedData = [
            'name' => '',
            'address' => [
                'city' => 'Prague-Prague'
            ]
        ];
        $form->submit($submittedData);

        $formErrors = $this->collector->finish(null, null)->formErrors;
        $expectedErrors = [
            'product.name: This value should not be blank.',
            'product.address.city: This value is too long. It should have 5 characters or less.'
        ];
        $this->assertSame($expectedErrors, $formErrors);
    }

    public function testRecordsRootErrors(): void
    {
        $this->startCollector();
        $form = $this->createForm();

        $submittedData = [
            'name' => 'Apple',
            'unknown' => 'value'
        ];
        $form->submit($submittedData);

        $formErrors = $this->collector->finish(null, null)->formErrors;
        $this->assertSame(['product: This form should not contain extra fields.'], $formErrors);
    }

    public function testValidFormRecordsNothing(): void
    {
        $this->startCollector();
        $form = $this->createForm();

        $form->submit(['name' => 'Apple']);

        $formErrors = $this->collector->finish(null, null)->formErrors;
        $this->assertSame([], $formErrors);
    }

    public function testInactiveCollectorRecordsNothing(): void
    {
        $form = $this->createForm();

        $form->submit(['name' => '']);

        $this->assertFalse($form->isValid());
        $formErrors = $this->collector->finish(null, null)->formErrors;
        $this->assertSame([], $formErrors);
    }

    private function startCollector(): void
    {
        $modes = new PageAuditIsolationModes;
        $this->collector->start(PageAuditCollectorFactory::REQUEST_ID, microtime(true), null, null, $modes);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function createForm(): FormInterface
    {
        $formFactory = static::getContainer()->get('form.factory');
        $this->assertInstanceOf(FormFactoryInterface::class, $formFactory);
        $options = ['csrf_protection' => false];
        $builder = $formFactory->createNamedBuilder('product', FormType::class, null, $options);
        $nameOptions = [
            'constraints' => [new NotBlank]
        ];
        $builder->add('name', TextType::class, $nameOptions);
        $addressBuilder = $formFactory->createNamedBuilder('address', FormType::class, null, ['auto_initialize' => false]);
        $cityOptions = [
            'constraints' => [new Length(max: 5)]
        ];
        $addressBuilder->add('city', TextType::class, $cityOptions);
        $builder->add($addressBuilder);

        return $builder->getForm();
    }
}
