<?php

declare(strict_types=1);

namespace HsrcpayWp;

/**
 * Merchant choices: which granted account the site uses, and the sandbox. Sandbox accounts (`ac_test_...`) belong to
 * a live account; the installation reaches them through it.
 */
final class Settings
{
    public const OPTION = 'hsrcpay_settings';

    /**
     * @return array{account_id: string, test_mode: bool, sandbox_account_id: string}
     */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = \is_array($stored) ? $stored : [];

        return [
            'account_id' => \is_string($stored['account_id'] ?? null) ? $stored['account_id'] : '',
            'test_mode' => true === ($stored['test_mode'] ?? false),
            'sandbox_account_id' => \is_string($stored['sandbox_account_id'] ?? null) ? $stored['sandbox_account_id'] : '',
        ];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(array $values): void
    {
        update_option(self::OPTION, array_merge($this->all(), $values), false);
    }

    public function clear(): void
    {
        delete_option(self::OPTION);
    }

    public function isTestMode(): bool
    {
        $all = $this->all();

        return $all['test_mode'] && '' !== $all['sandbox_account_id'];
    }

    /** The account calls go to: the sandbox account in test mode, otherwise the chosen live account. */
    public function activeAccountId(): string
    {
        $all = $this->all();

        return $this->isTestMode() ? $all['sandbox_account_id'] : $all['account_id'];
    }

    /** Sandbox account ids carry `_test_`. */
    public static function isSandboxAccountId(string $accountId): bool
    {
        return 1 === preg_match('/^ac_test_[A-Za-z0-9]+$/', $accountId);
    }
}
