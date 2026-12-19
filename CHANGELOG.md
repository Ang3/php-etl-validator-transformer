# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Until 1.0, minor versions may contain breaking changes.

## [0.2.1] - 2026-12-19

### Changed

- Supports `ang3/php-etl-engine` 0.3.

## [0.2.0] - 2026-12-14

### Changed

- Requires `ang3/php-etl-engine` 0.2: the `on_invalid` option of the `validate` transformer is resolved as an
  `InvalidValue` enum; the configurations keep their values (`"error"`, `"null"`, `"pass"`).
- The documentation speaks of the transformers of values of `ang3/php-etl-normalizer-transformer`.

## [0.1.0] - 2026-12-14

First release: `validate` transformer and `constraints` row validator, applying any Symfony constraint declared by
its name and options (nested declarations included), checked before the first row.

[0.2.0]: https://github.com/Ang3/php-etl-validator-transformer/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Ang3/php-etl-validator-transformer/releases/tag/v0.1.0
