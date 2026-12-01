@extends('layouts.app')

@section('content')
<div style="min-height: calc(100vh - var(--topbar-h)); background: linear-gradient(180deg, rgba(7, 15, 30, 0.35) 0%, rgba(7, 15, 30, 0.52) 100%), url('/images/details.jpg') center / cover no-repeat fixed;">
<div class="page-container">
    {{-- Header --}}
    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-4 pb-3 border-bottom" style="border-color: rgba(255, 255, 255, 0.22) !important;">
        <div>
            <h1 class="h2 fw-bold mt-2 mb-1" style="color: #ffffff !important; text-shadow: 0 2px 8px rgba(0,0,0,0.4);">Confirm Payment Instructions</h1>
            <p class="mb-0" style="color: rgba(255, 255, 255, 0.88) !important; text-shadow: 0 1px 4px rgba(0,0,0,0.35);">Review the transaction coordinates and verify authorization parameters.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge-status badge-active px-3 py-2 shadow-sm" style="font-size: 0.75rem;">
                <span style="width: 6px; height: 6px; border-radius: 50%; background: #4ade80; display: inline-block;"></span>
                Ready for Authorization
            </span>
        </div>
    </div>

    {{-- Transfer Stepper Bar --}}
    <div class="surface-card p-3 mb-4">
        <div class="row align-items-center text-center g-2">
            <div class="col-4">
                <div class="d-flex align-items-center justify-content-center gap-2 fw-semibold text-success">
                    <span style="width: 26px; height: 26px; border-radius: 50%; background: #dcfce7; color: #15803d; display: inline-grid; place-items: center; font-size: 0.75rem;">✓</span>
                    <span class="d-none d-sm-inline">1. Transfer Details</span>
                    <span class="d-inline d-sm-none">Details</span>
                </div>
            </div>
            <div class="col-4 border-start border-end">
                <div class="d-flex align-items-center justify-content-center gap-2 fw-bold text-primary">
                    <span style="width: 26px; height: 26px; border-radius: 50%; background: var(--icf-blue); color: #fff; display: inline-grid; place-items: center; font-size: 0.75rem;">2</span>
                    <span class="d-none d-sm-inline">2. Review &amp; Verify</span>
                    <span class="d-inline d-sm-none">Review</span>
                </div>
            </div>
            <div class="col-4">
                <div class="d-flex align-items-center justify-content-center gap-2 text-muted">
                    <span style="width: 26px; height: 26px; border-radius: 50%; background: #e2e8f0; color: #64748b; display: inline-grid; place-items: center; font-size: 0.75rem;">3</span>
                    <span class="d-none d-sm-inline">3. Execution &amp; Receipt</span>
                    <span class="d-inline d-sm-none">Receipt</span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        {{-- Review Breakdown (Left Column) --}}
        <div class="col-lg-8">
            <div class="surface-card p-4 p-md-5 h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-start mb-4 pb-3 border-bottom">
                        <div>
                            <h2 class="h5 fw-bold mb-1" style="color: var(--icf-navy);">Transaction Summary</h2>
                        </div>
                        <span class="badge" style="background: rgba(37,99,235,0.08); color: var(--icf-blue); border: 1px solid rgba(37,99,235,0.18); font-size: 0.72rem; font-weight: 700; text-transform: uppercase;">
                            Pending Confirmation
                        </span>
                    </div>

                    <div class="p-4 rounded-3 border mb-4" style="background: rgba(248, 250, 255, 0.9); border-color: rgba(37,99,235,0.12) !important;">
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center pb-3 border-bottom mb-3 gap-2">
                            <span class="text-secondary small text-uppercase fw-semibold tracking-wider">Settlement Amount</span>
                            <span class="fs-3 fw-bold text-primary">${{ number_format($data['amount'], 2) }} <span class="fs-6 fw-normal text-secondary">{{ $account->currency }}</span></span>
                        </div>

                        <dl class="row mb-0 gy-3">
                            <dt class="col-sm-4 text-secondary small">Source Debit Account</dt>
                            <dd class="col-sm-8 fw-semibold mb-0 text-dark">
                                {{ $account->name }}
                                <div class="text-muted font-monospace small">{{ $account->account_reference }}</div>
                            </dd>

                            <dt class="col-sm-4 text-secondary small">Beneficiary Recipient</dt>
                            <dd class="col-sm-8 fw-semibold mb-0 text-dark">{{ $beneficiary->display_name }}</dd>

                            <dt class="col-sm-4 text-secondary small">Receiving Financial Institution</dt>
                            <dd class="col-sm-8 mb-0 text-dark">{{ $beneficiary->institution_name ?: 'Designated Institution' }}</dd>

                            <dt class="col-sm-4 text-secondary small">Account / IBAN Identifier</dt>
                            <dd class="col-sm-8 font-monospace mb-0 text-dark">{{ $beneficiary->account_identifier }}</dd>

                            @if(!empty($beneficiary->routing_number))
                                <dt class="col-sm-4 text-secondary small">Routing Number</dt>
                                <dd class="col-sm-8 font-monospace mb-0 text-dark">{{ $beneficiary->routing_number }}</dd>
                            @endif

                            @if(!empty($beneficiary->bank_address))
                                <dt class="col-sm-4 text-secondary small">Bank Address</dt>
                                <dd class="col-sm-8 mb-0 text-dark">{{ $beneficiary->bank_address }}</dd>
                            @endif

                            @if(!empty($data['reference']))
                                <dt class="col-sm-4 text-secondary small">Reference Memo</dt>
                                <dd class="col-sm-8 mb-0 text-secondary">{{ $data['reference'] }}</dd>
                            @endif

                            <dt class="col-sm-4 text-secondary small">Default Transfer Fee (0.05%)</dt>
                            <dd class="col-sm-8 mb-0 text-dark fw-semibold">${{ number_format((float) $fee, 2) }} {{ $account->currency }}</dd>

                            <dt class="col-sm-4 text-secondary small">Total Authorized Debit</dt>
                            <dd class="col-sm-8 mb-0 text-primary fw-bold">${{ number_format((float) $totalDebit, 2) }} {{ $account->currency }}</dd>

                            <dt class="col-sm-4 text-secondary small">Processing Execution</dt>
                            <dd class="col-sm-8 mb-0 text-success small fw-semibold">Instant Atomic Ledger Posting</dd>
                        </dl>
                    </div>
                </div>

                <form id="transfer-confirm-form" method="POST" action="{{ route('transfers.confirm') }}" class="mt-2">
                    @csrf
                    <input type="hidden" name="security_otp" id="transfer_security_otp" value="">
                    <div class="d-flex flex-column flex-sm-row gap-3">
                        <button class="btn btn-icf-primary py-3 px-4 fw-bold fs-6 flex-grow-1" type="button" onclick="triggerTransferVerificationModal()">
                            Authorize &amp; Execute Transfer
                            <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </button>
                        <a class="btn btn-icf-secondary py-3 px-4 text-center" href="{{ route('transfers.create') }}">
                            Modify Details
                        </a>
                    </div>
                </form>
            </div>
        </div>

        {{-- Interactive Security Verification Prompt Modal --}}
        <div class="modal fade" id="transferVerificationModal" tabindex="-1" aria-labelledby="transferVerificationModalLabel" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 450px;">
                <div class="modal-content rounded-4 border shadow-2xl" style="background: rgba(7, 19, 41, 0.98); backdrop-filter: blur(20px); border-color: rgba(56, 189, 248, 0.35); color: #fff;">
                    <div class="modal-header border-bottom px-4 pt-4 pb-3" style="border-color: rgba(255, 255, 255, 0.1) !important;">
                        <div class="d-flex align-items-center gap-3">
                            <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(56, 189, 248, 0.15); display: grid; place-items: center; border: 1px solid rgba(56, 189, 248, 0.3);">
                                <svg width="22" height="22" fill="none" stroke="#38bdf8" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                            </div>
                            <div>
                                <h2 class="h5 fw-bold mb-0 text-white" id="transferVerificationModalLabel">Security Verification Required</h2>
                                <span class="small" style="color: #93c5fd; font-size: 0.76rem;">Disbursement Authorization Protocol</span>
                            </div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4 text-center">
                        <p class="text-white-50 small mb-3">
                            Verification is required to authorize the transfer of <strong class="text-white">${{ number_format($data['amount'], 2) }} {{ $account->currency }}</strong> to <strong class="text-white">{{ $beneficiary->display_name }}</strong>. Please enter your 6-digit Security Access Key.
                        </p>

                        <div class="p-3 rounded-3 mb-3 text-start" style="background: rgba(15, 23, 42, 0.6); border: 1px solid rgba(255, 255, 255, 0.08);">
                            <div class="d-flex justify-content-between small text-secondary mb-1">
                                <span>Beneficiary:</span>
                                <span class="text-white fw-semibold">{{ $beneficiary->display_name }}</span>
                            </div>
                            <div class="d-flex justify-content-between small text-secondary mb-1">
                                <span>Amount:</span>
                                <span class="text-white fw-bold">${{ number_format($data['amount'], 2) }} {{ $account->currency }}</span>
                            </div>
                            <div class="d-flex justify-content-between small text-secondary">
                                <span>Default Transfer Fee (0.05%):</span>
                                <span class="text-warning fw-semibold">${{ number_format((float) $fee, 2) }} {{ $account->currency }}</span>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-uppercase fw-bold text-white-50" style="font-size: 0.7rem; letter-spacing: 0.08em;" for="modal_transfer_otp">Security Access Key (OTP)</label>
                            <input 
                                type="password" 
                                maxlength="6" 
                                class="form-control text-center font-monospace fs-4 fw-bold tracking-widest text-white border-0 shadow-inner" 
                                id="modal_transfer_otp" 
                                placeholder="••••••"
                                autocomplete="one-time-code"
                                inputmode="numeric"
                                style="background: rgba(2, 6, 23, 0.85); border: 1px solid rgba(56, 189, 248, 0.4) !important; letter-spacing: 0.3em; height: 52px;"
                            >
                        </div>
                        <div id="modal_transfer_otp_error" class="text-danger small mt-2 d-none fw-semibold">
                            Please enter the 6-digit Security Access Key.
                        </div>
                        <div class="text-muted small mt-2" style="font-size: 0.72rem;">
                            Protected by 256-bit banking grade hardware security module.
                        </div>
                    </div>
                    <div class="modal-footer border-top px-4 py-3 d-flex justify-content-between" style="border-color: rgba(255, 255, 255, 0.1) !important;">
                        <button type="button" class="btn btn-icf-secondary py-2 px-3 fw-semibold small text-white border-white-50" data-bs-dismiss="modal" style="background: transparent;">
                            Cancel
                        </button>
                        <button type="button" class="btn btn-icf-primary py-2 px-4 fw-bold shadow-sm d-inline-flex align-items-center gap-2" onclick="confirmTransferWithVerification()">
                            Verify &amp; Authorize
                            <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <script>
        function triggerTransferVerificationModal() {
            const modalInput = document.getElementById('modal_transfer_otp');
            modalInput.value = '';
            document.getElementById('modal_transfer_otp_error').classList.add('d-none');
            const modalEl = document.getElementById('transferVerificationModal');
            const modal = new bootstrap.Modal(modalEl);
            modal.show();
            setTimeout(() => modalInput.focus(), 300);
        }

        function confirmTransferWithVerification() {
            const modalInput = document.getElementById('modal_transfer_otp');
            const code = (modalInput.value || '').trim();
            if (code.length < 6) {
                const errEl = document.getElementById('modal_transfer_otp_error');
                errEl.classList.remove('d-none');
                modalInput.focus();
                return;
            }
            document.getElementById('transfer_security_otp').value = code;
            document.getElementById('transfer-confirm-form').submit();
        }

        document.getElementById('modal_transfer_otp')?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                confirmTransferWithVerification();
            }
        });
        </script>
            </div>
        </div>

        {{-- Companion Information (Right Column) --}}
        <div class="col-lg-4">
            {{-- Account Balance Impact --}}
            <div class="surface-card p-4 mb-4">
                <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <div class="feature-icon" style="width: 2.2rem; height: 2.2rem; background: rgba(37,99,235,0.08); border-color: rgba(37,99,235,0.18);">
                        <svg width="15" height="15" fill="none" stroke="var(--icf-blue)" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12.01" y2="8"/><line x1="12" y1="16" x2="12" y2="12"/></svg>
                    </div>
                    <h3 class="h6 fw-bold mb-0" style="color: var(--icf-navy);">Balance Impact</h3>
                </div>

                <div class="d-flex justify-content-between align-items-center py-2 border-bottom small text-secondary">
                    <span>Current Balance</span>
                    <strong class="text-dark">${{ number_format($account->balance, 2) }}</strong>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom small text-danger">
                    <span>Transfer Debit</span>
                    <strong>-${{ number_format($data['amount'], 2) }}</strong>
                </div>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom small text-danger">
                    <span>Default Transfer Fee (0.05%)</span>
                    <strong>-${{ number_format((float) $fee, 2) }}</strong>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-3 small">
                    <span class="fw-semibold text-dark">Estimated Ending Balance</span>
                    <strong class="text-primary fs-6">${{ number_format((float) bcsub((string) $account->balance, $totalDebit, 2), 2) }}</strong>
                </div>

                <div class="mt-4 p-3 rounded-3 small d-flex align-items-start gap-2 bg-light border text-secondary">
                    <svg width="16" height="16" class="flex-shrink-0 mt-1" fill="none" stroke="var(--icf-blue)" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <div class="lh-sm" style="font-size: 0.74rem;">
                        <strong>Settlement Policy:</strong> Domestic ACH and Fedwire transfers settle according to daily institutional cut-off windows.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
@endsection
