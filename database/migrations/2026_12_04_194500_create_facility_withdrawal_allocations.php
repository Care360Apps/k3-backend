<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('facility_withdrawal_allocations', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('withdrawal_id'); $t->string('holder_type',24);
            $t->unsignedBigInteger('source_id'); $t->unsignedBigInteger('amount_minor'); $t->timestamps();
            $t->unique(['withdrawal_id','holder_type','source_id'],'facility_withdrawal_unique');
            $t->index(['holder_type','source_id']);
        });
    }
    public function down(): void {
        if (Schema::hasTable('facility_withdrawal_allocations') && DB::table('facility_withdrawal_allocations')->exists()) throw new RuntimeException('Retain facility payout allocations.');
        Schema::dropIfExists('facility_withdrawal_allocations');
    }
};
