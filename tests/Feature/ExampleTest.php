<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    use \Tests\Support\SeedsWebLocalization;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.key' => 'base64:'.base64_encode(str_repeat('e', 32))]);
        \Illuminate\Support\Facades\DB::purge('sqlite');
        $this->seedWebLocalization();
        foreach (['banner', 'review', 'blog', 'treatments', 'doctor'] as $table) {
            \Illuminate\Support\Facades\Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $t) use ($table) {
                $t->id();
                $t->boolean('status')->default(1);
                if ($table === 'doctor') {
                    $t->boolean('is_approved');
                    $t->boolean('is_filled');
                    $t->boolean('subscription_status');
                }
            });
        }
        $fields = array_unique(array_merge((new \App\Models\Setting)->getFillable(), ['banner_url', 'popup_target_url']));
        foreach ($fields as $field) {
            if (! \Illuminate\Support\Facades\Schema::hasColumn('settings', $field)) {
                \Illuminate\Support\Facades\Schema::table('settings', fn (\Illuminate\Database\Schema\Blueprint $t) => $t->text($field)->nullable());
            }
        }
        \Illuminate\Support\Facades\DB::table('settings')->where('id', 1)->update(array_merge(array_fill_keys($fields, ''), ['language' => 'en', 'banner_url' => 'https://example.org/', 'popup_target_url' => 'https://example.org/', 'business_name' => 'Synthetic Care360']));
    }

    /**
     * A basic test example.
     *
     * @return void
     */
    public function test_example()
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_public_patient_landing_is_rendered_and_admin_index_requires_authentication(): void
    {
        $this->get('/patient')->assertOk()->assertSee('Care360 Patient');
        $this->get('/admin/patient')->assertRedirect();
    }

    public function test_authorized_admin_can_open_the_patient_index_without_exposing_public_data(): void
    {
        \Illuminate\Support\Facades\Schema::create('users', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
        });
        \Illuminate\Support\Facades\Schema::create('roles', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
        });
        \Illuminate\Support\Facades\Schema::create('permissions', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
        });
        \Illuminate\Support\Facades\Schema::create('role_has_permissions', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->integer('role_id');
            $t->integer('permission_id');
        });
        \Illuminate\Support\Facades\Schema::create('model_has_permissions', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->integer('permission_id');
            $t->integer('model_id');
            $t->string('model_type');
        });
        \Illuminate\Support\Facades\Schema::create('model_has_roles', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->integer('role_id');
            $t->integer('model_id');
            $t->string('model_type');
        });
        \Illuminate\Support\Facades\Schema::table('language', function (\Illuminate\Database\Schema\Blueprint $t) {
            $t->boolean('status')->default(false);
        });
        $admin = new class extends \App\Models\User {
            public function hasRole($roles, ?string $guard = null): bool
            {
                return $roles === 'super admin';
            }
        };
        $admin->forceFill(['id' => 101, 'name' => 'Synthetic Admin', 'verify' => 1, 'status' => 1, 'image' => 'defaultUser.png']);
        $this->actingAs($admin, 'web')->get('/admin/patient')->assertOk()->assertViewIs('superAdmin.patient.patient');
    }
}
