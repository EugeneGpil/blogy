<?php

declare(strict_types=1);

namespace Tests;

use App\Ship\Container;
use App\Ship\ContainerFactory;
use App\Ship\Paths;
use Closure;
use PHPUnit\Framework\TestCase;

abstract class ServiceTestCase extends TestCase
{
    private ?Container $plainContainer = null;

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    protected function getService(string $class): object
    {
        return $this->plainContainer()->get($class);
    }

    protected function getPaths(): Paths
    {
        return $this->getService(Paths::class);
    }

    /**
     * @param class-string $class
     * @param Closure $factory
     * @return Container
     */
    protected function bindInNewContainer(string $class, Closure $factory): Container
    {
        $container = $this->newContainer();
        $container->bind($class, $factory);

        return $container;
    }

    protected function bindMigrationsDirectory(Container $container, string $directory): void
    {
        $container->bind(Paths::class, static fn(): Paths => new Paths(dirname($directory), basename($directory), 'templates', 'var/smarty/compile'));
    }

    private function plainContainer(): Container
    {
        return $this->plainContainer ??= $this->newContainer();
    }

    protected function newContainer(): Container
    {
        return (new ContainerFactory(dirname(__DIR__)))->create();
    }
}
