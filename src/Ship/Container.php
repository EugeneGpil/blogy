<?php

declare(strict_types=1);

namespace App\Ship;

use Closure;
use ReflectionClass;
use ReflectionNamedType;

final class Container
{
    /** @var array<class-string, Closure(Container): object> */
    private array $factories = [];
    /** @var array<class-string, object> */
    private array $instances = [];
    /** @var array<class-string, true> */
    private array $resolving = [];

    public function bind(string $class, Closure $factory): void
    {
        if (isset($this->instances[$class])) {
            throw new ContainerException("cannot bind $class: already resolved");
        }

        $this->factories[$class] = $factory;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function get(string $class): object
    {
        if (isset($this->instances[$class])) {
            return $this->instances[$class];
        }

        if (isset($this->resolving[$class])) {
            $path = implode(' -> ', [...array_keys($this->resolving), $class]);
            throw new ContainerException("circular dependency: $path");
        }

        $this->resolving[$class] = true;
        try {
            return $this->instances[$class] = $this->build($class);
        } finally {
            unset($this->resolving[$class]);
        }
    }

    private function build(string $class): object
    {
        $instance = isset($this->factories[$class]) ? $this->factories[$class]($this) : $this->autowire($class);
        if (!$instance instanceof $class) {
            throw new ContainerException("factory for $class returned another class");
        }

        return $instance;
    }

    private function autowire(string $class): object
    {
        $reflection = class_exists($class) ? new ReflectionClass($class) : null;
        if ($reflection === null || !$reflection->isInstantiable()) {
            throw new ContainerException("cannot instantiate $class: not an instantiable class");
        }

        $arguments = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $isClass = $type instanceof ReflectionNamedType && !$type->isBuiltin();
            if ($isClass) {
                $arguments[] = $this->get($type->getName());

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();

                continue;
            }

            throw new ContainerException("cannot resolve parameter \$$parameter->name of $class: no default and not a class");
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
