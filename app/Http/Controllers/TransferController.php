<?php

namespace App\Http\Controllers;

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

        $data = [...$request->safe()->only(['account_id', 'beneficiary_id', 'amount', 'reference']), 'idempotency_key' => (string) Str::uuid()];
        $request->session()->put('transfer.preview', $data);

        return redirect()->route('transfers.review');
    }

    public function review(Request $request): View|RedirectResponse
    {
        $data = $request->session()->get('transfer.preview');
        if (! $data) {
            return redirect()->route('transfers.create');
        } $account = $request->user()->accounts()->findOrFail($data['account_id']);
        $beneficiary = $request->user()->beneficiaries()->findOrFail($data['beneficiary_id']);

        return view('transfers.review', compact('data', 'account', 'beneficiary'));
    }

    public function confirm(Request $request, ProcessSimulatedTransfer $processor): RedirectResponse
    {
        $data = $request->session()->get('transfer.preview');
        if (! $data) {
            return redirect()->route('transfers.create');
        } try {
            $transfer = $processor->handle($request->user(), $data);
        } catch (DomainException $exception) {
            $account = $request->user()->accounts()->find($data['account_id'] ?? null);
            $beneficiary = $request->user()->beneficiaries()->find($data['beneficiary_id'] ?? null);
            $declinedTransfer = null;

            if ($account && ! empty($data['beneficiary_id'])) {
                $declinedTransfer = Transfer::query()->create([
                    'sending_account_id' => $account->id,
                    'beneficiary_id' => $data['beneficiary_id'],
                    'reference' => 'TRF-'.Str::upper(Str::random(12)),
                    'idempotency_key' => $data['idempotency_key'] ?? (string) Str::uuid(),
                    'amount' => $data['amount'] ?? 0,
                    'currency' => $account->currency,
                    'status' => 'declined',
                    'user_reference' => $data['reference'] ?? null,
                    'failure_reason' => $exception->getMessage(),
                    'failed_at' => now(),
                    'metadata' => [
                        'decline_reason' => 'Verification needed',
                        'notice' => $exception->getMessage(),
                    ],
                ]);
            }

            AccountNotification::query()->create([
                'user_id' => $request->user()->id,
                'type' => 'transfer.failed',
                'title' => 'Transaction Declined: Verification Needed',
                'message' => $exception->getMessage(),
                'data' => [
                    'account_id' => $data['account_id'] ?? null,
                    'amount' => $data['amount'] ?? null,
                    'reason' => 'Verification needed',
                ],
            ]);

            AuditLog::query()->create([
                'actor_user_id' => $request->user()->id,
                'action' => 'transfer.declined',
                'target_type' => 'account',
                'target_id' => $data['account_id'] ?? null,
                'metadata' => [
                    'amount' => $data['amount'] ?? null,
                    'reason' => 'Verification needed',
                ],
                'ip_address' => $request->ip(),
                'occurred_at' => now(),
            ]);

            $declinePrompt = [
                'title' => 'Transaction Declined: Verification Needed',
                'subtitle' => 'Security Clearance Required',
                'reason' => 'Verification needed',
                'message' => $exception->getMessage(),
                'reference' => $declinedTransfer?->reference ?? ('TRF-'.Str::upper(Str::random(12))),
                'amount' => number_format((float) ($data['amount'] ?? 0), 2),
                'currency' => $account?->currency ?? 'USD',
                'beneficiary' => $beneficiary?->display_name ?? 'Designated Beneficiary',
            ];

            return redirect()->route('transfers.create')
                ->with('error', $exception->getMessage())
                ->with('transfer_declined_prompt', $declinePrompt);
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
