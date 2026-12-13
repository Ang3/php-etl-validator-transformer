<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator\Tests;

use Ang3\Component\ETL\Bridge\Validator\ConstraintFactory;
use Ang3\Component\ETL\Bridge\Validator\ConstraintsRowValidator;
use Ang3\Component\ETL\Bridge\Validator\ValidateTransformer;
use Ang3\Component\ETL\Bridge\Validator\ValidatorComponents;
use Ang3\Component\ETL\Context\DefaultContext;
use Ang3\Component\ETL\Contract\DatasetInterface;
use Ang3\Component\ETL\Contract\Enum\EtlErrorCode;
use Ang3\Component\ETL\Dataset\Dataset;
use Ang3\Component\ETL\Definition\Definition;
use Ang3\Component\ETL\Exception\EtlException;
use Ang3\Component\ETL\Exception\InvalidConfigurationException;
use Ang3\Component\ETL\Exception\RowValidationException;
use Ang3\Component\ETL\Metadata\ComponentMetadata;
use Ang3\Component\ETL\Metadata\FieldMetadata;
use Ang3\Component\ETL\Metadata\FieldSourceMetadata;
use Ang3\Component\ETL\Metadata\RowMetadata;
use Ang3\Component\ETL\Pipeline\PipelineBuilder;
use Ang3\Component\ETL\Result\ProcessedRow;
use Ang3\Component\ETL\Writer\CallbackWriter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class ValidatorBridgeTest extends TestCase
{
    public function testConstraintsAreBuiltFromDeclarations(): void
    {
        $factory = new ConstraintFactory();
        [$notBlank, $length, $all] = $factory->createAll([
            'NotBlank',
            ['name' => 'Length', 'options' => ['max' => 3]],
            ['name' => 'All', 'options' => ['constraints' => [['name' => 'Length', 'options' => ['min' => 2]]]]],
        ]);

        self::assertInstanceOf(NotBlank::class, $notBlank);
        self::assertInstanceOf(Length::class, $length);
        self::assertSame(3, $length->max);
        self::assertInstanceOf(All::class, $all);
        self::assertInstanceOf(Length::class, $all->constraints[0]);
        self::assertSame($factory->createAll(['NotBlank']), $factory->createAll(['NotBlank']), 'Built once per declaration');
        self::assertInstanceOf(NotBlank::class, $factory->create(NotBlank::class));
    }

    public function testValidValuesAreReturnedUnchanged(): void
    {
        self::assertSame('FR7630006000011234567890189', $this->validate('FR7630006000011234567890189', ['constraints' => ['Iban']]));
        self::assertNull($this->validate(null, ['constraints' => ['Iban']]), 'Null is ignored like in Symfony');
        self::assertSame('978-2-07-036822-8', $this->validate('978-2-07-036822-8', ['constraints' => [['name' => 'Isbn']]]));
    }

    public function testInvalidValuesAreReportedWithTheViolation(): void
    {
        try {
            // The length of a French IBAN is checked against the registry maintained by Symfony
            $this->validate('FR763000600001123456789018', ['constraints' => ['NotBlank', 'Iban']]);
            self::fail('An exception was expected.');
        } catch (EtlException $exception) {
            self::assertSame(EtlErrorCode::InvalidFieldValue, $exception->errorCode());
            self::assertSame('validate', $exception->errorParameters()['transformer']);
            self::assertSame('Iban', $exception->errorParameters()['constraint']);
            self::assertSame(1, $exception->errorParameters()['violations']);
            self::assertIsString($exception->errorParameters()['violation_code']);
            self::assertStringContainsString('IBAN', (string) $exception->errorParameters()['violation_message']);
        }
    }

    public function testInvalidValuesCanBeNulledOrPassed(): void
    {
        self::assertNull($this->validate('abc', ['constraints' => [['name' => 'Length', 'options' => ['max' => 2]]], 'on_invalid' => 'null']));
        self::assertSame('abc', $this->validate('abc', ['constraints' => [['name' => 'Length', 'options' => ['max' => 2]]], 'on_invalid' => 'pass']));
    }

    public function testInvalidDeclarationsAreConfigurationErrors(): void
    {
        foreach ([
            ['constraints' => ['Unknown']],
            ['constraints' => [['name' => 'Length', 'options' => ['unknown_argument' => 1]]]],
            ['constraints' => [42]],
            ['constraints' => [['name' => 'Iban', 'options' => 'max']]],
        ] as $options) {
            try {
                (new ValidateTransformer())->optionsSchema()->resolve($options);
                self::fail('The options were expected to be invalid.');
            } catch (InvalidConfigurationException $exception) {
                self::assertSame('constraints', $exception->violations()[0]->path);
            }
        }
    }

    public function testRowConstraints(): void
    {
        $validator = new ConstraintsRowValidator();
        $options = $validator->optionsSchema()->resolve([
            'fields' => ['email' => ['NotBlank', 'Email'], 'code' => [['name' => 'Length', 'options' => ['min' => 3]]]],
            'row' => [['name' => 'Expression', 'options' => ['expression' => "value['due_at'] >= value['ordered_at']", 'message' => 'The due date is before the order date.']]],
        ]);

        $validator->validate($options, $this->context(['email' => 'a@example.com', 'code' => 'ABC', 'ordered_at' => 1, 'due_at' => 2]));

        try {
            $validator->validate($options, $this->context(['email' => 'not an email', 'code' => 'AB', 'ordered_at' => 2, 'due_at' => 1]));
            self::fail('An exception was expected.');
        } catch (RowValidationException $exception) {
            self::assertSame(['email', 'code'], $exception->fields());
            self::assertSame('constraints', $exception->validator());
            self::assertSame(3, $exception->errorParameters()['violations']);
            self::assertStringContainsString('The due date is before the order date.', $exception->getMessage());
            self::assertStringContainsString('email: ', $exception->getMessage());
        }
    }

    public function testInAPipeline(): void
    {
        $rows = [];
        $builder = PipelineBuilder::create()->writer(new CallbackWriter(static function (ProcessedRow $row) use (&$rows): void {
            $rows[] = $row;
        }));
        ValidatorComponents::register($builder);

        $report = $builder->buildEngine()->process(Dataset::fromArrays(new Definition(
            fields: [
                // The core transformer cleans, the validator checks the registry
                // The registry maintained by Symfony checks the length of the IBAN of each country
                new FieldMetadata('iban', new FieldSourceMetadata('IBAN'), steps: [new ComponentMetadata('validate', ['constraints' => ['Iban']])]),
                new FieldMetadata('email', new FieldSourceMetadata('Email')),
            ],
            validators: [new ComponentMetadata('constraints', ['fields' => ['email' => ['NotBlank']]])],
        ), [
            ['IBAN' => 'FR76 3000 6000 0112 3456 7890 189', 'Email' => 'a@example.com'],
            ['IBAN' => 'FR76 3000 6000 0112 3456 7890 18', 'Email' => 'a@example.com'],
            ['IBAN' => 'FR7630006000011234567890189', 'Email' => ''],
        ]));

        self::assertFalse($report->hasFatalError());
        self::assertSame(1, $report->validRows());
        self::assertSame('FR76 3000 6000 0112 3456 7890 189', $rows[0]->output->get('iban'));
        self::assertSame(['invalid_field_value' => 1, 'row_validation_failed' => 1], $report->invalidRowCountsByCode());
    }

    public function testDeclarationsFoundByTheReview(): void
    {
        $factory = new ConstraintFactory();

        // Short names inside the composite constraints
        [$all] = $factory->createAll([['name' => 'All', 'options' => ['constraints' => ['NotBlank']]]]);
        self::assertInstanceOf(All::class, $all);
        self::assertInstanceOf(NotBlank::class, $all->constraints[0]);

        [$collection] = $factory->createAll([['name' => 'Collection', 'options' => ['fields' => ['email' => 'Email', 'name' => 'NotBlank']]]]);
        self::assertInstanceOf(\Symfony\Component\Validator\Constraints\Collection::class, $collection);
        self::assertSame(['email', 'name'], array_keys($collection->fields));

        // A business option shaped like a declaration is kept as is
        [$expression] = $factory->createAll([['name' => 'Expression', 'options' => ['expression' => 'value == x', 'values' => ['name' => 'x']]]]);
        self::assertSame(['name' => 'x'], $expression->values);

        // Constraint objects holding closures can be cached
        $callback = new \Symfony\Component\Validator\Constraints\Callback(static fn () => null);
        self::assertSame($factory->createAll([$callback]), $factory->createAll([$callback]));
    }

    public function testASingleMapDeclarationPerField(): void
    {
        $validator = new ConstraintsRowValidator();
        $options = $validator->optionsSchema()->resolve(['fields' => [
            'code' => ['name' => 'Length', 'options' => ['min' => 3]],
            'tags' => [['name' => 'All', 'options' => ['constraints' => [['name' => 'Length', 'options' => ['max' => 2]]]]]],
        ]]);

        try {
            $validator->validate($options, $this->context(['code' => 'AB', 'tags' => ['ok', 'too long']]));
            self::fail('An exception was expected.');
        } catch (RowValidationException $exception) {
            self::assertSame(['code', 'tags'], $exception->fields());
            self::assertStringContainsString('tags[1]: ', $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function validate(mixed $value, array $options): mixed
    {
        $transformer = new ValidateTransformer();

        return $transformer->transform($value, $transformer->optionsSchema()->resolve($options), new FieldMetadata('field'), $this->context([]));
    }

    /**
     * @param array<string, mixed> $output
     */
    private function context(array $output): DefaultContext
    {
        return new DefaultContext($this->createStub(DatasetInterface::class), new RowMetadata(), new RowMetadata($output));
    }
}
