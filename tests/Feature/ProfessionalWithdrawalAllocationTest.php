<?php
namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\WithdrawalRequest;
use App\Services\ProfessionalWithdrawalAllocation;
use App\Services\ProfessionalWithdrawalBalance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProfessionalWithdrawalAllocationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic tests only.');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        Schema::create('doctor', function (Blueprint $t) {
            $t->id(); $t->string('based_on'); $t->string('user_role');
        });
        Schema::create('appointment', function (Blueprint $t) {
            $t->id(); $t->integer('doctor_id'); $t->string('appointment_status');
            $t->integer('payment_status'); $t->string('payment_type'); $t->string('payment_token');
            $t->decimal('doctor_commission', 12, 2);
        });
        Schema::create('settle', function (Blueprint $t) {
            $t->id(); $t->integer('appointment_id'); $t->integer('doctor_id');
            $t->integer('payment'); $t->integer('doctor_status');
        });
        Schema::create('withdrawal_requests', function (Blueprint $t) {
            $t->id(); $t->string('holder_type'); $t->integer('holder_id'); $t->string('status'); $t->decimal('amount',12,2);
            $t->string('payout_account_name'); $t->string('payout_account_number'); $t->string('payout_bank_name');
            $t->string('payment_reference')->nullable(); $t->text('notes')->nullable(); $t->timestamp('paid_at')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_12_04_193500_create_professional_withdrawal_allocations.php'))->up();
        DB::table('doctor')->insert(['id'=>1,'based_on'=>'commission','user_role'=>'doctor']);
        foreach ([1,2] as $id) {
            DB::table('appointment')->insert(['id'=>$id,'doctor_id'=>1,'appointment_status'=>'complete','payment_status'=>1,'payment_type'=>'PAYSTACK','payment_token'=>'synthetic-'.$id,'doctor_commission'=>100]);
            DB::table('settle')->insert(['appointment_id'=>$id,'doctor_id'=>1,'payment'=>1,'doctor_status'=>0]);
        }
        foreach ([1=>40,2=>80] as $id=>$amount) {
            DB::table('withdrawal_requests')->insert(['id'=>$id,'holder_type'=>'doctor','holder_id'=>1,'status'=>'approved','amount'=>$amount,'payout_account_name'=>'Synthetic','payout_account_number'=>'0000000000','payout_bank_name'=>'Test bank']);
        }
    }

    public function test_partial_payouts_allocate_exact_amount_and_do_not_bulk_settle(): void
    {
        $allocation = new ProfessionalWithdrawalAllocation();
        $allocation->record(1,'synthetic-transfer-1',null,99);
        $this->assertSame(4000,(int) DB::table('professional_withdrawal_allocations')->where('withdrawal_id',1)->sum('amount_minor'));
        $allocation->record(2,'synthetic-transfer-2',null,99);
        $this->assertSame(10000,(int) DB::table('professional_withdrawal_allocations')->where('appointment_id',1)->sum('amount_minor'));
        $this->assertSame(2000,(int) DB::table('professional_withdrawal_allocations')->where('appointment_id',2)->sum('amount_minor'));
        $this->assertSame(0,DB::table('settle')->where('doctor_status',1)->count());
        $this->assertSame(80.0,(new ProfessionalWithdrawalBalance())->available(Doctor::findOrFail(1)));
        $this->assertSame(WithdrawalRequest::STATUS_PAID,WithdrawalRequest::findOrFail(2)->status);
        $this->expectException(ValidationException::class);
        $allocation->record(2,'synthetic-transfer-3',null,99);
    }

    public function test_duplicate_external_reference_cannot_pay_second_request(): void
    {
        $allocation = new ProfessionalWithdrawalAllocation();
        $allocation->record(1,'synthetic-reference',null,99);
        try { $allocation->record(2,'SYNTHETIC-REFERENCE',null,99); $this->fail('Duplicate reference accepted'); }
        catch (ValidationException $error) {
            $this->assertSame('approved',WithdrawalRequest::findOrFail(2)->status);
            $this->assertSame(0,DB::table('professional_withdrawal_allocations')->where('withdrawal_id',2)->count());
        }
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }
}
