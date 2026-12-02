<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Tests\App;

use Danilovl\PageAuditBundle\PageAuditBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use ReflectionClass;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Form\Form;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        registerContainerConfiguration as private registerMicroKernelConfiguration;
    }

    private const string TWIG_FORM_CONFIG = '/Resources/config/form.php';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle;
        yield new SecurityBundle;
        yield new TwigBundle;
        yield new DoctrineBundle;
        yield new PageAuditBundle;
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $this->registerMicroKernelConfiguration($loader);

        $twigBundleFile = new ReflectionClass(TwigBundle::class)->getFileName();
        $twigFormConfig = dirname((string) $twigBundleFile) . self::TWIG_FORM_CONFIG;
        $isFormInstalled = class_exists(Form::class);

        if ($isFormInstalled && is_file($twigFormConfig)) {
            $loader->load($twigFormConfig);
        }
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__);
    }
}
