<?php

namespace Tests\Unit;

use Tests\TestCase;

class WebsiteMutationRouteTest extends TestCase
{
    public function test_sensitive_website_mutations_are_post_only(): void
    {
        foreach (['addBookmark/{doctor_id}', 'delete_account', 'logout_all_doctors', 'logout_all_patients', 'login-as-doctor/{id}', 'login-as-patient/{id}', 'logout-user/{id}', 'course/restore/{id}', 'address_delete/{address_id}', 'remove_single_item/{id}', 'spatie-cache-clear', 'clear-cache', 'delete_appointment/{delete_id}', 'acceptAppointment/{appointment_id}', 'cancelAppointment/{appointment_id}', 'completeAppointment/{appointment_id}', 'addCart', 'withdrawal_requests/{id}/approve'] as $uri) {
            $routes = collect(app('router')->getRoutes()->getRoutes())
                ->filter(fn ($route) => $route->uri() === $uri);
            $this->assertNotEmpty($routes, $uri);
            foreach ($routes as $route) {
                $this->assertContains('POST', $route->methods(), $uri);
                $this->assertNotContains('GET', $route->methods(), $uri);
                $this->assertNotContains('HEAD', $route->methods(), $uri);
                $this->assertContains('web', $route->gatherMiddleware(), $uri);
            }
        }
    }

