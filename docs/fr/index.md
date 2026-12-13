# Transformers validator

> 🇬🇧 [English version](../en/index.md)

## Déclarer des contraintes

Une contrainte se déclare par :

- son nom court, pour les contraintes de symfony/validator : `"NotBlank"`, `"Iban"`, `"Isbn"`… ;
- sa classe, pour toute autre contrainte : `"App\\Validator\\Constraints\\MyConstraint"` ;
- une map avec son `name` et ses `options` — les arguments nommés de son constructeur :
  `{"name": "Length", "options": {"max": 255}}`.

Les options des contraintes composites qui contiennent des contraintes — `constraints` (`All`, `AtLeastOneOf`,
`Sequentially`, `Optional`, `Required`, `When`), `otherwise` (`When`) et les `fields` de `Collection` — acceptent aussi des
déclarations, noms courts compris ; les autres options gardent leur valeur quelle que soit sa forme. Par exemple :
`{"name": "All", "options": {"constraints": [{"name": "Length", "options": {"min": 2}}]}}`.

Les déclarations sont contrôlées avant la première ligne (contrainte inconnue, arguments invalides) et construites une
seule fois.

## validate (transformer)

Valide la valeur d'un champ et la renvoie telle quelle si elle est valide. À placer après les étapes de nettoyage.

| Option        | Type              | Défaut        | Description                                              |
|---------------|-------------------|---------------|----------------------------------------------------------|
| `constraints` | list              | *obligatoire* | Déclarations de contraintes.                             |
| `groups`      | list<string>\|null | `null`        | Groupes de validation (tous par défaut).                |
| `on_invalid`  | string            | `error`       | `error`, `null` ou `pass` (la valeur inchangée).         |

Comme dans Symfony, la plupart des contraintes ignorent null : ajoutez `NotNull` ou `NotBlank` pour exiger une valeur.

Erreurs : `invalid_field_value`, avec les paramètres `transformer`, `constraint` (nom court de la première contrainte
enfreinte), `violation_code` (code Symfony), `violation_message` et `violations` (nombre).

```php
// IBAN : nettoyé par le normaliseur "iban" (ang3/php-etl-normalizer-transformer), longueur contrôlée selon le registre maintenu par Symfony
steps: [new ComponentMetadata('iban'), new ComponentMetadata('validate', ['constraints' => ['Iban']])],
// Un code de 3 à 10 caractères
steps: [new ComponentMetadata('clean'), new ComponentMetadata('validate', ['constraints' => [['name' => 'Length', 'options' => ['min' => 3, 'max' => 10]]]])],
```

## constraints (validateur de ligne)

Valide une ligne une fois tous ses champs valides.

| Option   | Type              | Défaut | Description                                                                              |
|----------|-------------------|--------|------------------------------------------------------------------------------------------|
| `fields` | map               | `{}`   | Contraintes par champ (un champ traité, sinon une colonne brute de l'entrée).            |
| `row`    | list              | `[]`   | Contraintes appliquées à toute la ligne de sortie (un tableau), par exemple `Expression`. |
| `groups` | list<string>\|null | `null` | Groupes de validation.                                                                  |

Toutes les violations de la ligne sont rapportées dans une seule erreur `row_validation_failed`, qui nomme les champs
concernés.

```php
new ComponentMetadata('constraints', [
    'fields' => ['email' => ['NotBlank', 'Email'], 'quantity' => [['name' => 'Positive']]],
    'row' => [['name' => 'Expression', 'options' => [
        'expression' => "value['due_at'] >= value['ordered_at']",
        'message' => 'La date d\'échéance précède la date de commande.',
    ]]],
]),
```

## Enregistrement et traductions

`ValidatorComponents::register($builder, $validator)` enregistre les deux composants, avec un validateur partagé. Fournissez
un validateur construit avec un traducteur pour obtenir des messages de violation traduits :

```php
use Symfony\Component\Validator\Validation;

$validator = Validation::createValidatorBuilder()->setTranslator($translator)->setTranslationDomain('validators')->getValidator();
ValidatorComponents::register($builder, $validator);
```
