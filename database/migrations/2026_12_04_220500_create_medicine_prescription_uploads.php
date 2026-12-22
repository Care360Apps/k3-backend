<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('medicine_prescription_uploads',function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('pharmacy_id');
            $t->uuid('request_key'); $t->string('filename')->unique(); $t->char('content_sha256',64);
            $t->unsignedBigInteger('purchase_id')->nullable()->unique(); $t->timestamps();
            $t->unique(['user_id','request_key']);
        });
    }
    public function down(): void {
        if (Schema::hasTable('medicine_prescription_uploads') && DB::table('medicine_prescription_uploads')->exists()) throw new RuntimeException('Retain medical attachment records.');
        Schema::dropIfExists('medicine_prescription_uploads');
    }
};
