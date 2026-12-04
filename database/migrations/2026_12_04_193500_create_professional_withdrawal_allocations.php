<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('professional_withdrawal_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('withdrawal_id')->unique();
            $table->char('reference_sha256', 64)->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('recorded_by');
            $table->timestamps();
        });
        Schema::create('professional_withdrawal_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('withdrawal_id');
            $table->unsignedBigInteger('appointment_id')->index();
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
            $table->unique(['withdrawal_id', 'appointment_id'], 'professional_payout_allocation_unique');
        });
    }

    public function down(): void
    {
        if ((Schema::hasTable('professional_withdrawal_payments') && DB::table('professional_withdrawal_payments')->exists())
            || (Schema::hasTable('professional_withdrawal_allocations') && DB::table('professional_withdrawal_allocations')->exists())) {
            throw new RuntimeException('Retain recorded withdrawal payment allocations.');
        }
        Schema::dropIfExists('professional_withdrawal_allocations');
        Schema::dropIfExists('professional_withdrawal_payments');
    }
};