    public function test_zoom_and_test_notification_logs_do_not_include_credentials_or_upstream_payloads(): void
    {
        $zoom = file_get_contents(base_path('app/Http/Controllers/Doctor/ZoomOAuthController.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(?:info|report)\(\s*\$[^)]*\)/', $zoom);
        foreach (['Zoom meeting creation failed.', 'Zoom OAuth callback failed.', 'Zoom token refresh failed.', 'Zoom meeting email delivery failed.'] as $message) {
            $this->assertStringContainsString("logger()->warning('{$message}');", $zoom);
        }
        $custom = file_get_contents(base_path('app/Http/Controllers/SuperAdmin/CustomController.php'));
        $start = strpos($custom, 'public function sendTestNotification(');
        $end = strpos($custom, 'protected function getAppointmentRangesForDate(', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $notification = substr($custom, $start, $end - $start);
        foreach (['App ID: ', 'Rest API Key: ', 'User Auth Key: ', "info('Failed to send push notification."] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $notification);
        }
        $this->assertStringContainsString("logger()->warning('Test push notification failed.');", $notification);
    }

    public function test_public_patient_landing_and_authorized_patient_index_have_distinct_routes(): void
    {
        $routes = app('router')->getRoutes();
        $landing = $routes->getByName('website.patient');
        $index = $routes->getByName('patient.index');
        $this->assertNotNull($landing);
        $this->assertNotNull($index);
        $this->assertSame('patient', $landing->uri());
        $this->assertSame('admin/patient', $index->uri());
        $this->assertSame('website.patient', $routes->match(\Illuminate\Http\Request::create('/patient', 'GET'))->getName());
        $this->assertSame('patient.index', $routes->match(\Illuminate\Http\Request::create('/admin/patient', 'GET'))->getName());
        $this->assertContains('auth', $index->gatherMiddleware());
        $this->assertStringEndsWith('UserController@index', $index->getActionName());
        $this->assertSame('patient.store', $routes->match(\Illuminate\Http\Request::create('/patient', 'POST'))->getName());
        $this->assertSame('patient.show', $routes->match(\Illuminate\Http\Request::create('/patient/1', 'GET'))->getName());
    }

    public function test_admin_creates_patient_without_shared_password_and_existing_reset_flow_remains_usable(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        \Illuminate\Support\Facades\DB::purge('sqlite');
        $this->assertTrue(app()->environment('testing'));
        $schema = \Illuminate\Support\Facades\Schema::class;
        $schema::create('settings', function ($table) {
            $table->id(); $table->string('language'); $table->string('business_name');
        });
        $schema::create('language', function ($table) {
            $table->id(); $table->string('name'); $table->string('direction');
        });
        foreach ((new \App\Models\Setting)->getFillable() as $field) {
            if (! $schema::hasColumn('settings',$field)) {
                $schema::table('settings',fn($table)=>$table->text($field)->nullable());
            }
        }
        \Illuminate\Support\Facades\DB::table('settings')->insert(['id'=>1,'language'=>'en','business_name'=>'Synthetic Care360']);
        \Illuminate\Support\Facades\DB::table('language')->insert(['id'=>1,'name'=>'en','direction'=>'ltr']);
        $schema::create('users', function ($table) {
            $table->id();
            foreach (['name','email','password','phone','phone_code','image','dob','gender','remember_token'] as $field) {
                $table->string($field)->nullable();
            }
            $table->boolean('verify')->default(false); $table->boolean('status')->default(false); $table->timestamps();
        });
        $schema::create('zoom_oauth', function ($table) { $table->id(); $table->integer('user_id'); $table->timestamps(); });
        $schema::create('password_resets', function ($table) { $table->string('email')->primary(); $table->string('token'); $table->timestamp('created_at')->nullable(); });
        $schema::create('oauth_access_tokens', function ($table) { $table->id(); $table->integer('user_id'); $table->boolean('revoked')->default(false); });
        $schema::create('permissions', function ($table) { $table->id(); $table->string('name'); $table->string('guard_name'); });
        $schema::create('role_has_permissions', function ($table) { $table->integer('role_id'); $table->integer('permission_id'); });
        $schema::create('model_has_permissions', function ($table) { $table->integer('permission_id'); $table->integer('model_id'); $table->string('model_type'); });
        $payload = ['name'=>'Synthetic Patient','email'=>'new-patient@example.test','dob'=>'1990-01-01','gender'=>'male','phone'=>'5551234567','phone_code'=>'+1','password'=>'synthetic-caller-supplied'];
        \Illuminate\Support\Facades\Mail::fake();
        $admin = new class extends \App\Models\User {
            public function hasRole($roles, ?string $guard = null): bool { return $roles === 'super admin'; }
        };
        $admin->forceFill(['id'=>101,'name'=>'Synthetic Admin','status'=>1,'verify'=>1]);
        $response=$this->actingAs($admin, 'web')->post('/patient', $payload);
        $response->assertRedirect(route('patient.index'));
        $patient=\App\Models\User::where('email',$payload['email'])->firstOrFail();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('123456',$patient->password));
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check($payload['password'],$patient->password));
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertStringContainsString('Forgot Password',(string) session('status'));
        $this->postJson('/api/forgot_password',['email'=>$patient->email])->assertOk();
        \Illuminate\Support\Facades\Mail::assertSentCount(1);
        $mail=\Illuminate\Support\Facades\Mail::sent(\App\Mail\SendMail::class)->first();
        $this->assertSame(1,preg_match('~reset-password/([^?]+)\\?email=~',$mail->content,$match));
        $token=rawurldecode($match[1]);
        $this->assertTrue(\Illuminate\Support\Facades\Password::broker()->tokenExists($patient,$token));
        $resetPassword='synthetic-patient-owned-password';
        $this->post('/reset-password',['email'=>$patient->email,'token'=>$token,'password'=>$resetPassword,'password_confirmation'=>$resetPassword])->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($resetPassword,$patient->fresh()->password));
        $this->assertFalse(\Illuminate\Support\Facades\Password::broker()->tokenExists($patient->fresh(),$token));
        $other = new class extends \App\Models\User {
            public function hasRole($roles, ?string $guard = null): bool { return false; }
        };
        $other->forceFill(['id'=>102,'name'=>'Synthetic Unprivileged Account','status'=>1,'verify'=>1]);
        \Illuminate\Support\Facades\Gate::define('patient_add',fn()=>false);
        $this->actingAs($other,'web')->post('/patient',array_merge($payload,['email'=>'not-created@example.test']))->assertForbidden();
        $this->assertFalse(\App\Models\User::where('email','not-created@example.test')->exists());
    }
}
