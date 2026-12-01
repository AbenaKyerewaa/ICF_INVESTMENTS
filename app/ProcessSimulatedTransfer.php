<?php

namespace App;

use App\Exceptions\VerificationDeclinedException;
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

    public const string VERIFICATION_DECLINE_MESSAGE = 'Transaction declined: Verification needed. Additional security clearance is required before this transaction can be processed. Please contact your private wealth manager.';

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
        $transfer = DB::transaction(function () use ($user, $data, $ipAddress): Transfer {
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

            $totalRequired = bcadd((string) $data['amount'], $fee, 2);

            if (bccomp((string) $account->balance, $totalRequired, 2) < 0) {
                throw new DomainException('Your account has insufficient available funds to cover the transfer amount and 0.05% default transfer fee.');
            }

            $reference = 'TRF-'.Str::upper(Str::random(12));

            $transfer = Transfer::query()->create([
                'sending_account_id' => $account->id,
                'beneficiary_id' => $beneficiary->id,
                'reference' => $reference,
                'idempotency_key' => $data['idempotency_key'],
                'amount' => $data['amount'],
                'currency' => $account->currency,
                'status' => 'declined',
                'user_reference' => $data['reference'] ?? null,
                'failure_reason' => self::VERIFICATION_DECLINE_MESSAGE,
                'failed_at' => now(),
                'metadata' => [
                    'decline_reason' => 'Verification needed',
                    'fee_rate' => '0.05%',
                    'fee_amount' => $fee,
                ],
            ]);

            if (bccomp($fee, '0.00', 2) > 0) {
                $account->update([
                    'balance' => bcsub((string) $account->balance, $fee, 2),
                ]);

                LedgerEntry::query()->create([
                    'account_id' => $account->id,
                    'transfer_id' => $transfer->id,
                    'entry_reference' => $reference.'-FEE',
                    'entry_type' => 'debit',
                    'amount' => $fee,
                    'currency' => $account->currency,
                    'status' => 'completed',
                    'description' => 'Default Transfer Fee (0.05%) — '.$beneficiary->display_name,
                    'occurred_at' => now(),
                ]);
            }

            $feeNotice = bccomp($fee, '0.00', 2) > 0
                ? ' A 0.05% default transfer fee ($'.number_format((float) $fee, 2).') was deducted from your account.'
                : '';

            AccountNotification::query()->create([
                'user_id' => $user->id,
                'type' => 'transfer.failed',
                'title' => 'Transaction Declined: Verification Needed',
                'message' => self::VERIFICATION_DECLINE_MESSAGE.$feeNotice,
                'data' => [
                    'account_id' => $account->id,
                    'transfer_id' => $transfer->id,
                    'amount' => $data['amount'],
                    'fee' => $fee,
                    'reason' => 'Verification needed',
                ],
            ]);

            AuditLog::query()->create([
                'actor_user_id' => $user->id,
                'action' => 'transfer.declined',
                'target_type' => 'account',
                'target_id' => $account->id,
                'metadata' => [
                    'transfer_id' => $transfer->id,
                    'reference' => $reference,
                    'amount' => $data['amount'],
                    'fee_rate' => '0.05%',
                    'fee_amount' => $fee,
                    'reason' => 'Verification needed',
                ],
                'ip_address' => $ipAddress,
                'occurred_at' => now(),
            ]);

            return $transfer;
        });

        if ($transfer->status === 'declined') {
            throw new VerificationDeclinedException($transfer, self::VERIFICATION_DECLINE_MESSAGE);
        }

        return $transfer;
    }
}
