# AGENTS.md

TYPO3 extension `database_export_anonymized` (Composer:
`portrino/database-export-anonymized`, namespace
`Portrino\DatabaseExportAnonymized`). It provides the console command
`database:export-anonymized`, which dumps the database to stdout like
`database:export` and replaces personal data with fake data in the stream.

## Support matrix

TYPO3 12.4, 13.4 and 14.3 on PHP 8.2–8.5 (TYPO3 12: up to 8.4). Every change
must work on all of them:

- No syntax newer than PHP 8.2. Don't raise the PHP sets in `Build/rector.php`.
- Only public TYPO3 API. Check `@internal` in the core sources of each version
  under `.Build/<version>/vendor/typo3/`.
- `require` in `composer.json`, `constraints` in `ext_emconf.php`, the
  `ExtEmConfRector` constraints and the README table must match.

## How it works

- `Classes/Core` has no TYPO3 dependency, it shall become the package
  `portrino/database-export-anonymized-core` (a WordPress variant would reuse
  it). PHPStan (`disallowedNamespaces` in `Build/phpstan.neon`) forbids
  `TYPO3\*` and the non-Core namespaces of this package there. TYPO3-specific
  are only `Command/`, `Database/` and `Preset/`.
- Dump engine: `druidfi/mysqldump-php` 2.x (PDO only, no DBAL). `Exporter`
  sets `add-drop-table`, `skip-dump-date` (byte-identical dumps),
  `default-character-set` (druidfi defaults to 3-byte `utf8`) and disables
  persistent PDO connections (druidfi default). It reads
  `information_schema.COLUMNS` first to drop rules on missing tables/columns
  (warning for project rules, silent for preset rules) and to reject rules on
  binary columns except `fixed: ''` (druidfi dumps them as `0x<hex>`) and on
  numeric columns except an int `fixed` (druidfi writes them unquoted).
- `RowTransformer` is druidfi's `setTransformTableRowHook`. In 2.x the hook
  must return the row with the same keys; `null` breaks the INSERT (only 3.x,
  PHP 8.4+, can drop rows). Therefore `skipIf` means "export unchanged".
- Config (`AnonymizerConfig`, `TableRule`, `ColumnRule`): types only, no Faker
  method names (`FakeValueGeneratorInterface::TYPES`). Rules of the project
  config for a column replace the preset's rules of that column in place, so
  derived columns (e.g. `name`) never see real values.
- Seeding: `Seed::for($group, $original)` = sha256, 32 raw bytes.
  `FakerAdapter` keeps one `Faker\Generator` for the run (its `__destruct()`
  reseeds) and calls `seed()` per value; deterministic per Faker version and
  PHP version range (Faker uses `MT_RAND_PHP` below 8.3, `MT_RAND_MT19937` from 8.3).
  `ValueAnonymizer` handles `unique` (retry seeds, then a deterministic suffix,
  never an exception in a running dump). The interface takes the raw seed so a
  later quidam adapter (PHP 8.4+, `suggest`) can use `Random\Randomizer`.
- `ExportAnonymizedCommand` writes the dump to `php://output` (stdout on the
  CLI, capturable with `ob_start()` in tests) and everything else to stderr.
  Never write to `$output`. Registered in `Configuration/Services.yaml` with
  `schedulable: false`; don't switch to `#[AsCommand]` while v12/v13 are
  supported.
- Config file: `--config`, otherwise the first of
  `<project root>/database-export-anonymized.php` and
  `Environment::getConfigPath()/system/database-export-anonymized.php`;
  without one only `Typo3CorePreset` is applied, with a warning naming both.
- `Typo3CorePreset` is the only preset and never uses `skipIf`. Other
  extensions get copyable examples in `Resources/Private/Examples/`
  (`ExamplesTest` loads them).

## Workflow

DDEV (typo3-multi-version-extension add-on) with one Composer instance per
TYPO3 version in `.Build/12`, `.Build/13`, `.Build/14`; tools and the
extension's own dev dependencies live in `.Build/vendor`
(`ddev composer install` at the root).

- `ddev start`, `ddev install all` (set up the instances; needed again after
  adding top-level files or directories, the instances symlink them one by one).
- `ddev 13 typo3 database:export-anonymized`, `ddev all <cmd>`. The wrappers
  print a header line to stdout: for a dump you import, use
  `ddev exec "cd .Build/13 && vendor/bin/typo3 database:export-anonymized"`.
- `ddev composer ci`: static checks. `ddev composer ci:php:rector`,
  `ddev composer fix:php:cs`, `ddev composer fix:php:rector`.
- PHPStan level max: fix the cause, don't suppress or baseline errors.
- Overrides for the add-on belong in `.ddev/docker-compose.zz-project.yaml`
  and `.ddev/.setup/project.sh`, not in `#ddev-generated` files.

## Testing

- `Tests/Unit` (`Build/phpunit.xml.dist`): Core without database.
- `Tests/Functional` (`Build/phpunit-functional.xml.dist`): the command via
  `CommandRegistry` and `CommandTester` against a real database; the dump is
  re-imported (mysqli `multi_query`) and checked row by row. The test database
  is shared by all tests of the class: restore schema changes.
- `ddev test [12|13|14|all] [phpunit options]` runs both suites in every
  instance (`ADDITIONAL_PACKAGES` in `.ddev/.setup/project.sh` installs
  `typo3/testing-framework` there). `ddev composer test` runs them at the
  root against the TYPO3 version in `.Build/vendor`.

## Git

Commit subject prefixes `[FEATURE]`, `[TASK]`, `[BUGFIX]`, `[CLEANUP]`,
following the TYPO3 commit message rules: imperative subject, capitalized
after the prefix, under 52 chars if possible, never over 72; body wrapped at
72 explaining what and why.
