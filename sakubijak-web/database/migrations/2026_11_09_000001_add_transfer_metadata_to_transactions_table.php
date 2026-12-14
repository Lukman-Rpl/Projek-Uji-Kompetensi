<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->boolean('is_transfer')->default(false)->after('type');
            $table->uuid('transfer_id')->nullable()->after('is_transfer')->index();
            $table->unsignedBigInteger('related_wallet_id')->nullable()->after('transfer_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['is_transfer', 'transfer_id', 'related_wallet_id']);
        });
    }
};