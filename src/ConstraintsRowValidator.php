<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

use Ang3\Component\ETL\Contract\ContextInterface;
use Ang3\Component\ETL\Contract\RowValidatorInterface;
use Ang3\Component\ETL\Exception\RowValidationException;
use Ang3\Component\ETL\Options\OptionDefinition;
use Ang3\Component\ETL\Options\OptionsSchema;
use Ang3\Component\ETL\Options\OptionType;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validates a row with Symfony constraints, once every field is valid.
 *
 * - "fields": constraints per field, e.g. {"email": ["NotBlank", "Email"]} (the values are read like the other rules: a
 *   processed field, else a raw input column);
 * - "row": constraints applied to the whole output row (an array), e.g. an Expression comparing two values:
 *   {"name": "Expression", "options": {"expression": "value['due_at'] >= value['ordered_at']"}};
 * - "groups": the validation groups (all by default).
 *
 * Every violation is reported in one row validation error, naming the fields involved.
 */
final class ConstraintsRowValidator implements RowValidatorInterface
{
    use ViolationsTrait;

    public const NAME = 'constraints';

    private readonly ValidatorInterface $validator;

    public function __construct(?ValidatorInterface $validator = null, ?ConstraintFactory $constraintFactory = null)
    {
        $this->validator = $validator ?? Validation::createValidator();
        $this->constraintFactory = $constraintFactory ?? new ConstraintFactory();
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function optionsSchema(): OptionsSchema
    {
        return new OptionsSchema(
            new OptionDefinition('fields', OptionType::Map, default: [], validator: function (mixed $value): ?string {
                foreach (\is_array($value) ? $value : [] as $field => $declarations) {
                    try {
                        $this->constraintFactory->createAll(self::declarations($declarations));
                    } catch (\InvalidArgumentException $e) {
                        return sprintf('Field "%s": %s', $field, $e->getMessage());
                    }
                }

                return null;
            }),
            $this->constraintsOption('row', false),
            new OptionDefinition('groups', OptionType::List, nullable: true, itemType: OptionType::String),
        );
    }

    public function validate(array $options, ContextInterface $context): void
    {
        $groups = \is_array($options['groups'] ?? null) ? array_values(array_filter($options['groups'], 'is_string')) : null;
        $violations = new ConstraintViolationList();
        $fields = [];

        foreach (\is_array($options['fields']) ? $options['fields'] : [] as $field => $declarations) {
            $field = (string) $field;
            $constraints = $this->constraintFactory->createAll(self::declarations($declarations));
            $fieldViolations = $this->validator->validate($context->get($field), $constraints, $groups);

            if (\count($fieldViolations) > 0) {
                $fields[] = $field;

                foreach ($fieldViolations as $violation) {
                    $violations->add(new \Symfony\Component\Validator\ConstraintViolation(
                        $violation->getMessage(),
                        $violation->getMessageTemplate(),
                        $violation->getParameters(),
                        $violation->getRoot(),
                        self::joinPath($field, $violation->getPropertyPath()),
                        $violation->getInvalidValue(),
                        $violation->getPlural(),
                        $violation->getCode(),
                        $violation->getConstraint(),
                        $violation->getCause(),
                    ));
                }
            }
        }

        $rowConstraints = $this->constraintFactory->createAll(array_values(\is_array($options['row']) ? $options['row'] : []));

        if ([] !== $rowConstraints) {
            $rowViolations = $this->validator->validate($context->output()->all(), $rowConstraints, $groups);
            $violations->addAll($rowViolations);
        }

        if (0 === \count($violations)) {
            return;
        }

        throw new RowValidationException(message: sprintf('The row is invalid: %s', self::messages($violations)), fields: $fields, validator: self::NAME, details: self::violationDetails($violations));
    }

    /**
     * The declarations of a field: one declaration (a name or a map with its name), or a list of them.
     *
     * @return list<mixed>
     */
    private static function declarations(mixed $declarations): array
    {
        return \is_array($declarations) && array_is_list($declarations) ? $declarations : [$declarations];
    }

    /**
     * "tags" + "[1]" gives "tags[1]", "address" + "city" gives "address.city".
     */
    private static function joinPath(string $field, string $path): string
    {
        return match (true) {
            '' === $path => $field,
            str_starts_with($path, '[') => $field.$path,
            default => $field.'.'.$path,
        };
    }
}
