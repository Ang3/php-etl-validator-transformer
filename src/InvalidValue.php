<?php

/*
 * This file is part of package ang3/php-etl-validator-transformer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\ETL\Bridge\Validator;

/**
 * What the validate transformer does with an invalid value.
 */
enum InvalidValue: string
{
    /**
     * A validation error of the field.
     */
    case Error = 'error';

    /**
     * Replaced by null.
     */
    case Null = 'null';

    /**
     * Returned unchanged.
     */
    case Pass = 'pass';
}
