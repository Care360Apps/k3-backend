<?php
namespace Tests\Feature;
use App\Services\MedicineCheckoutStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
class MedicineCheckoutStatusTest extends TestCase
{
    public function test_recovery_is_read_only_and_checks_owner_amount_and_gateway_state(): void
    {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','services.paystack.secret'=>'synthetic-key']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            (require database_path('migrations/2026_12_04_205000_create_medicine_order_requests.php'))->up();
            (require database_path('migrations/2026_11_08_070000_create_payment_receipt_claims.php'))->up();
            Schema::create('settings',function(Blueprint $t){$t->id();$t->string('currency_code');});
            DB::table('settings')->insert(['currency_code'=>'NGN']);
            foreach (['purchase_medicine','appointment','report','doctor_subscription'] as $name) {
                Schema::create($name,function(Blueprint $t){$t->id();$t->integer('user_id')->nullable();$t->string('payment_token')->nullable();$t->string('payment_type')->nullable();$t->decimal('amount',12,2)->nullable();$t->decimal('delivery_charge',12,2)->nullable();});
            }
            $service=new MedicineCheckoutStatus();
            $request=['order_request_id'=>'d67163a6-8ec4-4308-b4a7-7355d6d146dd','expected_total'=>'100.00','payment_type'=>'PAYSTACK','payment_token'=>'synthetic-reference'];
            $state='success'; $owner='7'; $amount=10000;
            Http::fake(['https://api.paystack.co/transaction/verify/*'=>function() use (&$state,&$owner,&$amount) {
                return Http::response(['status'=>true,'data'=>['reference'=>'synthetic-reference','status'=>$state,'currency'=>'NGN','amount'=>$amount,'metadata'=>['user_id'=>$owner]]]);
            }]);
            $this->assertSame('payment_verified',$service->read(7,$request)['state']);
            $this->assertSame('unknown',$service->read(8,$request)['state']);
            $amount=9999; $this->assertSame('unknown',$service->read(7,$request)['state']);
            $amount=10000;
            foreach (['pending'=>'payment_pending','abandoned'=>'payment_abandoned','failed'=>'payment_failed','reversed'=>'payment_reversed'] as $gateway=>$expected) {
                $state=$gateway; $this->assertSame($expected,$service->read(7,$request)['state']);
            }
            $this->assertSame(0,DB::table('purchase_medicine')->count());
            $this->assertSame(0,DB::table('payment_receipt_claims')->count());
            DB::table('purchase_medicine')->insert(['id'=>42,'user_id'=>7,'payment_type'=>'PAYSTACK','payment_token'=>'synthetic-reference','amount'=>90,'delivery_charge'=>10]);
            DB::table('medicine_order_requests')->insert(['user_id'=>7,'request_key'=>$request['order_request_id'],'payload_sha256'=>str_repeat('a',64),'purchase_id'=>42]);
            $this->assertSame(['state'=>'order_confirmed','order_id'=>42],$service->read(7,$request));
            $this->assertSame('unknown',$service->read(7,array_replace($request,['expected_total'=>'101']))['state']);
            Http::assertSent(fn($r)=>$r->method()==='GET');
        } finally { DB::disconnect('sqlite'); }
    }
}
