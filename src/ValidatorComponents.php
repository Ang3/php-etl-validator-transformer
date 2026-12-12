<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

use Ang3\Component\ETL\Pipeline\PipelineBuilder;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Registers the components of the bridge on a pipeline builder, sharing one validator and one constraint factory.
 */
final class ValidatorComponents
{
    public static function register(PipelineBuilder $builder, ?ValidatorInterface $validator = null): PipelineBuilder
    {
        $validator ??= Validation::createValidator();
        $constraintFactory = new ConstraintFactory();

        return $builder
            ->addTransformer(new ValidateTransformer($validator, $constraintFactory))
            ->addRowValidator(new ConstraintsRowValidator($validator, $constraintFactory))
        ;
    }
}
