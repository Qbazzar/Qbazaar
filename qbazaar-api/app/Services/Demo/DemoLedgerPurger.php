<?php

declare(strict_types=1);

namespace App\Services\Demo;

use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Removes the journal rows of the demo users. The ledger models refuse
 * updates and deletes on purpose, so this works on the tables directly and
 * only for rows tied to demo users or demo orders, settlements, withdrawals
 * and promotions. Accounts that lose entries but stay (the platform's, or a
 * real member's) get their balances and running balances rebuilt.
 */
class DemoLedgerPurger
{
    private const int CHUNK = 500;

    public function __construct(private readonly DemoDataScope $scope) {}

    /** @return list<string> */
    public function transactionIds(): array
    {
        $references = [
            'order' => $this->scope->orderIds(),
            'settlement' => $this->scope->settlementIds(),
            'withdrawal' => $this->scope->withdrawalIds(),
            'promotion' => $this->scope->promotionIds(),
        ];

        $query = DB::table('ledger_transactions')->where(function ($query) use ($references): void {
            $query->whereIn('id', DB::table('ledger_entries')->select('transaction_id')->whereIn('account_id', $this->accountIds()));

            foreach ($references as $type => $ids) {
                $query->orWhere(fn ($reference) => $reference->where('reference_type', $type)->whereIn('reference_id', $ids));
            }
        });

        /** @var list<string> */
        return $query->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
    }

    public function accountCount(): int
    {
        return $this->accountIds()->count();
    }

    public function purge(): void
    {
        $transactionIds = $this->transactionIds();

        DB::transaction(function () use ($transactionIds): void {
            $survivors = $this->survivingAccountsOf($transactionIds);

            foreach (array_chunk($transactionIds, self::CHUNK) as $chunk) {
                DB::table('ledger_entries')->whereIn('transaction_id', $chunk)->delete();
            }

            // A reversal points at the transaction it undoes, so it goes first.
            foreach ([true, false] as $reversalsFirst) {
                foreach (array_chunk($transactionIds, self::CHUNK) as $chunk) {
                    DB::table('ledger_transactions')->whereIn('id', $chunk)
                        ->when($reversalsFirst, fn ($query) => $query->whereNotNull('reversal_of'))
                        ->delete();
                }
            }

            DB::table('ledger_accounts')->where('owner_type', 'user')->whereIn('owner_id', $this->scope->userIds())->delete();

            array_map($this->rebuild(...), $survivors);
        });
    }

    private function accountIds(): Builder
    {
        return DB::table('ledger_accounts')->select('id')->where('owner_type', 'user')->whereIn('owner_id', $this->scope->userIds());
    }

    /**
     * @param list<string> $transactionIds
     * @return list<string>
     */
    private function survivingAccountsOf(array $transactionIds): array
    {
        $ids = [];

        foreach (array_chunk($transactionIds, self::CHUNK) as $chunk) {
            $found = DB::table('ledger_entries')->whereIn('transaction_id', $chunk)
                ->whereNotIn('account_id', $this->accountIds())
                ->distinct()->pluck('account_id');

            $ids = [...$ids, ...$found->map(fn (mixed $id): string => (string) $id)->all()];
        }

        return array_values(array_unique($ids));
    }

    private function rebuild(string $accountId): void
    {
        $debitNormal = DB::table('ledger_accounts')->where('id', $accountId)->value('normal_side') === 'debit';
        $balance = '0.00';

        $entries = DB::table('ledger_entries')->where('account_id', $accountId)
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'debit', 'credit', 'balance_after']);

        foreach ($entries as $entry) {
            $debit = (string) $entry->debit;
            $credit = (string) $entry->credit;
            $balance = Money::add($balance, $debitNormal ? Money::subtract($debit, $credit) : Money::subtract($credit, $debit));

            if (Money::compare($balance, (string) $entry->balance_after) !== 0) {
                DB::table('ledger_entries')->where('id', $entry->id)->update(['balance_after' => $balance]);
            }
        }

        DB::table('ledger_accounts')->where('id', $accountId)->update(['balance' => $balance]);
    }
}
