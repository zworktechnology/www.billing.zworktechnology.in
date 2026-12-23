<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Proforma;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * For when APP_KEY was lost. Values that were locked with the old key can't be read any more, and a page that shows one fails.
 * Without --repair it only counts them. Values that open with the present key are never touched.
 */
class LockedValues extends Command
{
    protected $signature = 'app:locked-values {--repair : Replace the locked values, after saving a copy of them}';

    protected $description = 'Find (and repair) values that were locked with a lost APP_KEY';

    private const COLUMNS = [
        'bank_accounts' => ['account_number'],
        'parties' => ['bank_account'],
        'users' => ['authenticator_secret', 'recovery_codes'],
        'invoices' => ['payment'],
        'proformas' => ['payment'],
    ];

    public function handle(): int
    {
        $locked = $this->locked();

        $this->table(['Where', 'Value', 'Locked'], collect(self::COLUMNS)
            ->flatMap(fn ($columns, $table) => array_map(fn ($c) => [$table, $c, $locked["{$table}.{$c}"]->count()], $columns))->all());

        if ($locked->every->isEmpty()) {
            $this->info('Nothing is locked.');

            return self::SUCCESS;
        }

        if (! $this->option('repair')) {
            $this->line('Nothing was changed. Add --repair to fix them.');

            return self::SUCCESS;
        }

        // Asked first, so that stopping here changes nothing.
        $numbers = $locked['bank_accounts.account_number']->map(fn ($value, $id) => $this->askNumber($id));

        if (! $this->confirm('Replace these locked values now? A copy of them is saved first.')) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }

        // With the old key this file could still bring everything back.
        $copy = 'backups/locked-values-'.now()->format('Y-m-d-His').'.json';

        if (! Storage::disk('local')->put($copy, json_encode($locked, JSON_THROW_ON_ERROR))) {
            $this->error('The copy could not be saved, so nothing was changed.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($locked, $numbers) {
            foreach ($numbers as $id => $number) {
                DB::table('bank_accounts')->where('id', $id)->update(['account_number' => $number === null ? null : Crypt::encryptString($number)]);
            }

            DB::table('parties')->whereIn('id', $locked['parties.bank_account']->keys())->update(['bank_account' => null]);
            DB::table('users')->whereIn('id', $locked['users.authenticator_secret']->keys())
                ->update(['authenticator_secret' => null, 'authenticator_enabled_at' => null, 'authenticator_last_step' => null]);
            DB::table('users')->whereIn('id', $locked['users.recovery_codes']->keys())->update(['recovery_codes' => null]);

            foreach (['invoices', 'proformas'] as $table) {
                foreach ($locked["{$table}.payment"]->keys() as $id) {
                    DB::table($table)->where('id', $id)->update(['payment' => $this->payment(DB::table($table)->where('id', $id)->value('bank_account_id'))]);
                }
            }
        });

        $this->info('Repaired. The copy is in storage/app/private/'.$copy);

        $this->tell('Type the bank account number again for', DB::table('parties')->whereIn('id', $locked['parties.bank_account']->keys())->pluck('name'));
        $this->tell('Set up the authenticator app again for', DB::table('users')->whereIn('id', $locked['users.authenticator_secret']->keys())->pluck('username'));
        $this->tell('Make new recovery codes for', DB::table('users')->whereIn('id', $locked['users.recovery_codes']->keys())->pluck('username'));
        $this->tell('No payment details, because no bank account was chosen',
            collect([[Invoice::class, 'invoices'], [Proforma::class, 'proformas']])->flatMap(fn ($t) => DB::table($t[1])->whereIn('id', $locked["{$t[1]}.payment"]->keys())->whereNull('payment')->pluck('number')));

        return self::SUCCESS;
    }

    /** @return Collection<string, Collection<int, string>> the locked values by "table.column", each by row id */
    private function locked(): Collection
    {
        return collect(self::COLUMNS)->flatMap(fn ($columns, $table) => collect($columns)->mapWithKeys(fn ($column) => [
            "{$table}.{$column}" => DB::table($table)->whereNotNull($column)->pluck($column, 'id')->reject(fn ($value) => self::opens($value)),
        ]));
    }

    private static function opens(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function askNumber(int $id): ?string
    {
        $name = DB::table('bank_accounts')->where('id', $id)->value('name');

        do {
            $number = preg_replace('/\s+/', '', (string) $this->ask("Account number of \"{$name}\" (Enter to leave it empty)"));

            if ($number === '') {
                return null;
            }
        } while (! preg_match('/^\d{6,18}$/', $number) && $this->warn('Use 6 to 18 digits.') === null);

        return $number;
    }

    /** What a new invoice keeps of its bank account. */
    private function payment(?int $accountId): ?string
    {
        $account = $accountId ? DB::table('bank_accounts')->find($accountId) : null;

        if (! $account) {
            return null;
        }

        return Crypt::encryptString(json_encode([
            'holder' => $account->holder ?: config('invoice.company'),
            'account_number' => $account->account_number && self::opens($account->account_number) ? Crypt::decryptString($account->account_number) : null,
            'ifsc' => $account->ifsc, 'bank_branch' => $account->bank_branch, 'bank_name' => $account->bank_name,
            'upi_id' => $account->upi_id, 'upi_number' => $account->upi_number,
        ], JSON_THROW_ON_ERROR));
    }

    /** @param  Collection<int, string>  $names */
    private function tell(string $what, Collection $names): void
    {
        if ($names->isNotEmpty()) {
            $this->line("{$what}: ".$names->implode(', ').'.');
        }
    }
}
