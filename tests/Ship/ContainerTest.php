<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Container;
use App\Ship\ContainerException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Tests\Ship\Fixture\Container\AbstractThing;
use Tests\Ship\Fixture\Container\CircularA;
use Tests\Ship\Fixture\Container\CircularB;
use Tests\Ship\Fixture\Container\Color;
use Tests\Ship\Fixture\Container\Leaf;
use Tests\Ship\Fixture\Container\NeedsLeaf;
use Tests\Ship\Fixture\Container\NeedsLeafTwice;
use Tests\Ship\Fixture\Container\NeedsShape;
use Tests\Ship\Fixture\Container\Shape;
use Tests\Ship\Fixture\Container\WithDefault;
use Tests\Ship\Fixture\Container\WithMixed;
use Tests\Ship\Fixture\Container\WithNullableLeaf;
use Tests\Ship\Fixture\Container\WithScalar;
use Tests\Ship\Fixture\Container\WithUnion;

final class ContainerTest extends TestCase
{
    #[Test]
    public function it_refuses_a_factory_that_returns_another_class(): void
    {
        $container = new Container();
        $container->bind(Leaf::class, static fn(): NeedsLeaf => new NeedsLeaf(new Leaf()));

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessageMatches('/returned another class/');
        $container->get(Leaf::class);
    }

    #[Test]
    public function it_builds_a_class_without_dependencies(): void
    {
        $this->assertInstanceOf(Leaf::class, (new Container())->get(Leaf::class));
    }

    #[Test]
    public function it_returns_the_same_instance_every_time(): void
    {
        $container = new Container();

        $this->assertSame($container->get(Leaf::class), $container->get(Leaf::class));
    }

    #[Test]
    public function it_gives_two_containers_separate_instances(): void
    {
        $this->assertNotSame((new Container())->get(Leaf::class), (new Container())->get(Leaf::class));
    }

    #[Test]
    public function it_injects_a_class_typed_dependency_as_the_shared_instance(): void
    {
        $container = new Container();

        $needsLeaf = $container->get(NeedsLeaf::class);

        $this->assertSame($container->get(Leaf::class), $needsLeaf->leaf);
    }

    #[Test]
    public function it_shares_one_dependency_between_two_consumers_in_the_same_graph(): void
    {
        $container = new Container();

        $twice = $container->get(NeedsLeafTwice::class);

        $this->assertSame($twice->first->leaf, $twice->second);
    }

    #[Test]
    public function it_uses_the_default_value_of_a_scalar_parameter(): void
    {
        $this->assertSame(30, (new Container())->get(WithDefault::class)->size);
    }

    #[Test]
    public function it_uses_a_bound_factory_to_supply_a_scalar_parameter(): void
    {
        $container = new Container();
        $container->bind(WithScalar::class, static fn(): WithScalar => new WithScalar('/x'));

        $this->assertSame('/x', $container->get(WithScalar::class)->path);
    }

    #[Test]
    public function it_calls_a_bound_factory_once_and_caches_the_result(): void
    {
        $calls = 0;
        $container = new Container();
        $container->bind(Leaf::class, static function () use (&$calls): Leaf {
            $calls++;

            return new Leaf();
        });

        $first = $container->get(Leaf::class);
        $second = $container->get(Leaf::class);

        $this->assertSame(1, $calls);
        $this->assertSame($first, $second);
    }

    #[Test]
    public function it_passes_the_container_itself_to_the_factory(): void
    {
        $received = null;
        $container = new Container();
        $container->bind(Leaf::class, static function (Container $given) use (&$received): Leaf {
            $received = $given;

            return new Leaf();
        });

        $container->get(Leaf::class);

        $this->assertSame($container, $received);
    }

    #[Test]
    public function it_lets_a_factory_fetch_other_services_from_the_container(): void
    {
        $container = new Container();
        $container->bind(WithScalar::class, static fn(Container $given): WithScalar => new WithScalar((string)spl_object_id($given->get(Leaf::class))));

        $this->assertSame((string)spl_object_id($container->get(Leaf::class)), $container->get(WithScalar::class)->path);
    }

    #[Test]
    public function it_uses_a_bound_class_when_resolving_a_dependency(): void
    {
        $bound = new Leaf();
        $container = new Container();
        $container->bind(Leaf::class, static fn(): Leaf => $bound);

        $this->assertSame($bound, $container->get(NeedsLeaf::class)->leaf);
    }

    #[Test]
    public function it_builds_nothing_before_it_is_asked(): void
    {
        $calls = 0;
        $container = new Container();
        $container->bind(WithScalar::class, static function () use (&$calls): WithScalar {
            $calls++;

            return new WithScalar('/x');
        });

        $this->assertSame(0, $calls, 'bind must not call the factory');

        $container->get(Leaf::class);

        $this->assertSame(0, $calls, 'an unrelated get must not call the factory');
    }

    #[Test]
    public function it_refuses_a_scalar_parameter_without_a_default(): void
    {
        $this->expectException(ContainerException::class);
        // Matches the parameter and its class: "cannot resolve parameter $path of Tests\Ship\Fixture\Container\WithScalar: ..." -> match
        $this->expectExceptionMessageMatches('/\$path of .*WithScalar/');

        (new Container())->get(WithScalar::class);
    }

    #[Test]
    public function it_refuses_a_union_typed_parameter_without_a_default(): void
    {
        $this->expectException(ContainerException::class);
        // Matches the parameter name: "cannot resolve parameter $value of Tests\Ship\Fixture\Container\WithUnion: ..." -> match
        $this->expectExceptionMessageMatches('/\$value/');

        (new Container())->get(WithUnion::class);
    }

