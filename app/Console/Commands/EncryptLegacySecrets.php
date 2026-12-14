<?php

namespace App\Console\Commands;

use App\Models\AppSetting;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EncryptLegacySecrets extends Command
{
    protected $signature = 'app:encrypt-legacy-secrets';

    protected $description = 'Encrypt plaintext API tokens and secrets already stored in the database';

    public function handle(): int
    {
        $updated = 0;

        foreach ($this->columns() as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            DB::table($table)
                ->whereNotNull($column)
                ->orderBy('id')
                ->select(['id', $column])
                ->lazyById()
                ->each(function (object $row) use ($table, $column, &$updated): void {
                    $value = $row->{$column};

                    if (! is_string($value) || $value === '' || $this->encrypted($value)) {
                        return;
                    }

                    DB::table($table)->where('id', $row->id)->update([
                        $column => Crypt::encryptString($value),
                    ]);
                    $updated++;
                });
        }

        $password = AppSetting::query()->where('key', 'user_defaults.password')->first();

        if ($password && is_string($password->value) && $password->value !== '' && ! $this->encrypted($password->value)) {
            $password->forceFill(['value' => Crypt::encryptString($password->value)])->saveQuietly();
            $updated++;
        }

        $this->info($updated === 0 ? 'No plaintext secrets were waiting to be encrypted.' : "Encrypted {$updated} stored secret ".($updated === 1 ? 'value' : 'values').'.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function columns(): array
    {
        return [
            ['users', 'microsoft_client_secret'],
            ['push_subscriptions', 'public_key'],
            ['push_subscriptions', 'auth_token'],
            ['client_payment_methods', 'customer_profile_id'],
            ['client_payment_methods', 'payment_profile_id'],
        ];
    }

    private function encrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
