PHP ETL — Validator transformers
================================

Validation for the [PHP ETL Engine](https://github.com/Ang3/php-etl-engine) with **any Symfony constraint**: maintained
references (IBAN registry, BIC, countries, currencies...), standards (ISBN, Luhn, card schemes, IP...) and generic rules
(lengths, ranges, choices, regular expressions, expressions between values).

The transformers of the engine **clean and normalize**, this bridge **validates**.

Installation
------------

```bash
composer require ang3/php-etl-validator-transformer
```

Requires PHP >= 8.2. Install `symfony/intl` for the Country, Currency, Language, Locale and Bic constraints, and
`symfony/expression-language` for the Expression constraint.

Usage
-----

```php
use Ang3\Component\ETL\Bridge\Validator\ValidatorComponents;
use Ang3\Component\ETL\Metadata\ComponentMetadata;
use Ang3\Component\ETL\Pipeline\PipelineBuilder;

$builder = ValidatorComponents::register(PipelineBuilder::create()->writer($writer));

// A field: cleaned by the "iban" normalizer (ang3/php-etl-normalizer-transformer), then validated against the IBAN registry
steps: [new ComponentMetadata('iban'), new ComponentMetadata('validate', ['constraints' => ['Iban']])],

// A row: values checked together
new ComponentMetadata('constraints', [
    'fields' => ['email' => ['NotBlank', 'Email']],
    'row' => [['name' => 'Expression', 'options' => ['expression' => "value['due_at'] >= value['ordered_at']"]]],
]),
```

Documentation
-------------

  * 🇬🇧 [English](docs/en/index.md)
  * 🇫🇷 [Français](docs/fr/index.md)
