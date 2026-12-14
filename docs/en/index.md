# Validator transformers

> 🇫🇷 [Version française](../fr/index.md)

## Declaring constraints

A constraint is declared by:

- its short name, for the constraints of symfony/validator: `"NotBlank"`, `"Iban"`, `"Isbn"`...;
- its class, for any other constraint: `"App\\Validator\\Constraints\\MyConstraint"`;
- a map with its `name` and its `options` — the named arguments of its constructor:
  `{"name": "Length", "options": {"max": 255}}`.

The options of the composite constraints which hold constraints — `constraints` (`All`, `AtLeastOneOf`, `Sequentially`,
`Optional`, `Required`, `When`), `otherwise` (`When`) and the `fields` of `Collection` — take declarations too, short
names included; the other options keep their values whatever their shape:
`{"name": "All", "options": {"constraints": [{"name": "Length", "options": {"min": 2}}]}}`.

The declarations are checked before the first row (unknown constraint, invalid arguments) and built once.

## validate (transformer)

Validates the value of a field and returns it unchanged when it is valid. Place it after the cleaning steps.

| Option        | Type              | Default    | Description                                              |
|---------------|-------------------|------------|----------------------------------------------------------|
| `constraints` | list              | *required* | Constraint declarations.                                 |
| `groups`      | list<string>\|null | `null`     | Validation groups (all by default).                     |
| `on_invalid`  | string            | `error`    | `error`, `null` or `pass` (the value unchanged).         |

Like in Symfony, most constraints ignore null: add `NotNull` or `NotBlank` to require a value.

Errors: `invalid_field_value`, with the `transformer`, `constraint` (short name of the first violated constraint),
`violation_code` (Symfony code), `violation_message` and `violations` (count) parameters.

```php
// IBAN: cleaned by the "iban" transformer (ang3/php-etl-normalizer-transformer), length checked against the registry maintained by Symfony
steps: [new ComponentMetadata('iban'), new ComponentMetadata('validate', ['constraints' => ['Iban']])],
// A code of 3 to 10 characters
steps: [new ComponentMetadata('clean'), new ComponentMetadata('validate', ['constraints' => [['name' => 'Length', 'options' => ['min' => 3, 'max' => 10]]]])],
```

## constraints (row validator)

Validates a row once every field is valid.

| Option   | Type              | Default | Description                                                                          |
|----------|-------------------|---------|--------------------------------------------------------------------------------------|
| `fields` | map               | `{}`    | Constraints per field (a processed field, else a raw input column).                 |
| `row`    | list              | `[]`    | Constraints applied to the whole output row (an array), e.g. an `Expression`.       |
| `groups` | list<string>\|null | `null`  | Validation groups.                                                                  |

Every violation of the row is reported in one `row_validation_failed` error, naming the fields involved.

```php
new ComponentMetadata('constraints', [
    'fields' => ['email' => ['NotBlank', 'Email'], 'quantity' => [['name' => 'Positive']]],
    'row' => [['name' => 'Expression', 'options' => [
        'expression' => "value['due_at'] >= value['ordered_at']",
        'message' => 'The due date is before the order date.',
    ]]],
]),
```

## Registration and translations

`ValidatorComponents::register($builder, $validator)` registers both components, sharing one validator. Give a
validator built with a translator to get translated violation messages:

```php
use Symfony\Component\Validator\Validation;

$validator = Validation::createValidatorBuilder()->setTranslator($translator)->setTranslationDomain('validators')->getValidator();
ValidatorComponents::register($builder, $validator);
```
