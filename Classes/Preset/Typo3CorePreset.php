<?php

declare(strict_types=1);

namespace Portrino\DatabaseExportAnonymized\Preset;

use Portrino\DatabaseExportAnonymized\Core\Config\AnonymizerConfig;
use Portrino\DatabaseExportAnonymized\Core\Config\PresetInterface;
use Portrino\DatabaseExportAnonymized\Core\Config\TableRule;

/**
 * Core tables and optional system extensions (felogin). Rules on columns that don't exist
 * in an installation are ignored silently. Never skips rows: agency accounts are excluded
 * in the project config.
 */
final class Typo3CorePreset implements PresetInterface
{
    /**
     * argon2i hash of "Password1!", the password of every user after an anonymized export
     */
    public const PASSWORD_HASH = '$argon2i$v=19$m=65536,t=4,p=1$ckRSbTNGbGR3R2VVSVlWTw$MaNrwbHcqhYv+D2FKGi8msbX0Vk6Ph88OZ5VTz5hW8Q';

    public function apply(AnonymizerConfig $config): void
    {
        $config
            ->excludeData(
                'cf_*',
                'cache_*',
                '[bf]e_sessions',
                'sys_history',
                'sys_log',
                'sys_refindex',
                'sys_lockedrecords',
                'sys_http_report',
            )
            ->table('fe_users', fn(TableRule $t): TableRule => $this->account($t)
                ->column('first_name', 'firstName', group: 'firstName')
                ->column('middle_name', 'firstName', group: 'firstName')
                ->column('last_name', 'lastName', group: 'lastName')
                ->column(
                    'name',
                    static fn(array $row): string => trim(self::value($row, 'first_name') . ' ' . self::value($row, 'last_name')),
                    when: static fn(array $row, array $original): bool => ($original['first_name'] ?? '') !== '' || ($original['last_name'] ?? '') !== ''
                )
                ->column('name', 'name')
                ->column('address', 'streetAddress')
                ->column('zip', 'postcode')
                ->column('city', 'city')
                ->column('telephone', 'phoneNumber', group: 'phone')
                ->column('fax', 'phoneNumber', group: 'phone')
                ->column('company', 'company')
                ->column('www', 'url')
                ->column('description', fixed: '')
                ->column('felogin_forgotHash', fixed: ''))
            ->table('be_users', fn(TableRule $t): TableRule => $this->account($t)
                ->column('realName', 'name')
                ->column('description', fixed: '')
                ->column('password_reset_token', fixed: ''));
    }

    /**
     * Columns fe_users and be_users share.
     */
    private function account(TableRule $t): TableRule
    {
        return $t
            ->column('email', 'safeEmail', unique: true, group: 'email')
            // TYPO3's own CLI user is no person, renaming it would leave an orphaned admin
            ->column(
                'username',
                static fn(array $row, array $original): string => self::value($original, 'username'),
                when: static fn(array $row, array $original): bool => str_starts_with(self::value($original, 'username'), '_cli_')
            )
            // a username that was the email address becomes the new fake email address
            ->column(
                'username',
                static fn(array $row): string => self::value($row, 'email'),
                when: static fn(array $row, array $original): bool => $original['username'] === $original['email']
            )
            ->column('username', 'userName', unique: true)
            ->column('password', fixed: self::PASSWORD_HASH)
            // TOTP secrets and recovery codes of real users
            ->column('mfa', fixed: '');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function value(array $row, string $column): string
    {
        $value = $row[$column] ?? '';
        return is_scalar($value) ? (string)$value : '';
    }
}
