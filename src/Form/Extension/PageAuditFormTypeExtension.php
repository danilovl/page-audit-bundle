<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Form\Extension;

use Danilovl\PageAuditBundle\Service\PageAuditCollector;
use Symfony\Component\Form\{
    AbstractTypeExtension,
    FormInterface,
    FormBuilderInterface,
    FormEvent,
    FormEvents
};
use Symfony\Component\Form\Extension\Core\Type\FormType;

class PageAuditFormTypeExtension extends AbstractTypeExtension
{
    private const int AFTER_VALIDATION = -1_024;

    public function __construct(private readonly PageAuditCollector $pageAuditCollector) {}

    public static function getExtendedTypes(): iterable
    {
        yield from [FormType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, $this->onPostSubmit(...), self::AFTER_VALIDATION);
    }

    private function onPostSubmit(FormEvent $event): void
    {
        $form = $event->getForm();
        $isActive = $this->pageAuditCollector->isActive();

        if (!$isActive || !$form->isRoot()) {
            return;
        }

        $errors = $form->getErrors(true);
        foreach ($errors as $error) {
            $origin = $error->getOrigin() ?? $form;
            $path = $this->path($origin);
            $message = $path . ': ' . $error->getMessage();
            $this->pageAuditCollector->addFormError($message);
        }
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function path(FormInterface $form): string
    {
        $names = [];
        $current = $form;
        while ($current !== null) {
            $names[] = $current->getName();
            $current = $current->getParent();
        }

        $names = array_reverse($names);

        return implode('.', $names);
    }
}
