<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

use Ang3\Component\ETL\Contract\ContextInterface;
use Ang3\Component\ETL\Contract\Enum\EtlErrorCode;
use Ang3\Component\ETL\Contract\FieldTransformerInterface;
use Ang3\Component\ETL\Metadata\FieldMetadata;
use Ang3\Component\ETL\Options\OptionDefinition;
use Ang3\Component\ETL\Options\OptionsSchema;
use Ang3\Component\ETL\Options\OptionType;
use Ang3\Component\ETL\Transformer\TransformerTrait;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Validates a value with Symfony constraints, e.g. after the cleaning steps of a field. The value is returned unchanged
 * when it is valid.
 *
 * - "constraints": the constraint declarations (see ConstraintFactory), e.g. ["NotBlank", {"name": "Iban"}];
 * - "groups": the validation groups (all by default);
 * - "on_invalid": "error" (default), "null" or "pass" (the value is returned unchanged).
 *
 * Like in Symfony, most constraints ignore null: combine with "NotNull" or "NotBlank" to require a value. Give a
 * validator with a translator to translate the violation messages.
 */
final class ValidateTransformer implements FieldTransformerInterface
{
    use TransformerTrait;
    use ViolationsTrait;

    public const NAME = 'validate';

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
            $this->constraintsOption('constraints', true),
            new OptionDefinition('groups', OptionType::List, nullable: true, itemType: OptionType::String),
            new OptionDefinition('on_invalid', OptionType::String, default: InvalidValue::Error, enum: InvalidValue::class),
        );
    }

    public function transform(mixed $value, array $options, FieldMetadata $field, ContextInterface $context): mixed
    {
        $constraints = $this->constraintFactory->createAll(array_values(self::mapOption($options, 'constraints')));
        $groups = $options['groups'] ?? null;
        $violations = $this->validator->validate($value, $constraints, \is_array($groups) ? array_values(array_filter($groups, 'is_string')) : null);

        if (0 === \count($violations)) {
            return $value;
        }

        $onInvalid = $options['on_invalid'];
        \assert($onInvalid instanceof InvalidValue);

        return match ($onInvalid) {
            InvalidValue::Null => null,
            InvalidValue::Pass => $value,
            InvalidValue::Error => throw $this->invalid($field, $value, EtlErrorCode::InvalidFieldValue, sprintf('The value of field "%s" is invalid: %s', $field->reference, self::messages($violations)), self::violationDetails($violations)),
        };
    }
}
