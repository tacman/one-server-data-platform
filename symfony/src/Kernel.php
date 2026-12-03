<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        if ($this->environment === 'dev') {
            yield new WebProfilerBundle();
        }
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['http_method_override' => false]);
        $container->extension('twig', ['default_path' => '%kernel.project_dir%/templates']);
        if ($this->environment === 'dev') {
            $container->extension('framework', ['profiler' => ['enabled' => true]]);
            $container->extension('web_profiler', ['toolbar' => true]);
            $container->services()->set(DuckDbCollector::class)
                ->tag('data_collector', ['id' => 'duckdb', 'template' => 'duckdb_profiler.html.twig'])
                ->tag('kernel.reset', ['method' => 'reset']);
        }
        $container->services()->set(BuildMarts::class)->tag('console.command');
        $container->services()->set(Dashboard::class)->autowire()->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        if ($this->environment === 'dev') {
            $routes->import('@WebProfilerBundle/Resources/config/routing/wdt.php')->prefix('/_wdt');
            $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler');
        }
        $routes->add('dashboard', '/')->controller([Dashboard::class, 'page'])->methods(['GET']);
        $routes->add('dashboard_data', '/api/dashboard')->controller([Dashboard::class, 'data'])->methods(['GET']);
    }
}
