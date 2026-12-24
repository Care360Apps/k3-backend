<?php

namespace Tests\Feature;

use App\Mail\SendMail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingNotificationFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing')) {
            $this->markTestSkipped('Synthetic tests only.');
        }
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'mail.default' => 'array']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('STR_TO_DATE',fn($value,$format)=>$value,2);
        config(['app.timezone'=>'UTC']);
        Mail::fake();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email'); $t->boolean('status')->default(true);
            $t->string('device_token')->nullable(); $t->string('channel_name')->nullable(); $t->text('agora_token')->nullable(); $t->timestamps();
        });
        Schema::create('roles',function(Blueprint $t){ $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps(); });
        Schema::create('model_has_roles',function(Blueprint $t){ $t->integer('role_id'); $t->string('model_type'); $t->integer('model_id'); });
        Schema::create('doctor', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->string('name'); $t->boolean('status'); $t->boolean('is_approved');
            $t->string('image')->nullable(); $t->integer('treatment_id')->nullable();
            $t->string('user_role'); $t->boolean('offers_video_call'); $t->string('timeslot'); $t->decimal('appointment_fees', 12, 2);
        });
        Schema::create('appointment', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->integer('doctor_id');
            foreach (['appointment_id','appointment_for','patient_name','patient_address','phone_no','date','time','end_time','visit_type','appointment_status','is_from','payment_type','illness_information','drug_effect'] as $field) {
                $t->string($field);
            }
            $t->integer('age'); $t->integer('duration_minutes'); $t->decimal('amount',12,2);
            $t->boolean('payment_status'); $t->string('payment_token')->nullable(); $t->timestamps();
            $t->integer('hospital_id')->nullable(); $t->string('cancel_reason')->nullable(); $t->string('cancel_by')->nullable();
            $t->string('scheduled_notification_id_doctor')->nullable(); $t->string('scheduled_notification_id_patient')->nullable();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('business_name'); $t->integer('auto_cancel')->default(60);
            foreach (['patient_app_id','patient_api_key','patient_auth_key','doctor_app_id','doctor_api_key','doctor_auth_key','agora_app_id','agora_app_certificate'] as $field) $t->string($field)->nullable();
            foreach (['doctor_mail','patient_mail','doctor_notification','patient_notification'] as $field) {
                $t->boolean($field)->default(false);
            }
        });
        Schema::create('notification_template', function (Blueprint $t) {
            $t->id(); $t->string('title'); $t->string('subject'); $t->text('msg_content'); $t->text('mail_content');
        });
        Schema::create('notification', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->integer('doctor_id'); $t->string('user_type'); $t->string('title'); $t->text('message'); $t->timestamps();
        });
        Schema::create('prescription',fn(Blueprint $t)=>$t->integer('appointment_id'));
        Schema::create('review',function(Blueprint $t){ $t->integer('appointment_id'); $t->integer('doctor_id'); });
        DB::table('users')->insert([
            ['id'=>101,'name'=>'Synthetic Patient','email'=>'patient@example.test'],
            ['id'=>102,'name'=>'Synthetic Doctor','email'=>'doctor@example.test'],
        ]);
        DB::table('roles')->insert(['id'=>1,'name'=>'doctor','guard_name'=>'web']);
        DB::table('model_has_roles')->insert(['role_id'=>1,'model_type'=>User::class,'model_id'=>102]);
        DB::table('doctor')->insert(['id'=>201,'user_id'=>102,'name'=>'Synthetic Doctor','status'=>1,'is_approved'=>1,'user_role'=>'doctor','offers_video_call'=>1,'timeslot'=>'30','appointment_fees'=>0]);
        DB::table('settings')->insert(['business_name'=>'Care360','doctor_mail'=>1,'patient_mail'=>1]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function book(): string
    {
        $date = now()->addDay()->toDateString();
        $response = $this->actingAs(User::findOrFail(101),'api')->postJson('/api/book_appointment', [
            'appointment_for'=>'self','patient_name'=>'Synthetic Patient','age'=>30,'patient_address'=>'Synthetic address',
            'phone_no'=>'1234567890','date'=>$date,'time'=>'10:00 am','doctor_id'=>201,'visit_type'=>'video_call',
            'duration_minutes'=>30,'payment_type'=>'COD',
        ])->assertOk()->assertJsonPath('success',true);
        $id = $response->json('data');
        $this->assertDatabaseCount('appointment',1);
        $this->assertDatabaseHas('appointment',['appointment_id'=>$id,'user_id'=>101,'doctor_id'=>201,'appointment_status'=>'pending','payment_status'=>0]);
        $this->assertDatabaseCount('notification',2);
        return $id;
    }

    public function test_booking_returns_success_with_no_templates_after_persisting(): void
    {
        $this->assertDatabaseCount('notification_template',0);
        $id = $this->book();
        $date = now()->addDay()->toDateString();
        $this->assertDatabaseHas('notification',['user_type'=>'doctor','message'=>"Appointment {$id} requested for {$date}."]);
        $this->assertDatabaseHas('notification',['user_type'=>'user','message'=>"Your appointment request {$id} for {$date} at 10:00 am has been received."]);
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('doctor@example.test') && $mail->subject==='Care360 appointment request' && $mail->content==="<p>Appointment {$id} has been requested for {$date}. Open Care360 to review it.</p>");
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('patient@example.test') && $mail->subject==='Care360 appointment request received' && $mail->content==="<p>Your appointment request {$id} for {$date} at 10:00 am has been received. Open Care360 to check its status.</p>");
        Mail::assertSentCount(2);
    }

    public function test_existing_templates_and_placeholders_remain_unchanged(): void
    {
        DB::table('notification_template')->insert([
            ['title'=>'doctor book appointment','subject'=>'Custom doctor','msg_content'=>'Doctor {{appointment_id}}','mail_content'=>'Doctor email {{appointment_id}}'],
            ['title'=>'create appointment','subject'=>'Custom patient','msg_content'=>'Patient {{appointment_id}}','mail_content'=>'Patient email {{appointment_id}}'],
        ]);
        $id = $this->book();
        $this->assertDatabaseHas('notification',['user_type'=>'doctor','message'=>"Doctor {$id}"]);
        $this->assertDatabaseHas('notification',['user_type'=>'user','message'=>"Patient {$id}"]);
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('doctor@example.test') && $mail->subject==='Custom doctor' && $mail->content==="Doctor email {$id}");
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('patient@example.test') && $mail->subject==='Custom patient' && $mail->content==="Patient email {$id}");
        Mail::assertSentCount(2);
    }

    private function requestSlot(string $time)
    {
        return $this->postJson('/api/book_appointment', [
            'appointment_for'=>'self','patient_name'=>'Synthetic Patient','age'=>30,'patient_address'=>'Synthetic address',
            'phone_no'=>'1234567890','date'=>now()->addDay()->toDateString(),'time'=>$time,'doctor_id'=>201,
            'visit_type'=>'video_call','duration_minutes'=>30,'payment_type'=>'COD',
        ]);
    }

    public function test_repeated_and_overlapping_slot_are_rejected_but_adjacent_slot_is_allowed(): void
    {
        $this->book();
        $this->requestSlot('10:00 am')->assertUnprocessable()->assertJsonPath('success',false);
        $this->requestSlot('10:15 am')->assertUnprocessable()->assertJsonPath('success',false);
        $this->assertDatabaseCount('appointment',1);
        $this->assertDatabaseCount('notification',2);
        $this->requestSlot('10:30 am')->assertOk()->assertJsonPath('success',true);
        $this->assertDatabaseCount('appointment',2);
        $this->assertDatabaseCount('notification',4);
        Mail::assertSentCount(4);
    }

    public function test_cancellation_requires_a_reason_and_does_not_change_existing_booking(): void
    {
        $id = $this->book();
        $rowId = DB::table('appointment')->where('appointment_id',$id)->value('id');
        $this->postJson('/api/cancel_appointment',['appointment_id'=>$rowId])->assertUnprocessable()->assertJsonValidationErrors(['cancel_reason']);
        $this->postJson('/api/cancel_appointment',['appointment_id'=>$rowId,'cancel_reason'=>''])->assertUnprocessable()->assertJsonValidationErrors(['cancel_reason']);
        $this->assertDatabaseHas('appointment',['id'=>$rowId,'appointment_status'=>'pending']);
        $this->assertDatabaseCount('notification',2);
        Mail::assertSentCount(2);
    }

    public function test_appointment_list_works_without_legacy_timezone_after_booking(): void
    {
        $this->assertNull(env('timezone'));
        $id = $this->book();
        $this->getJson('/api/appointments')->assertOk()->assertJsonPath('success',true)
            ->assertJsonPath('data.pending_appointment.0.appointment_id',$id)
            ->assertJsonCount(0,'data.upcoming_appointment');
    }

    public function test_valid_cancellation_without_status_template_returns_success_and_notifies_doctor(): void
    {
        $id = $this->book();
        $rowId = DB::table('appointment')->where('appointment_id',$id)->value('id');
        $this->postJson('/api/cancel_appointment',['appointment_id'=>$rowId,'cancel_reason'=>'Synthetic reason'])
            ->assertOk()->assertJsonPath('success',true);
        $this->assertDatabaseHas('appointment',['id'=>$rowId,'appointment_status'=>'cancel','cancel_reason'=>'Synthetic reason','cancel_by'=>'user']);
        $this->assertDatabaseHas('notification',['user_type'=>'doctor','title'=>'status change','message'=>"Appointment {$id} status: canceled."]);
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('doctor@example.test') && $mail->subject==='Care360 appointment status update' && $mail->content==="<p>Appointment {$id} status: canceled. Open Care360 to review it.</p>");
        Mail::assertSentCount(3);
    }

    public function test_valid_cancellation_retains_configured_status_template(): void
    {
        DB::table('notification_template')->insert(['title'=>'status change','subject'=>'Custom status','msg_content'=>'Custom {{appointment_id}}: {{status}}','mail_content'=>'Custom mail {{appointment_id}}: {{status}}']);
        $id = $this->book();
        $rowId = DB::table('appointment')->where('appointment_id',$id)->value('id');
        $this->postJson('/api/cancel_appointment',['appointment_id'=>$rowId,'cancel_reason'=>'Synthetic reason'])
            ->assertOk()->assertJsonPath('success',true);
        $this->assertDatabaseHas('appointment',['id'=>$rowId,'appointment_status'=>'cancel']);
        $this->assertDatabaseHas('notification',['user_type'=>'doctor','title'=>'status change','message'=>"Custom {$id}: canceled"]);
        Mail::assertSent(SendMail::class,fn($mail)=>$mail->hasTo('doctor@example.test') && $mail->subject==='Custom status' && $mail->content==="Custom mail {$id}: canceled");
        Mail::assertSentCount(3);
    }

    public function test_cancelled_slot_is_available_for_rebooking(): void
    {
        $id = $this->book();
        $rowId = DB::table('appointment')->where('appointment_id',$id)->value('id');
        $this->postJson('/api/cancel_appointment',['appointment_id'=>$rowId,'cancel_reason'=>'Synthetic reason'])->assertOk();
        $this->requestSlot('10:00 am')->assertOk()->assertJsonPath('success',true);
        $this->assertSame(1,DB::table('appointment')->where('appointment_status','pending')->count());
        $this->requestSlot('10:00 am')->assertUnprocessable();
        $this->assertDatabaseCount('appointment',2);
    }

    public function test_legacy_token_routes_use_epoch_time_without_legacy_timezone(): void
    {
        $this->assertNull(env('timezone'));
        Http::preventStrayRequests();
        DB::table('settings')->update(['agora_app_id'=>bin2hex(random_bytes(16)),'agora_app_certificate'=>bin2hex(random_bytes(16))]);
        $this->actingAs(User::findOrFail(101),'api')->postJson('/api/generateAgoraToken',['to_id'=>201])->assertForbidden();
        $this->actingAs(User::findOrFail(102),'api')->postJson('/api/generateDoctorAgoraToken',['to_id'=>101])->assertForbidden();
        $this->book();
        $before = time();
        $patient = $this->postJson('/api/generateAgoraToken',['to_id'=>201])->assertOk()->assertJsonPath('success',true);
        $this->assertNotEmpty($patient->json('data.agora_token'));
        $this->assertGreaterThanOrEqual($before + \App\Services\AgoraSessionPolicy::TOKEN_TTL_SECONDS,$patient->json('data.expires_at'));
        $this->assertLessThanOrEqual(time() + \App\Services\AgoraSessionPolicy::TOKEN_TTL_SECONDS,$patient->json('data.expires_at'));
        $before = time();
        $doctor = $this->actingAs(User::findOrFail(102),'api')->postJson('/api/generateDoctorAgoraToken',['to_id'=>101])->assertOk()->assertJsonPath('success',true);
        $this->assertNotEmpty($doctor->json('data.agora_token'));
        $this->assertGreaterThanOrEqual($before + \App\Services\AgoraSessionPolicy::TOKEN_TTL_SECONDS,$doctor->json('data.expires_at'));
        $this->assertLessThanOrEqual(time() + \App\Services\AgoraSessionPolicy::TOKEN_TTL_SECONDS,$doctor->json('data.expires_at'));
        Http::assertNothingSent();
    }
}
