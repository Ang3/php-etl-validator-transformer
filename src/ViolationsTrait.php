<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

use Ang3\Component\ETL\Options\OptionDefinition;
use Ang3\Component\ETL\Options\OptionType;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Helpers shared by the validate transformer and the constraints row validator.
 *
 * @internal
 */
trait ViolationsTrait
{
    private readonly ConstraintFactory $constraintFactory;

    /**
     * An option holding constraint declarations, checked before the first row.
     */
    private function constraintsOption(string $name, bool $required): OptionDefinition
    {
        return new OptionDefinition($name, OptionType::List, required: $required, default: [], validator: function (mixed $value): ?string {
            try {
                $this->constraintFactory->createAll(\is_array($value) ? array_values($value) : []);
            } catch (\InvalidArgumentException|\Symfony\Component\Validator\Exception\ExceptionInterface $e) {
                return $e->getMessage();
            }

            return null;
        });
    }

    /**
     * Structured details of the violations: the first one, and how many there are.
     *
     * @return array<string, scalar|null>
     */
    private static function violationDetails(ConstraintViolationListInterface $violations): array
    {
        $first = $violations->get(0);
        $constraint = $first->getConstraint();

        return [
            'constraint' => null === $constraint ? null : (new \ReflectionClass($constraint))->getShortName(),
            'violation_code' => $first->getCode(),
            'violation_message' => (string) $first->getMessage(),
            'violations' => \count($violations),
        ];
    }

    private static function messages(ConstraintViolationListInterface $violations): string
    {
        $messages = [];

        /** @var ConstraintViolationInterface $violation */
        foreach ($violations as $violation) {
            $path = $violation->getPropertyPath();
            $messages[] = ('' === $path ? '' : $path.': ').$violation->getMessage();
        }

        return implode(' ', array_unique($messages));
    }
}
