<?php

namespace Tests\Feature\Api;

use App\Models\Categories;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceConceptTest extends TestCase
{
    use RefreshDatabase;

    public function test_top_up_endpoint_is_disabled_for_manual_finance_tracking(): void
    {
        $user = User::factory()->create();
        $wallet = $user->wallet()->firstOrFail();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/wallets/top-up', [
                'wallet_id' => $wallet->id,
                'amount' => 100000,
            ])
            ->assertStatus(410)
            ->assertJsonPath('code', 'top_up_disabled');
    }

    public function test_transfer_transactions_are_marked_and_not_counted_as_income_or_expense(): void
    {
        $user = User::factory()->create();
        $fromWallet = $user->wallet()->firstOrFail();
        $fromWallet->update(['balance' => 100000]);
        $toWallet = Wallet::create([
            'name' => 'Bank',
            'type' => 'personal',
            'balance' => 0,
            'user_id' => $user->id,
            'is_active' => true,
        ]);
        Categories::create(['categories' => 'Transfer']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/transactions/transfer', [
                'from_wallet_id' => $fromWallet->id,
                'to_no_wallet' => $toWallet->no_wallet,
                'amount' => 25000,
                'date' => now()->toDateString(),
            ])
            ->assertOk();

        $this->assertSame(2, Transaction::where('transfer_id', '!=', null)->count());
        $this->assertSame(2, Transaction::where('is_transfer', true)->count());
        $this->assertSame(0, Transaction::where('is_transfer', false)->whereIn('type', ['income', 'expense'])->count());
    }
}
