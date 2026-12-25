<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureApprovedProfessional;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApprovedProfessionalAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing')) {
            $this->markTestSkipped('Professional authorization requires synthetic-only testing.');
        }
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.foreign_key_constraints', false);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->boolean('status')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('doctor', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('user_role')->nullable();
            $table->boolean('is_approved')->default(false);
            $table->boolean('status')->default(false);
        });
        DB::table('users')->insert([
            ['id' => 101, 'name' => 'Approved Doctor', 'email' => 'doc@example.test'],
            ['id' => 102, 'name' => 'Revoked Doctor', 'email' => 'revoked@example.test'],
            ['id' => 103, 'name' => 'Approved Provider', 'email' => 'provider@example.test'],
            ['id' => 104, 'name' => 'Patient', 'email' => 'patient@example.test'],
            ['id' => 105, 'name' => 'Unapproved Provider', 'email' => 'pending@example.test'],
            ['id' => 106, 'name' => 'Legacy Doctor', 'email' => 'legacy@example.test'],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'doctor', 'guard_name' => 'api'],
            ['id' => 2, 'name' => 'provider', 'guard_name' => 'api'],
        ]);
        DB::table('model_has_roles')->insert([
            ['role_id' => 1, 'model_type' => User::class, 'model_id' => 101],
            ['role_id' => 1, 'model_type' => User::class, 'model_id' => 102],
            ['role_id' => 2, 'model_type' => User::class, 'model_id' => 103],
            ['role_id' => 2, 'model_type' => User::class, 'model_id' => 105],
            ['role_id' => 1, 'model_type' => User::class, 'model_id' => 106],
        ]);
        DB::table('doctor')->insert([
            ['id' => 201, 'user_id' => 101, 'user_role' => 'doctor', 'is_approved' => 1, 'status' => 1],
            ['id' => 202, 'user_id' => 102, 'user_role' => 'doctor', 'is_approved' => 0, 'status' => 1],
            ['id' => 203, 'user_id' => 103, 'user_role' => 'provider', 'is_approved' => 1, 'status' => 1],
            ['id' => 205, 'user_id' => 105, 'user_role' => 'provider', 'is_approved' => 0, 'status' => 1],
            ['id' => 206, 'user_id' => 106, 'user_role' => null, 'is_approved' => 1, 'status' => 1],
        ]);
        Route::middleware([EnsureApprovedProfessional::class])->get(
            '/__synthetic_professional_guard',
            fn () => response()->json(['allowed' => true])
        );
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public function test_approved_doctor_and_provider_can_enter_guarded_route(): void
    {
        $this->actingAs(User::findOrFail(101), 'api')
            ->get('/__synthetic_professional_guard')->assertOk();
        $this->actingAs(User::findOrFail(103), 'api')
            ->get('/__synthetic_professional_guard')->assertOk();
        $this->actingAs(User::findOrFail(106), 'api')
            ->get('/__synthetic_professional_guard')->assertOk();
    }

    public function test_revoked_unapproved_and_patient_roles_are_rejected(): void
    {
        foreach ([102, 104, 105] as $userId) {
            $this->actingAs(User::findOrFail($userId), 'api')
                ->get('/__synthetic_professional_guard')->assertForbidden();
        }
        DB::table('doctor')->where('id', 203)->update(['status' => 0]);
        $this->actingAs(User::findOrFail(103), 'api')
            ->get('/__synthetic_professional_guard')->assertForbidden();
    }

    public function test_suspended_professional_user_is_rejected_even_with_existing_auth(): void
    {
        $doctor = User::findOrFail(101);
        $this->actingAs($doctor, 'api')
            ->get('/__synthetic_professional_guard')->assertOk();

        DB::table('users')->where('id', 101)->update(['status' => 0]);
        $this->actingAs(User::findOrFail(101), 'api')
            ->get('/__synthetic_professional_guard')->assertForbidden();

        DB::table('users')->where('id', 103)->update(['status' => 0]);
        $this->actingAs(User::findOrFail(103), 'api')
            ->get('/__synthetic_professional_guard')->assertForbidden();
    }

    public function test_role_mismatch_fails_closed(): void
    {
        DB::table('doctor')->where('id', 203)->update(['user_role' => 'doctor']);
        $this->actingAs(User::findOrFail(103), 'api')
            ->get('/__synthetic_professional_guard')->assertForbidden();
    }

    public function test_doctor_login_saves_device_without_persisting_response_only_approval(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('verify')->default(true);
            $table->string('device_token')->nullable();
        });
        Schema::table('doctor', function (Blueprint $table) {
            $table->boolean('is_filled')->default(true);
            $table->string('based_on')->default('commission');
        });
        $user = new class extends User {
            protected $table = 'users';
            public $timestamps = false;
            public function getMorphClass() { return User::class; }
            public function createToken($name, array $scopes = [])
            {
                return new \Laravel\Passport\PersonalAccessTokenResult('synthetic-access-token', new \Laravel\Passport\Token());
            }
        };
        $user->setRawAttributes((array) DB::table('users')->where('id', 101)->first(), true);
        $user->exists = true;
        \Illuminate\Support\Facades\Auth::shouldReceive('attempt')->once()->andReturn(true);
        \Illuminate\Support\Facades\Auth::shouldReceive('user')->andReturn($user);
        $request = \Illuminate\Http\Request::create('/api/doctor_login', 'POST', [
            'email' => 'doc@example.test', 'password' => 'synthetic-password',
            'device_token' => 'synthetic-device',
        ]);
        $this->app->instance('request', $request);
        $response = (new \App\Http\Controllers\DoctorApiController())->apiDoctorLogin($request);
        $this->assertSame(200, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($payload['success']);
        $this->assertSame('approved', $payload['data']['approval_status']);
        $this->assertSame('synthetic-device', DB::table('users')->where('id', 101)->value('device_token'));
        $this->assertFalse(Schema::hasColumn('users', 'approval_status'));
    }

    public function test_firebase_custom_tokens_remain_rs256_compatible_with_ephemeral_fixture(): void
    {
        // This never uses the real Firebase service account or its credentials.
        $oldStorage = $this->app->storagePath();
        $temp = tempnam(sys_get_temp_dir(), 'care360-firebase-test-');
        $this->assertNotFalse($temp);
        unlink($temp);
        mkdir($temp.'/app', 0700, true);
        $account = $temp.'/app/firebase-service-account.json';
        $this->app->useStoragePath($temp);
        try {
            $missing = new \App\Services\FirebaseTokenService();
            $this->assertFalse($missing->isAvailable());
            $this->assertNull($missing->patientToken(104));

            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $this->assertNotFalse($key);
            $this->assertTrue(openssl_pkey_export($key, $privateKey));
            $publicKey = openssl_pkey_get_details($key)['key'];
            file_put_contents($account, json_encode([
                'client_email' => 'firebase-test@example.test',
                'private_key' => $privateKey,
                'private_key_id' => 'synthetic-key-id',
            ], JSON_THROW_ON_ERROR));
            chmod($account, 0600);
            $service = new \App\Services\FirebaseTokenService();
            $this->assertTrue($service->isAvailable());
            foreach (['patient' => 104, 'doctor' => 101, 'provider' => 103] as $role => $id) {
                $method = $role.'Token';
                $token = $service->{$method}($id);
                $headers = new \stdClass();
                $decoded = \Firebase\JWT\JWT::decode($token, new \Firebase\JWT\Key($publicKey, 'RS256'), $headers);
                $this->assertSame('RS256', $headers->alg);
                $this->assertSame('synthetic-key-id', $headers->kid);
                $this->assertSame($role.'_'.$id, $decoded->uid);
                $this->assertSame($role, $decoded->claims->role);
                $this->assertSame($id, $decoded->claims->app_user_id);
                $this->assertSame('firebase-test@example.test', $decoded->iss);
                $this->assertSame($decoded->iss, $decoded->sub);
                $this->assertSame('https://identitytoolkit.googleapis.com/google.identity.identitytoolkit.v1.IdentityToolkit', $decoded->aud);
                $this->assertSame(3600, $decoded->exp - $decoded->iat);
            }
        } finally {
            $this->app->useStoragePath($oldStorage);
            if (is_file($account)) {
                unlink($account);
            }
            rmdir($temp.'/app');
            rmdir($temp);
        }
    }

    public function test_passport_real_ephemeral_token_authentication_and_revocation_on_sqlite(): void
    {
        // The setUp guard uses a disposable in-memory database; these are only Passport tables.
        foreach (glob(base_path('vendor/laravel/passport/database/migrations/*.php')) as $migration) {
            (require $migration)->up();
        }
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $this->assertTrue(openssl_pkey_export($key, $privateKey));
        config()->set('passport.private_key', $privateKey);
        config()->set('passport.public_key', openssl_pkey_get_details($key)['key']);
        config()->set('passport.personal_access_client.id', null);
        config()->set('passport.personal_access_client.secret', null);
        app(\Laravel\Passport\ClientRepository::class)->createPersonalAccessClient(
            null, 'Care360 synthetic compatibility client', 'http://127.0.0.1'
        );

        $issued = User::findOrFail(101)->createToken('Care360 synthetic compatibility test');
        $this->assertNotEmpty($issued->accessToken);
        $this->assertSame(101, (int) $issued->token->user_id);
        $this->withHeader('Authorization', 'Bearer '.$issued->accessToken)
            ->getJson('/__synthetic_professional_guard')->assertOk();

        app(\Laravel\Passport\TokenRepository::class)->revokeAccessToken($issued->token->id);
        auth()->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$issued->accessToken)
            ->getJson('/__synthetic_professional_guard')->assertUnauthorized();
    }
}
