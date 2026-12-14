<?php

namespace App;

use App\Models\Account;
use App\Models\AccountNotification;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\LedgerEntry;
use App\Models\Transfer;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessSimulatedTransfer
{
    public const string DEFAULT_TRANSFER_FEE_RATE = '0.0005';

    /**
     * Calculate the 0.05% default transfer fee for a given amount.
     */
    public static function calculateFee(string $amount): string
    {
        $rawFee = bcmul($amount, self::DEFAULT_TRANSFER_FEE_RATE, 6);

        return number_format(round((float) $rawFee, 2), 2, '.', '');
    }

    /**
     * Determine whether the given account belongs to a customer and is subject to transfer fees.
     */
    public static function isCustomerAccount(Account $account, User $user): bool
    {
        return $user->role === 'customer' && $account->account_reference !== 'ICF-CLEARING';
    }

    /**
     * @param  array{account_id:int,beneficiary_id:int,amount:string,reference:?string,idempotency_key:string}  $data
     */
    public function handle(User $user, array $data, ?string $ipAddress = null): Transfer
    {
        return DB::transaction(function () use ($user, $data, $ipAddress): Transfer {
            $account = Account::query()
                ->whereBelongsTo($user)
                ->whereKey($data['account_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($account->status !== 'active') {
                throw new DomainException('Your sending account is not active.');
            }

            if (stripos($account->name, 'savings') !== false || $account->account_reference === 'ICF-SAVINGS-564') {
                throw new DomainException('Withdrawals and transfers are restricted on this Savings Account. Outgoing transfers can only be processed from your Checkings Account.');
            }

            $beneficiary = Beneficiary::query()
                ->whereBelongsTo($user)
                ->where('status', 'active')
                ->whereKey($data['beneficiary_id'])
                ->firstOrFail();

            $existing = Transfer::query()
                ->where('sending_account_id', $account->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                return $existing;
            }

            $fee = self::isCustomerAccount($account, $user)
                ? self::calculateFee((string) $data['amount'])
                : '0.00';

            $totalDebit = bcadd((string) $data['amount'], $fee, 2);

            if (bccomp((string) $account->balance, $totalDebit, 2) < 0) {
                throw new DomainException('Your account has insufficient available funds to cover the transfer amount and 0.05% default transfer fee.');
            }

            $clearing = Account::query()
                ->where('account_reference', 'ICF-CLEARING')
                ->lockForUpdate()
                ->firstOrFail();

            if ($clearing->currency !== $account->currency) {
                throw new DomainException('The clearing account currency does not match the sending account currency.');
            }

            $reference = 'TRF-'.Str::upper(Str::random(12));

            $transfer = Transfer::query()->create([
                'sending_account_id' => $account->id,
                'beneficiary_id' => $beneficiary->id,
                'reference' => $reference,
                'idempotency_key' => $data['idempotency_key'],
                'amount' => $data['amount'],
                'currency' => $account->currency,
                'status' => 'completed',
                'user_reference' => $data['reference'] ?? null,
                'completed_at' => now(),
                'metadata' => [
                    'fee_rate' => '0.05%',
                    'fee_amount' => $fee,
                    'total_debit' => $totalDebit,
                ],
            ]);

            LedgerEntry::query()->create([
                'account_id' => $account->id,
                'transfer_id' => $transfer->id,
                'entry_reference' => $reference.'-D',
                'entry_type' => 'debit',
                'amount' => $data['amount'],
                'currency' => $account->currency,
                'status' => 'completed',
                'description' => 'Transfer to '.$beneficiary->display_name,
                'occurred_at' => now(),
            ]);

            LedgerEntry::query()->create([
                'account_id' => $clearing->id,
                'transfer_id' => $transfer->id,
                'entry_reference' => $reference.'-C',
                'entry_type' => 'credit',
                'amount' => $data['amount'],
                'currency' => $account->currency,
                'status' => 'completed',
                'description' => 'Settlement entry',
                'occurred_at' => now(),
            ]);

            $account->update([
                'balance' => bcsub((string) $account->balance, $totalDebit, 2),
            ]);

            AccountNotification::query()->create([
                'user_id' => $user->id,
                'type' => 'transfer.completed',
                'title' => 'Transfer Completed',
                'message' => 'Transfer of $'.number_format((float) $data['amount'], 2).' to '.$beneficiary->display_name.' has been processed successfully.',
                'data' => [
                    'transfer_id' => $transfer->id,
                    'reference' => $reference,
                    'amount' => $data['amount'],
                    'fee_amount' => $fee,
                    'beneficiary' => $beneficiary->display_name,
                ],
            ]);

            AuditLog::query()->create([
                'actor_user_id' => $user->id,
                'action' => 'transfer.completed',
                'target_type' => 'transfer',
                'target_id' => $transfer->id,
                'metadata' => [
                    'reference' => $reference,
                    'amount' => $data['amount'],
                    'fee_rate' => '0.05%',
                    'fee_amount' => $fee,
                    'total_debit' => $totalDebit,
                ],
                'ip_address' => $ipAddress,
                'occurred_at' => now(),
            ]);

            return $transfer;
        });
    }
}
