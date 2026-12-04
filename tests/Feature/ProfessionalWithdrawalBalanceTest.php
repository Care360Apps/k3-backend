<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Services\ProfessionalWithdrawalBalance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProfessionalWithdrawalBalanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic tests only.');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        Schema::create('appointment', function (Blueprint $t) {
            $t->id(); $t->integer('doctor_id'); $t->string('appointment_status');
            $t->integer('payment_status'); $t->string('payment_type'); $t->string('payment_token')->nullable();
            $t->decimal('doctor_commission', 12, 2);
        });
        Schema::create('settle', function (Blueprint $t) {
            $t->id(); $t->integer('appointment_id'); $t->integer('doctor_id');
            $t->integer('payment'); $t->integer('doctor_status');
        });
        Schema::create('withdrawal_requests', function (Blueprint $t) {
            $t->id(); $t->string('holder_type'); $t->integer('holder_id'); $t->string('status'); $t->decimal('amount', 12, 2);
        });
    }

    public function test_only_completed_paid_appointments_count_once_and_pending_reservations_reduce_balance(): void
    {
        $doctor = new Doctor(['based_on'=>'commission','user_role'=>'doctor']);
        $doctor->id = 1;
        foreach ([
            [1,'complete',1,'PAYSTACK','synthetic-reference',100],
            [2,'pending',1,'PAYSTACK','synthetic-pending',500],
            [3,'complete',0,'PAYSTACK','synthetic-unpaid',600],
            [4,'complete',1,'COD','synthetic-cod',700],
            [5,'complete',1,'PAYSTACK',null,800],
        ] as [$id,$status,$paid,$type,$token,$commission]) {
            DB::table('appointment')->insert(['id'=>$id,'doctor_id'=>1,'appointment_status'=>$status,'payment_status'=>$paid,'payment_type'=>$type,'payment_token'=>$token,'doctor_commission'=>$commission]);
            DB::table('settle')->insert(['appointment_id'=>$id,'doctor_id'=>1,'payment'=>1,'doctor_status'=>0]);
        }
        DB::table('settle')->insert(['appointment_id'=>1,'doctor_id'=>1,'payment'=>1,'doctor_status'=>0]);
        DB::table('withdrawal_requests')->insert(['holder_type'=>'doctor','holder_id'=>1,'status'=>'pending','amount'=>25]);
        $balance = new ProfessionalWithdrawalBalance();
        $this->assertSame(75.0, $balance->available($doctor));
        DB::table('withdrawal_requests')->where('holder_id',1)->update(['status'=>'paid']);
        $this->assertNull($balance->available($doctor));
        $doctor->based_on = 'subscription';
        $this->assertNull($balance->available($doctor));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }
}