    #[Test]
    public function it_injects_the_class_of_a_nullable_class_typed_parameter(): void
    {
        $container = new Container();

        $this->assertSame($container->get(Leaf::class), $container->get(WithNullableLeaf::class)->leaf);
    }

    #[Test]
    public function it_refuses_a_required_mixed_parameter(): void
    {
        $this->expectException(ContainerException::class);
        // Matches the parameter name: "cannot resolve parameter $value of Tests\Ship\Fixture\Container\WithMixed: ..." -> match
        $this->expectExceptionMessageMatches('/\$value/');

        (new Container())->get(WithMixed::class);
    }

    #[Test]
    public function it_reports_the_whole_cycle_for_a_circular_dependency(): void
    {
        try {
            (new Container())->get(CircularA::class);
        } catch (ContainerException $exception) {
            $this->assertStringContainsString('circular dependency', $exception->getMessage());
            $this->assertStringContainsString(CircularA::class, $exception->getMessage());
            $this->assertStringContainsString(CircularB::class, $exception->getMessage());

            return;
        }

        $this->fail('a circular dependency must throw ContainerException');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedTypes(): array
    {
        return [
            'interface' => [Shape::class],
            'abstract class' => [AbstractThing::class],
            'enum' => [Color::class],
            'missing class' => ['No\\Such\\Class'],
        ];
    }

    #[Test]
    #[DataProvider('refusedTypes')]
    public function it_refuses_a_class_that_cannot_be_instantiated(string $class): void
    {
        /** @var class-string $class */
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('not an instantiable class');

        (new Container())->get($class);
    }

    #[Test]
    public function it_names_the_class_that_cannot_be_instantiated(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage(Shape::class);

        (new Container())->get(Shape::class);
    }

    #[Test]
    public function it_refuses_a_dependency_on_an_interface_without_a_binding(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('not an instantiable class');

        (new Container())->get(NeedsShape::class);
    }

    #[Test]
    public function it_refuses_to_bind_a_class_that_is_already_resolved(): void
    {
        $container = new Container();
        $container->get(Leaf::class);

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('already resolved');

        $container->bind(Leaf::class, static fn(): Leaf => new Leaf());
    }

    #[Test]
    public function it_names_the_class_when_refusing_a_late_bind(): void
    {
        $container = new Container();
        $container->get(Leaf::class);

        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage(Leaf::class);

        $container->bind(Leaf::class, static fn(): Leaf => new Leaf());
    }

    #[Test]
    public function it_refuses_a_bind_for_a_class_resolved_only_as_a_dependency(): void
    {
        $container = new Container();
        $container->get(NeedsLeaf::class);

        $this->expectException(ContainerException::class);

        $container->bind(Leaf::class, static fn(): Leaf => new Leaf());
    }

    #[Test]
    public function it_allows_binding_a_class_that_was_never_resolved(): void
    {
        $container = new Container();
        $container->get(Leaf::class);
        $container->bind(WithScalar::class, static fn(): WithScalar => new WithScalar('/ok'));

        $this->assertSame('/ok', $container->get(WithScalar::class)->path);
    }

    #[Test]
    public function it_refuses_a_factory_result_of_another_class(): void
    {
        $container = new Container();
        $container->bind(Leaf::class, static fn(): WithScalar => new WithScalar('/x'));

        $this->expectException(ContainerException::class);

        $container->get(Leaf::class);
    }

    #[Test]
    public function it_stays_usable_after_a_failed_circular_resolution(): void
    {
        $container = new Container();
        try {
            $container->get(CircularA::class);
        } catch (ContainerException) {
        }

        $this->assertInstanceOf(Leaf::class, $container->get(Leaf::class));
        $this->assertInstanceOf(NeedsLeaf::class, $container->get(NeedsLeaf::class));
    }

    #[Test]
    public function it_reports_a_cycle_only_when_one_exists(): void
    {
        $container = new Container();
        try {
            $container->get(NeedsShape::class);
        } catch (ContainerException) {
        }

        $this->assertInstanceOf(NeedsLeafTwice::class, $container->get(NeedsLeafTwice::class));
    }

    #[Test]
    public function it_retries_a_failed_resolution(): void
    {
        $container = new Container();
        $messages = [];
        for ($count = 0; $count < 2; $count++) {
            try {
                $container->get(CircularA::class);
            } catch (ContainerException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertCount(2, $messages, 'both attempts must fail');
        $this->assertSame($messages[0], $messages[1]);
    }

    #[Test]
    public function it_resolves_a_class_after_binding_fixes_an_earlier_failure(): void
    {
        $container = new Container();
        try {
            $container->get(WithScalar::class);
        } catch (ContainerException) {
        }

        $container->bind(WithScalar::class, static fn(): WithScalar => new WithScalar('/fixed'));

        $this->assertSame('/fixed', $container->get(WithScalar::class)->path);
    }

    #[Test]
    public function it_is_a_runtime_exception(): void
    {
        $this->assertInstanceOf(RuntimeException::class, new ContainerException('x'));
    }

    #[Test]
    public function it_exposes_only_bind_and_get(): void
    {
        $methods = array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(Container::class))->getMethods(ReflectionMethod::IS_PUBLIC),
        );
        sort($methods);

        $this->assertSame(['bind', 'get'], array_values(array_diff($methods, ['__construct'])));
    }

    #[Test]
    public function it_is_final(): void
    {
        $this->assertTrue((new ReflectionClass(Container::class))->isFinal());
    }
}
