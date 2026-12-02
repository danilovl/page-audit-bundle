<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App\Form;

use Danilovl\PageAuditBundle\Tests\App\Entity\{
    Category,
    Product
};
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\{
    AbstractType,
    FormBuilderInterface
};
use Symfony\Component\Form\Extension\Core\Type\{
    NumberType,
    TextType
};
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\{
    Length,
    NotBlank,
    Positive
};

/**
 * @extends AbstractType<Product>
 */
class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'constraints' => [
                    new NotBlank,
                    new Length(min: 3)
                ]
            ])
            ->add('price', NumberType::class, [
                'constraints' => [
                    new NotBlank,
                    new Positive
                ]
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'name'
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Product::class]);
    }
}
