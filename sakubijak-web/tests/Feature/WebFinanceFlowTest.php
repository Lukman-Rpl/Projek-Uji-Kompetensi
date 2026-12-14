<?php

namespace Tests\Feature;

use App\Models\Categories;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebFinanceFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_page_has_income_expense_and_transfer_entry_options(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/transactions')
            ->assertOk()
            ->assertSee('Catat transaksi')
            ->assertSee('Pemasukan')
            ->assertSee('Pengeluaran')
            ->assertSee('Transfer antar akun');
    }

    public function test_web_income_and_expense_entries_update_the_account_balance(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallet()->firstOrFail();
        $category = Categories::create(['categories' => 'Umum']);

        $this->actingAs($user)->post('/transactions', [
            'type' => 'income',
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'amount' => 50000,
            'date' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect('/transactions');

        $this->post('/transactions', [
            'type' => 'expense',
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'amount' => 15000,
            'date' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect('/transactions');

        $this->assertSame(35000.0, (float) $wallet->fresh()->balance);
        $this->assertSame(2, Transaction::where('wallet_id', $wallet->id)->where('is_transfer', false)->count());
    }

    public function test_web_transfer_updates_both_accounts_and_records_a_transfer_pair(): void
    {
        $user = User::factory()->create();
        $fromWallet = $user->wallet()->firstOrFail();
        $fromWallet->update(['balance' => 100000]);
        $toWallet = Wallet::create([
            'name' => 'Tabungan',
            'type' => 'personal',
            'balance' => 0,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->post('/transactions', [
                'type' => 'transfer',
                'from_wallet_id' => $fromWallet->id,
                'to_wallet_id' => $toWallet->id,
                'amount' => 25000,
                'date' => now()->format('Y-m-d H:i:s'),
                'description' => 'Pindah tabungan',
            ])
            ->assertRedirect('/transactions');

        $this->assertSame(75000.0, (float) $fromWallet->fresh()->balance);
        $this->assertSame(25000.0, (float) $toWallet->fresh()->balance);
        $this->assertSame(2, Transaction::where('is_transfer', true)->count());
        $this->assertSame(1, Transaction::where('wallet_id', $fromWallet->id)->where('type', 'expense')->where('is_transfer', true)->count());
        $this->assertSame(1, Transaction::where('wallet_id', $toWallet->id)->where('type', 'income')->where('is_transfer', true)->count());
    }

    public function test_new_finance_account_starts_at_zero_even_if_a_balance_is_submitted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/wallets', [
                'name' => 'Dana darurat',
                'balance' => 500000,
            ])
            ->assertRedirect('/wallets');

        $account = Wallet::where('user_id', $user->id)->where('name', 'Dana darurat')->firstOrFail();
        $this->assertSame(0.0, (float) $account->balance);
    }

    public function test_account_budget_can_be_saved_and_is_shown_on_account_details(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallet()->firstOrFail();

        $this->actingAs($user)
            ->post("/wallets/{$wallet->id}/budget", [
                'is_total_budget' => 1,
                'category_id' => '',
                'limit_amount' => 125000,
            ])
            ->assertRedirect();

        $this->assertSame(125000.0, (float) $wallet->fresh()->budget_limit);
        $this->get("/wallets/{$wallet->id}")->assertOk()->assertSee('Anggaran akun');
    }

    public function test_other_users_cannot_change_a_personal_account_budget(): void
    {
        $owner = User::factory()->create();
        $wallet = $owner->wallet()->firstOrFail();
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->post("/wallets/{$wallet->id}/budget", [
                'is_total_budget' => 1,
                'category_id' => '',
                'limit_amount' => 125000,
            ])
            ->assertForbidden();
    }
}