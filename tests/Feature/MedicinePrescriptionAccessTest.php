<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
class MedicinePrescriptionAccessTest extends TestCase
{
    public function test_only_patient_and_active_assigned_pharmacy_can_download_private_order_pdf(): void
    {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        $file=null;
        try {
            Schema::create('users',function(Blueprint $t){$t->id();$t->boolean('status')->default(true);});
            Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
            Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
            Schema::create('pharmacy',function(Blueprint $t){$t->id();$t->integer('user_id');$t->integer('status');});
            Schema::create('purchase_medicine',function(Blueprint $t){$t->id();$t->integer('user_id');$t->integer('pharmacy_id');$t->string('pdf');});
            foreach ([1,2,3,4] as $id) DB::table('users')->insert(['id'=>$id,'status'=>1]);
            DB::table('roles')->insert(['id'=>1,'name'=>'pharmacy','guard_name'=>'api']);
            foreach ([2,4] as $id) DB::table('model_has_roles')->insert(['role_id'=>1,'model_type'=>User::class,'model_id'=>$id]);
            DB::table('pharmacy')->insert([['id'=>1,'user_id'=>2,'status'=>1],['id'=>2,'user_id'=>4,'status'=>1]]);
            $name='k3priv_'.bin2hex(random_bytes(20)).'.pdf';
            $folder=storage_path('app/private/medical/prescriptions');
            if (! is_dir($folder)) mkdir($folder,0700,true);
            $file=$folder.DIRECTORY_SEPARATOR.$name;
            file_put_contents($file,"%PDF-1.4\nSynthetic medicine prescription\n%%EOF\n");
            DB::table('purchase_medicine')->insert(['id'=>1,'user_id'=>1,'pharmacy_id'=>1,'pdf'=>$name]);
            $uri='/api/medical-files/medicine-orders/1/prescription';
            $this->actingAs(User::findOrFail(1),'api')->get($uri)->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
            $this->actingAs(User::findOrFail(2),'api')->get($uri)->assertOk();
            $this->actingAs(User::findOrFail(3),'api')->get($uri)->assertNotFound();
            $this->actingAs(User::findOrFail(4),'api')->get($uri)->assertNotFound();
            DB::table('pharmacy')->where('id',1)->update(['status'=>0]);
            $this->actingAs(User::findOrFail(2),'api')->get($uri)->assertNotFound();
            DB::table('purchase_medicine')->where('id',1)->update(['pdf'=>'legacy.pdf']);
            $this->actingAs(User::findOrFail(1),'api')->get($uri)->assertNotFound();
        } finally {if ($file && is_file($file)) unlink($file); DB::disconnect('sqlite');}
    }
}
