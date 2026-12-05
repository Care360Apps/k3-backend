<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('medicine_web_attempts',function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id')->unique();
            $t->uuid('request_key')->unique(); $t->longText('encrypted_payload'); $t->timestamps();
        });
    }
    public function down(): void {
        if (Schema::hasTable('medicine_web_attempts') && DB::table('medicine_web_attempts')->exists()) throw new RuntimeException('Retain pending medicine checkout attempts.');
        Schema::dropIfExists('medicine_web_attempts');
    }
};
