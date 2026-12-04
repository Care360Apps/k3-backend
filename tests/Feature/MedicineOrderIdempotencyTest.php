<?php
namespace Tests\Feature;
use App\Services\MedicineOrderIdempotency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class MedicineOrderIdempotencyTest extends TestCase {
    public function test_key_is_user_scoped_and_rejects_changed_payload(): void {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            (require database_path('migrations/2026_12_04_205000_create_medicine_order_requests.php'))->up();
            $service = new MedicineOrderIdempotency();
            $key='d67163a6-8ec4-4308-b4a7-7355d6d146dd';
            $request=Request::create('/','POST',['pharmacy_id'=>1,'medicines'=>'[{"id":1,"qty":2}]','shipping_at'=>'Pharmacy','payment_type'=>'COD','expected_total'=>'100']);
            $fingerprint=$service->fingerprint($request);
            $this->assertNull($service->lookup(1,$key,$fingerprint));
            DB::transaction(fn()=>$service->remember(1,$key,$fingerprint,42));
            $this->assertSame(42,$service->lookup(1,strtoupper($key),$fingerprint));
            $this->assertNull($service->lookup(2,$key,$fingerprint));
            $request->merge(['expected_total'=>'200']);
            $this->expectException(ValidationException::class);
            $service->lookup(1,$key,$service->fingerprint($request));
        } finally {DB::disconnect('sqlite');}
    }
}
