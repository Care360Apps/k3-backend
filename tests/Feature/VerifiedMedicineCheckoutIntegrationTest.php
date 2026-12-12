<?php
namespace Tests\Feature;

use App\Http\Controllers\UserApiController;
use App\Http\Controllers\Website\MedicineCheckoutController;
use App\Models\Pharmacy;
use App\Models\User;
use App\Services\WebMedicineAttempt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VerifiedMedicineCheckoutIntegrationTest extends TestCase
{
    private const KEY='d67163a6-8ec4-4308-b4a7-7355d6d146dd';

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'payment_security.verified_web_medicine_checkout'=>true,'payment_security.atomic_receipt_claims'=>true,
            'services.paystack.secret'=>'synthetic-key','app.url'=>'https://care360.example.test']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        foreach (['2026_12_04_205000_create_medicine_order_requests.php','2026_11_08_070000_create_payment_receipt_claims.php',
            '2026_12_05_060000_create_medicine_web_attempts.php'] as $migration) (require database_path('migrations/'.$migration))->up();
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('email');$t->integer('status');});
        DB::table('users')->insert([['id'=>7,'email'=>'synthetic@example.test','status'=>1],['id'=>8,'email'=>'other@example.test','status'=>1]]);
        Schema::create('settings',function(Blueprint $t){$t->id();$t->string('currency_code');$t->integer('cod');$t->integer('paystack');});
        DB::table('settings')->insert(['currency_code'=>'NGN','cod'=>1,'paystack'=>1]);
        Schema::create('pharmacy',function(Blueprint $t){$t->id();$t->integer('status');$t->integer('is_shipping');$t->decimal('commission_amount',5,2);});
        DB::table('pharmacy')->insert(['id'=>1,'status'=>1,'is_shipping'=>0,'commission_amount'=>15]);
        Schema::create('medicine',function(Blueprint $t){$t->id();$t->string('name');$t->integer('pharmacy_id');$t->integer('status');$t->integer('total_stock');$t->integer('use_stock');$t->integer('prescription_required');$t->decimal('price_pr_strip',12,2);$t->timestamps();});
        DB::table('medicine')->insert(['id'=>1,'name'=>'Synthetic product','pharmacy_id'=>1,'status'=>1,'total_stock'=>10,'use_stock'=>0,'prescription_required'=>0,'price_pr_strip'=>50]);
        Schema::create('purchase_medicine',function(Blueprint $t){$t->id();$t->string('medicine_id');$t->integer('user_id');$t->integer('pharmacy_id');$t->string('payment_type');$t->string('payment_token')->nullable();$t->integer('payment_status');$t->string('pdf')->nullable();$t->string('shipping_at');$t->integer('address_id')->nullable();foreach(['amount','delivery_charge','admin_commission','pharmacy_commission'] as $c)$t->decimal($c,12,2);$t->timestamps();});
        Schema::create('medicine_child',function(Blueprint $t){$t->id();$t->integer('purchase_medicine_id');$t->integer('medicine_id');$t->integer('qty');$t->decimal('price',12,2);$t->timestamps();});
        Schema::create('pharmacy_settle',function(Blueprint $t){$t->id();$t->integer('purchase_medicine_id');$t->integer('pharmacy_id');$t->decimal('pharmacy_amount',12,2);$t->decimal('admin_amount',12,2);$t->integer('payment');$t->integer('pharmacy_status');$t->timestamps();});
        foreach (['appointment','report','doctor_subscription'] as $name) Schema::create($name,function(Blueprint $t){$t->id();$t->string('payment_token')->nullable();});
        Http::preventStrayRequests();
    }

    private function payload(string $method='COD'): array
    {
        return ['order_request_id'=>self::KEY,'pharmacy_id'=>1,'medicines'=>'[{"id":1,"qty":2}]','shipping_at'=>'Pharmacy','address_id'=>null,'expected_total'=>'100.00','payment_type'=>$method];
    }

    private function webRequest(array $data=[],int $user=7): Request
    {
        $this->actingAs(User::findOrFail($user),'web');
        $request=Request::create('/medicine-checkout/start','POST',$data);
        $request->setUserResolver(fn()=>User::findOrFail($user));
        $session=app('session.store');$session->start();
        $request->setLaravelSession($session);
        return $request;
    }

    public function test_patient_http_checkout_quotes_confirms_and_recovers_without_a_gateway(): void
    {
        Http::fake();
        $this->postJson('/api/medicine_quote', $this->payload())->assertUnauthorized();

        $this->actingAs(User::findOrFail(7), 'api');
        $quote = $this->postJson('/api/medicine_quote', $this->payload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.checkout_ready', true)
            ->assertJsonPath('data.requires_prescription', false)
            ->assertJsonPath('data.shipping_at', 'Pharmacy')
            ->assertJsonPath('data.currency', 'NGN');
        $this->assertSame(100.0, (float) $quote->json('data.total'));
        $this->assertStringContainsString('no-store', $quote->headers->get('Cache-Control'));
        $this->assertSame(0, DB::table('purchase_medicine')->count());

        $this->postJson('/api/medicine_checkout_status', $this->payload())
            ->assertOk()->assertJsonPath('data.state', 'cod_unconfirmed');

        $orderId = $this->postJson('/api/book_medicine', $this->payload())
            ->assertOk()->assertJsonPath('success', true)->json('order_id');
        $this->assertIsInt($orderId);
        $this->assertGreaterThan(0, $orderId);
        $recovery = $this->postJson('/api/medicine_checkout_status', $this->payload())
            ->assertOk()
            ->assertJsonPath('data.state', 'order_confirmed')
            ->assertJsonPath('data.order_id', $orderId);
        $this->assertStringContainsString('no-store', $recovery->headers->get('Cache-Control'));

        $this->postJson('/api/book_medicine', $this->payload())
            ->assertOk()->assertJsonPath('order_id', $orderId)->assertJsonPath('replayed', true);
        $this->assertSame(1, DB::table('purchase_medicine')->count());
        $this->assertSame(2, (int) DB::table('medicine')->value('use_stock'));
        Http::assertNothingSent();
    }

    public function test_shared_order_replay_reserves_stock_only_once(): void
    {
        $this->actingAs(User::findOrFail(7),'api');
        $controller=new UserApiController();
        $first=$controller->apiBookMedicine(Request::create('/book_medicine','POST',$this->payload()))->getOriginalContent();
        $second=$controller->apiBookMedicine(Request::create('/book_medicine','POST',$this->payload()))->getOriginalContent();
        $this->assertTrue($first['success']);
        $this->assertSame($first['order_id'],$second['order_id']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(2,(int) DB::table('medicine')->value('use_stock'));
        $this->assertSame(1,DB::table('purchase_medicine')->count());
        $this->assertSame(1,DB::table('pharmacy_settle')->count());
        $this->assertSame(0,DB::table('payment_receipt_claims')->count());
        $this->expectException(ValidationException::class);
        $controller->apiBookMedicine(Request::create('/book_medicine','POST',array_replace($this->payload(),['expected_total'=>'101.00'])));
    }

    public function test_website_persists_reference_before_hosted_payment_and_retries_shared_confirmation(): void
    {
        $request=$this->webRequest(['order_request_id'=>self::KEY,'payment_type'=>'PAYSTACK']);
        $quote=array_merge($this->payload('PAYSTACK'),['user_id'=>7,'currency'=>'NGN','created_at'=>now()->timestamp]);
        $request->session()->put(['verified_medicine_quote'=>$quote,'pharmacy'=>Pharmacy::findOrFail(1),'cart'=>[['id'=>1,'qty'=>2]]]);
        $ref='c360-medicine-'.self::KEY;
        Http::fake([
            'https://api.paystack.co/transaction/initialize'=>function($r) use ($ref) {
                $this->assertSame($ref,(new WebMedicineAttempt())->read(7)['payment_token']);
                $this->assertSame(10000,$r['amount']);
                $this->assertSame('7',$r['metadata']['user_id']);
                return Http::response(['status'=>true,'data'=>['reference'=>$ref,'authorization_url'=>'https://checkout.paystack.com/synthetic']]);
            },
            'https://api.paystack.co/transaction/verify/*'=>Http::response(['status'=>true,'data'=>['reference'=>$ref,'status'=>'success','currency'=>'NGN','amount'=>10000,'metadata'=>['user_id'=>'7','purpose'=>'medicine_order']]]),
        ]);
        $controller=new MedicineCheckoutController();
        $response=$controller->start($request);
        $this->assertSame('https://checkout.paystack.com/synthetic',$response->getTargetUrl());
        $this->assertSame(0,DB::table('purchase_medicine')->count());
        $this->assertNull((new WebMedicineAttempt())->read(8));
        $controller->confirm($request);
        $this->assertSame(1,DB::table('purchase_medicine')->count());
        $this->assertSame(1,DB::table('payment_receipt_claims')->count());
        $this->assertSame(2,(int) DB::table('medicine')->value('use_stock'));
        $this->assertNull((new WebMedicineAttempt())->read(7));
        $controller->confirm($request);
        $this->assertSame(1,DB::table('purchase_medicine')->count());
        Http::assertSentCount(3);
    }

    public function test_changed_quote_and_required_prescription_block_before_gateway_initialization(): void
    {
        Http::fake();
        $request=$this->webRequest(['order_request_id'=>self::KEY,'payment_type'=>'PAYSTACK']);
        $request->session()->put(['verified_medicine_quote'=>array_merge($this->payload('PAYSTACK'),['user_id'=>7,'currency'=>'NGN','created_at'=>now()->timestamp]),'pharmacy'=>Pharmacy::findOrFail(1),'cart'=>[['id'=>1,'qty'=>2]]]);
        $controller=new MedicineCheckoutController();
        DB::table('medicine')->update(['price_pr_strip'=>60]);
        $controller->start($request);
        $this->assertNull((new WebMedicineAttempt())->read(7));
        DB::table('medicine')->update(['price_pr_strip'=>50,'prescription_required'=>1]);
        try {
            $controller->start($request);
            $this->fail('Missing prescription was accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pdf',$e->errors());
        }
        Http::assertNothingSent();
        $this->assertSame(0,DB::table('purchase_medicine')->count());
        $this->assertSame(0,(int) DB::table('medicine')->value('use_stock'));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }
}
