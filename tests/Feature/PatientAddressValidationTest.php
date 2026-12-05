<?php
namespace Tests\Feature;
use App\Models\User;
use App\Http\Controllers\UserApiController;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PatientAddressValidationTest extends TestCase
{
    public function test_address_coordinates_are_finite_bounded_and_owner_scoped(): void
    {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        try {
            Schema::create('user_address',function(Blueprint $t) {
                $t->id();$t->integer('user_id');$t->string('address',1000);
                $t->string('label')->nullable();$t->decimal('lat',12,7);$t->decimal('lang',12,7);$t->timestamps();
            });
            $user=new User();$user->id=7;
            $this->actingAs($user,'api');
            $controller=new UserApiController();
            $base=['address'=>'Synthetic address','label'=>'Home','user_id'=>8];
            foreach ([[91,7],[9,181],[0,0],['NaN',7],[9,'Infinity'],['not numeric',7]] as [$lat,$lng]) {
                try {
                    $controller->apiAddAddress(Request::create('/api/add_address','POST',$base+['lat'=>$lat,'lang'=>$lng]));
                    $this->fail('Invalid coordinates accepted');
                } catch (ValidationException $e) {
                    $this->assertSame(0,DB::table('user_address')->count());
                }
            }
            foreach ([[0,9],[9,0],[9.06,7.49]] as [$lat,$lng]) {
                $response=$controller->apiAddAddress(Request::create('/api/add_address','POST',$base+['lat'=>$lat,'lang'=>$lng]));
                $this->assertTrue($response->getOriginalContent()['success']);
            }
            $this->assertSame(3,DB::table('user_address')->where('user_id',7)->count());
            $this->assertSame(0,DB::table('user_address')->where('user_id',8)->count());
        } finally { DB::disconnect('sqlite'); }
    }
}
