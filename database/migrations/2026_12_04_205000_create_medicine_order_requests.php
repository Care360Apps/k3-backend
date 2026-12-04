<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('medicine_order_requests',function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->uuid('request_key');
            $t->char('payload_sha256',64); $t->unsignedBigInteger('purchase_id')->unique(); $t->timestamps();
            $t->unique(['user_id','request_key']);
        });
    }
    public function down(): void {
        if (Schema::hasTable('medicine_order_requests') && DB::table('medicine_order_requests')->exists()) throw new RuntimeException('Retain medicine order replay ledger.');
        Schema::dropIfExists('medicine_order_requests');
    }
};
