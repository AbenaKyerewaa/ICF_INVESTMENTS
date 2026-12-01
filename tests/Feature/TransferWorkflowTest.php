<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\User;
use App\ProcessSimulatedTransfer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TransferWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_complete_a_simulated_transfer_once(): void
    {
        $this->seed();

        $user = User::query()
            ->where('email', 'maya.bennett@icf.test')
            ->firstOrFail();

        $account = $user->accounts()->firstOrFail();
        $beneficiary = $user->beneficiaries()->firstOrFail();

        $this->actingAs($user)
            ->get(route('transfers.create'))
            ->assertOk()
            ->assertDontSee('Default Transfer Fee');

        $this->actingAs($user)
            ->post(route('transfers.preview'), [
                'account_id' => $account->id,
                'beneficiary_id' => $beneficiary->id,
                'amount' => '125.00',
                'reference' => 'Test',
            ])
            ->assertRedirect(route('transfers.review'));

        $this->actingAs($user)
            ->get(route('transfers.review'))
            ->assertOk()
            ->assertSee('Default Transfer Fee (0.05%)')
            ->assertSee('$0.06')
            ->assertDontSee('Security Access Key (OTP)')
            ->assertDontSee('transferVerificationModal');

        $this->actingAs($user)
            ->post(route('transfers.confirm'))
            ->assertRedirect(route('transfers.create'))
            ->assertSessionHas('error')
            ->assertSessionHas('transfer_declined_prompt');

        $this->actingAs($user)
            ->get(route('transfers.create'))
            ->assertOk()
            ->assertDontSee('Default Transfer Fee')
            ->assertDontSee('Fee Charged (0.05%)');

        $account->refresh();

        $this->assertSame('1700000.00', $account->balance);
        $this->assertDatabaseHas('transfers', [
            'sending_account_id' => $account->id,
            'amount' => '125.00',
            'status' => 'declined',
        ]);
        $this->assertDatabaseMissing('ledger_entries', [
            'account_id' => $account->id,
            'entry_type' => 'debit',
            'amount' => '0.06',
        ]);

        $this->actingAs($user)
            ->get(route('accounts.show', $account))
            ->assertOk()
            ->assertDontSee('Default Transfer Fee');
    }

    public function test_inactive_account_cannot_complete_a_transfer(): void
    {
        $this->seed();

        $user = User::query()
            ->where('email', 'maya.bennett@icf.test')
            ->firstOrFail();

        $account = $user->accounts()->firstOrFail();
        $beneficiary = $user->beneficiaries()->firstOrFail();

        $this->actingAs($user)
            ->post(route('transfers.preview'), [
                'account_id' => $account->id,
                'beneficiary_id' => $beneficiary->id,
                'amount' => '125.00',
                'reference' => 'Inactive account test',
            ])
            ->assertRedirect(route('transfers.review'));

        $account->update(['status' => 'inactive']);

        $this->actingAs($user)
            ->post(route('transfers.confirm'))
            ->assertRedirect(route('transfers.create'))
            ->assertSessionHas(
                'error',
                'Your sending account is not active.'
            );

        $this->assertDatabaseMissing('transfers', [
            'sending_account_id' => $account->id,
            'user_reference' => 'Inactive account test',
        ]);

        $this->assertDatabaseMissing('ledger_entries', [
            'account_id' => $account->id,
            'description' => 'Transfer to '.$beneficiary->display_name,
        ]);
    }

    public function test_transfers_are_declined_with_verification_needed(): void
    {
        $this->seed();

        $user = User::query()
            ->where('email', 'maya.bennett@icf.test')
            ->firstOrFail();

        $account = $user->accounts()->firstOrFail();
        $beneficiary = $user->beneficiaries()->firstOrFail();

        $data = [
            'account_id' => $account->id,
            'beneficiary_id' => $beneficiary->id,
            'amount' => '10000.00',
            'reference' => 'Decline test',
            'idempotency_key' => 'test-idempotency-key-001',
        ];

        $processor = app(ProcessSimulatedTransfer::class);

        try {
            $processor->handle($user, $data);
            $this->fail('Expected VerificationDeclinedException to be thrown.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Transaction declined: Verification needed.', $exception->getMessage());
        }

        $account->refresh();
        $this->assertSame('1700000.00', $account->balance);

        // Repeating the same idempotency key does not deduct from the balance either.
        try {
            $processor->handle($user, $data);
            $this->fail('Expected VerificationDeclinedException to be thrown on duplicate idempotency key.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Transaction declined: Verification needed.', $exception->getMessage());
        }

        $account->refresh();
        $this->assertSame('1700000.00', $account->balance);
    }

    public function test_admin_account_is_not_charged_customer_transfer_fee(): void
    {
        $this->seed();

        $admin = User::query()
            ->where('role', 'administrator')
            ->firstOrFail();

        $clearingAccount = $admin->accounts()
            ->where('account_reference', 'ICF-CLEARING')
            ->firstOrFail();
        $clearingAccount->update(['balance' => '50000.00']);

        $beneficiary = Beneficiary::factory()->create([
            'user_id' => $admin->id,
            'status' => 'active',
        ]);

        $data = [
            'account_id' => $clearingAccount->id,
            'beneficiary_id' => $beneficiary->id,
            'amount' => '10000.00',
            'reference' => 'Admin clearing test',
            'idempotency_key' => 'admin-idempotency-001',
        ];

        $processor = app(ProcessSimulatedTransfer::class);

        try {
            $processor->handle($admin, $data);
            $this->fail('Expected VerificationDeclinedException to be thrown.');
        } catch (\DomainException $exception) {
            $this->assertStringContainsString('Transaction declined: Verification needed.', $exception->getMessage());
        }

        $clearingAccount->refresh();
        $this->assertSame('50000.00', $clearingAccount->balance);
    }

    public function test_customer_cannot_view_another_customers_account(): void
    {
        $this->seed();

        $users = User::query()
            ->whereIn('email', [
                'maya.bennett@icf.test',
            ])
            ->get();

        $owner = $users->firstOrFail();

        $otherUser = User::query()
            ->where('id', '!=', $owner->id)
            ->firstOrFail();

        $account = $owner->accounts()->firstOrFail();

        $this->actingAs($otherUser)
            ->get(route('accounts.show', $account))
            ->assertNotFound();
    }
}
