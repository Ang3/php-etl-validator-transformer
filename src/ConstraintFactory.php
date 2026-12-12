<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Builds Symfony constraints from declarations, so that they can be configured like any other component.
 *
 * A declaration is the short name of a constraint of symfony/validator ("NotBlank"), the class of any constraint, or a
 * map with its "name" and its "options" (the named arguments of its constructor), e.g.
 * {"name": "Length", "options": {"max": 255}}. The options of the composite constraints (All, AtLeastOneOf,
 * Sequentially, Collection...) may hold declarations, built recursively.
 *
 * The constraints are built once per declaration: the memory used is bounded by the configuration.
 */
final class ConstraintFactory
{
    public const SYMFONY_NAMESPACE = 'Symfony\\Component\\Validator\\Constraints\\';

    /**
     * @var array<string, list<Constraint>>
     */
    private array $built = [];

    /**
     * @param list<mixed> $declarations
     *
     * @return list<Constraint>
     *
     * @throws \InvalidArgumentException when a declaration is invalid
     */
    public function createAll(array $declarations): array
    {
        $key = serialize($declarations);

        return $this->built[$key] ??= array_map($this->create(...), array_values($declarations));
    }

    /**
     * @throws \InvalidArgumentException when the declaration is invalid
     */
    public function create(mixed $declaration): Constraint
    {
        if ($declaration instanceof Constraint) {
            return $declaration;
        }

        [$name, $options] = match (true) {
            \is_string($declaration) => [$declaration, []],
            \is_array($declaration) && \is_string($declaration['name'] ?? null) => [$declaration['name'], $declaration['options'] ?? []],
            default => throw new \InvalidArgumentException('A constraint is declared by its name, or by a map with its "name" and its "options".'),
        };

        if (!\is_array($options)) {
            throw new \InvalidArgumentException(sprintf('The options of the constraint "%s" must be a map.', $name));
        }

        $class = $this->resolveClass($name);

        try {
            /** @var Constraint $constraint */
            $constraint = new $class(...$this->buildOptions($options));
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException(sprintf('The constraint "%s" cannot be built: %s', $name, $e->getMessage()), previous: $e);
        }

        return $constraint;
    }

    /**
     * @return class-string<Constraint>
     */
    private function resolveClass(string $name): string
    {
        $class = str_contains($name, '\\') ? ltrim($name, '\\') : self::SYMFONY_NAMESPACE.$name;

        if (!class_exists($class) || !is_subclass_of($class, Constraint::class)) {
            throw new \InvalidArgumentException(sprintf('Unknown constraint "%s".', $name));
        }

        return $class;
    }

    /**
     * Builds the nested declarations of the composite constraints.
     *
     * @param array<array-key, mixed> $options
     *
     * @return array<array-key, mixed>
     */
    private function buildOptions(array $options): array
    {
        foreach ($options as $key => $value) {
            if (\is_array($value) && self::isDeclaration($value)) {
                $options[$key] = $this->create($value);
            } elseif (\is_array($value) && [] !== $value && array_is_list($value) && [] === array_filter($value, static fn (mixed $item): bool => !self::isDeclaration($item))) {
                $options[$key] = array_map($this->create(...), $value);
            } elseif (\is_array($value) && 'fields' === $key) {
                // Collection: a map of field names and their declarations
                $options[$key] = array_map(fn (mixed $item): mixed => \is_array($item) && array_is_list($item) ? array_map($this->create(...), $item) : (self::isDeclaration($item) ? $this->create($item) : $item), $value);
            }
        }

        return $options;
    }

    private static function isDeclaration(mixed $value): bool
    {
        return $value instanceof Constraint
            || (\is_array($value) && \is_string($value['name'] ?? null) && [] === array_diff(array_keys($value), ['name', 'options']));
    }
}
