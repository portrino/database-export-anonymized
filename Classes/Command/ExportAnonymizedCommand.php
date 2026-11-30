<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Command;

use Druidfi\Mysqldump\Mysqldump;
use Faker\Factory;
use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Dump\Exporter;
use Portrino\DatabaseExportAnonymized\Database\CredentialsFactory;
use Portrino\DatabaseExportAnonymized\Preset\Typo3CorePreset;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Core\Environment;

/**
 * The dump goes to stdout, written by druidfi directly; everything else goes to stderr.
 */
final class ExportAnonymizedCommand extends Command
{
    public const CONFIG_FILE = 'database-export-anonymized.php';

    protected function configure(): void
    {
        $this
            ->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'TYPO3 database connection', 'Default')
            ->addOption('exclude', 'e', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Table to leave out completely, wildcards like database:export (fnmatch)')
            ->addOption('exclude-data', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Table to dump without rows, wildcards like database:export (fnmatch)')
            ->addOption('config', null, InputOption::VALUE_REQUIRED, 'Config file, default: <project root>/' . self::CONFIG_FILE . ', then <config path>/system/' . self::CONFIG_FILE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stderr = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        // a classic mode (TER) installation lacks the Composer dependencies
        if (!class_exists(Mysqldump::class) || !class_exists(Factory::class)) {
            $stderr->writeln('<error>The export needs druidfi/mysqldump-php and fakerphp/faker, install the extension with Composer</error>');
            return Command::FAILURE;
        }
        try {
            $config = $this->loadConfig($input->getOption('config'), $stderr)
                ->exclude(...self::strings($input->getOption('exclude')))
                ->excludeData(...self::strings($input->getOption('exclude-data')));
            $connection = $input->getOption('connection');
            (new Exporter(CredentialsFactory::fromConnection(is_string($connection) ? $connection : 'Default')))->export(
                $config,
                // the same as stdout on the CLI, but goes through output buffering, so tests can capture it
                'php://output',
                static fn(string $message) => $stderr->writeln('<comment>Warning: ' . $message . '</comment>')
            );
        } catch (\Throwable $e) {
            // a partial dump may be on stdout already; the exit code makes `set -o pipefail` pulls fail
            $stderr->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }
        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $option): array
    {
        return array_values(array_filter(is_array($option) ? $option : [], is_string(...)));
    }

    private function loadConfig(mixed $path, OutputInterface $stderr): AnonymizerConfig
    {
        if (is_string($path) && $path !== '') {
            if (!is_file($path)) {
                throw new \InvalidArgumentException(sprintf('Config file %s not found', $path), 1764540008);
            }
        } else {
            $candidates = [
                Environment::getProjectPath() . '/' . self::CONFIG_FILE,
                // config/system/, deployed like settings.php
                Environment::getConfigPath() . '/system/' . self::CONFIG_FILE,
            ];
            $path = current(array_filter($candidates, is_file(...)));
            if ($path === false) {
                $stderr->writeln(sprintf(
                    '<comment>Warning: no config file found at %s, only the typo3-core preset is applied.'
                    . ' Personal data in other tables is exported unchanged.</comment>',
                    implode(' or ', $candidates)
                ));
                return AnonymizerConfig::create()->withPresets(new Typo3CorePreset());
            }
        }
        $path = (string)realpath($path);
        $stderr->writeln('Using config: ' . $path);
        return AnonymizerConfig::fromFile($path);
    }
}
