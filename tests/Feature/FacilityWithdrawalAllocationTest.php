<?php
namespace Tests\Feature;
use App\Services\FacilityWithdrawalAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class FacilityWithdrawalAllocationTest extends TestCase {
    public function test_receipt_backed_facility_earnings_and_partial_allocation(): void {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            (require database_path('migrations/2026_11_08_070000_create_payment_receipt_claims.php'))->up();
            (require database_path('migrations/2026_12_04_193500_create_professional_withdrawal_allocations.php'))->up();
            (require database_path('migrations/2026_12_04_194500_create_facility_withdrawal_allocations.php'))->up();
            Schema::create('pharmacy', function(Blueprint $t){$t->id();$t->integer('status');});
            Schema::create('purchase_medicine',function(Blueprint $t){$t->id();$t->integer('pharmacy_id');$t->integer('user_id');$t->integer('payment_status');$t->string('payment_type');$t->string('payment_token');});
            Schema::create('pharmacy_settle',function(Blueprint $t){$t->id();$t->integer('pharmacy_id');$t->integer('purchase_medicine_id');$t->integer('pharmacy_status');$t->integer('payment');$t->decimal('pharmacy_amount',12,2);});
            Schema::create('withdrawal_requests',function(Blueprint $t){$t->id();$t->string('holder_type');$t->integer('holder_id');$t->string('status');$t->decimal('amount',12,2);$t->string('payout_account_name');$t->string('payout_account_number');$t->string('payout_bank_name');$t->string('payment_reference')->nullable();$t->text('notes')->nullable();$t->timestamp('paid_at')->nullable();$t->timestamps();});
            DB::table('pharmacy')->insert(['id'=>1,'status'=>1]);
            foreach ([1,2] as $id) {
                DB::table('purchase_medicine')->insert(['id'=>$id,'pharmacy_id'=>1,'user_id'=>8,'payment_status'=>1,'payment_type'=>'PAYSTACK','payment_token'=>'synthetic-'.$id]);
                DB::table('pharmacy_settle')->insert(['pharmacy_id'=>1,'purchase_medicine_id'=>$id,'pharmacy_status'=>0,'payment'=>1,'pharmacy_amount'=>100]);
            }
            DB::table('payment_receipt_claims')->insert(['receipt_sha256'=>hash('sha256','synthetic-1'),'gateway'=>'PAYSTACK','user_id'=>8,'product_type'=>'medicine','product_id'=>1]);
            DB::table('withdrawal_requests')->insert(['id'=>1,'holder_type'=>'pharmacy','holder_id'=>1,'status'=>'approved','amount'=>40,'payout_account_name'=>'Synthetic','payout_account_number'=>'0000000000','payout_bank_name'=>'Test']);
            $service = new FacilityWithdrawalAllocation();
            $this->assertSame(60.0,$service->available('pharmacy',1));
            $service->record(1,'synthetic-facility-payment',null,99);
            $this->assertSame(4000,(int) DB::table('facility_withdrawal_allocations')->sum('amount_minor'));
            $this->assertSame(60.0,$service->available('pharmacy',1));
            $this->assertSame(0,DB::table('pharmacy_settle')->where('pharmacy_status',1)->count());
        } finally {DB::disconnect('sqlite');}
    }
    public function test_lab_receipt_backed_earnings_and_partial_allocation(): void {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            (require database_path('migrations/2026_11_08_070000_create_payment_receipt_claims.php'))->up();
            (require database_path('migrations/2026_12_04_193500_create_professional_withdrawal_allocations.php'))->up();
            (require database_path('migrations/2026_12_04_194500_create_facility_withdrawal_allocations.php'))->up();
            Schema::create('lab', function(Blueprint $t){$t->id();$t->integer('status');});
            Schema::create('report',function(Blueprint $t){$t->id();$t->integer('lab_id');$t->integer('user_id');$t->integer('payment_status');$t->string('payment_type');$t->string('payment_token');});
            Schema::create('lab_settle',function(Blueprint $t){$t->id();$t->integer('lab_id');$t->integer('report_id');$t->integer('lab_status');$t->integer('payment');$t->decimal('lab_amount',12,2);});
            Schema::create('withdrawal_requests',function(Blueprint $t){$t->id();$t->string('holder_type');$t->integer('holder_id');$t->string('status');$t->decimal('amount',12,2);$t->string('payout_account_name');$t->string('payout_account_number');$t->string('payout_bank_name');$t->string('payment_reference')->nullable();$t->text('notes')->nullable();$t->timestamp('paid_at')->nullable();$t->timestamps();});
            DB::table('lab')->insert(['id'=>1,'status'=>1]);
            foreach ([1,2] as $id) {
                DB::table('report')->insert(['id'=>$id,'lab_id'=>1,'user_id'=>8,'payment_status'=>1,'payment_type'=>'PAYSTACK','payment_token'=>'synthetic-'.$id]);
                DB::table('lab_settle')->insert(['lab_id'=>1,'report_id'=>$id,'lab_status'=>0,'payment'=>1,'lab_amount'=>100]);
            }
            DB::table('payment_receipt_claims')->insert(['receipt_sha256'=>hash('sha256','synthetic-1'),'gateway'=>'PAYSTACK','user_id'=>8,'product_type'=>'lab','product_id'=>1]);
            DB::table('withdrawal_requests')->insert(['id'=>1,'holder_type'=>'lab','holder_id'=>1,'status'=>'approved','amount'=>40,'payout_account_name'=>'Synthetic','payout_account_number'=>'0000000000','payout_bank_name'=>'Test']);
            $service = new FacilityWithdrawalAllocation();
            $this->assertSame(60.0,$service->available('lab',1));
            $service->record(1,'synthetic-facility-payment',null,99);
            $this->assertSame(4000,(int) DB::table('facility_withdrawal_allocations')->sum('amount_minor'));
            $this->assertSame(60.0,$service->available('lab',1));
            $summary = (new \App\Services\WithdrawalLedgerSummary())->forHolder('lab',1);
            $this->assertSame(40.0,$summary['recorded']);
            $this->assertSame(60.0,$summary['available']);
            $this->assertSame(0,$summary['unreconciled']);
            $this->assertSame(0,DB::table('lab_settle')->where('lab_status',1)->count());
        } finally {DB::disconnect('sqlite');}
    }
}
