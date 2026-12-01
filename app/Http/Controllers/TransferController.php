<?php

namespace App\Http\Controllers;

use App\Exceptions\VerificationDeclinedException;
use App\Http\Requests\PreviewTransferRequest;
use App\Models\AccountNotification;
use App\Models\AuditLog;
use App\Models\Transfer;
use App\ProcessSimulatedTransfer;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TransferController extends Controller
{
    public function create(Request $request): View
    {
        return view('transfers.create', ['accounts' => $request->user()->accounts()->where('status', 'active')->get(), 'beneficiaries' => $request->user()->beneficiaries()->where('status', 'active')->get()]);
    }

    public function preview(PreviewTransferRequest $request): RedirectResponse
    {
        $account = $request->user()->accounts()->where('status', 'active')->findOrFail($request->integer('account_id'));
        if (stripos($account->name, 'savings') !== false || $account->account_reference === 'ICF-SAVINGS-564') {
            return back()->withInput()->withErrors([
                'account_id' => 'Outgoing transfers are restricted on this Savings Account. Please select your Checkings Account to initiate transfers.',
            ]);
        }

        $safeData = $request->safe()->only(['account_id', 'beneficiary_id', 'amount', 'reference']);
        $fee = ProcessSimulatedTransfer::isCustomerAccount($account, $request->user())
            ? ProcessSimulatedTransfer::calculateFee((string) $safeData['amount'])
            : '0.00';

        $data = [
            ...$safeData,
            'fee' => $fee,
            'idempotency_key' => (string) Str::uuid(),
        ];
        $request->session()->put('transfer.preview', $data);

        return redirect()->route('transfers.review');
    }

    public function review(Request $request): View|RedirectResponse
    {
        $data = $request->session()->get('transfer.preview');
        if (! $data) {
            return redirect()->route('transfers.create');
        }

        $account = $request->user()->accounts()->findOrFail($data['account_id']);
        $beneficiary = $request->user()->beneficiaries()->findOrFail($data['beneficiary_id']);
        $fee = ProcessSimulatedTransfer::isCustomerAccount($account, $request->user())
            ? ProcessSimulatedTransfer::calculateFee((string) $data['amount'])
            : '0.00';
        $totalDebit = bcadd((string) $data['amount'], $fee, 2);

        return view('transfers.review', compact('data', 'account', 'beneficiary', 'fee', 'totalDebit'));
    }

    public function confirm(Request $request, ProcessSimulatedTransfer $processor): RedirectResponse
    {
        $data = $request->session()->get('transfer.preview');
        if (! $data) {
            return redirect()->route('transfers.create');
        }

        try {
            $transfer = $processor->handle($request->user(), $data, $request->ip());
        } catch (VerificationDeclinedException $exception) {
            $request->session()->forget('transfer.preview');

            $transfer = $exception->transfer;
            $transfer->loadMissing(['beneficiary']);

            $fee = (string) ($transfer->metadata['fee_amount'] ?? ProcessSimulatedTransfer::calculateFee((string) $data['amount']));

            $declinePrompt = [
                'title' => 'Transaction Declined: Verification Needed',
                'subtitle' => 'Security Clearance Required',
                'reason' => 'Verification needed',
                'message' => $exception->getMessage(),
                'reference' => $transfer->reference,
                'amount' => number_format((float) $transfer->amount, 2),
                'fee' => number_format((float) $fee, 2),
                'currency' => $transfer->currency,
                'beneficiary' => $transfer->beneficiary?->display_name ?? 'Designated Beneficiary',
            ];

            return redirect()->route('transfers.create')
                ->with('error', $exception->getMessage())
                ->with('transfer_declined_prompt', $declinePrompt);
        } catch (DomainException $exception) {
            $request->session()->forget('transfer.preview');

            AccountNotification::query()->create([
                'user_id' => $request->user()->id,
                'type' => 'transfer.failed',
                'title' => 'Transfer Failed',
                'message' => $exception->getMessage(),
                'data' => [
                    'account_id' => $data['account_id'] ?? null,
                    'amount' => $data['amount'] ?? null,
                    'reason' => $exception->getMessage(),
                ],
            ]);

            AuditLog::query()->create([
                'actor_user_id' => $request->user()->id,
                'action' => 'transfer.failed',
                'target_type' => 'account',
                'target_id' => $data['account_id'] ?? null,
                'metadata' => [
                    'amount' => $data['amount'] ?? null,
                    'reason' => $exception->getMessage(),
                ],
                'ip_address' => $request->ip(),
                'occurred_at' => now(),
            ]);

            return redirect()->route('transfers.create')->with('error', $exception->getMessage());
        }

        $request->session()->forget('transfer.preview');

        return redirect()->route('transfers.receipt', $transfer)->with('success', 'Transfer completed successfully.');
    }

    public function receipt(Request $request, Transfer $transfer): View
    {
        abort_unless($transfer->sendingAccount->user_id === $request->user()->id, 404);

        return view('transfers.receipt', compact('transfer'));
    }
}
