<?php
namespace Tests\Feature;
use App\Services\WebMedicineAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;
class WebMedicineAttemptTest extends TestCase
{
    public function test_pending_payload_is_encrypted_owner_scoped_and_cannot_be_forgotten_before_confirmation(): void
    {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            (require database_path('migrations/2026_12_04_205000_create_medicine_order_requests.php'))->up();
            (require database_path('migrations/2026_12_05_060000_create_medicine_web_attempts.php'))->up();
            $service=new WebMedicineAttempt();
            $payload=['order_request_id'=>'d67163a6-8ec4-4308-b4a7-7355d6d146dd','medicines'=>'synthetic-cart','payment_token'=>'synthetic-reference'];
            $service->remember(7,$payload);
            $this->assertSame($payload,$service->read(7));
            $this->assertNull($service->read(8));
            $this->assertStringNotContainsString('synthetic-cart',DB::table('medicine_web_attempts')->value('encrypted_payload'));
            try { $service->forgetConfirmed(7,$payload['order_request_id'],42); $this->fail('Unconfirmed attempt removed'); }
            catch (\RuntimeException $error) { $this->assertSame($payload,$service->read(7)); }
            DB::table('medicine_order_requests')->insert(['user_id'=>7,'request_key'=>$payload['order_request_id'],'payload_sha256'=>str_repeat('a',64),'purchase_id'=>42]);
            $service->forgetConfirmed(7,$payload['order_request_id'],42);
            $this->assertNull($service->read(7));
        } finally { DB::disconnect('sqlite'); }
    }
}
