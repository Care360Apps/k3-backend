<?php
namespace Tests\Feature;
use App\Services\StagedMedicinePrescription;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
class StagedMedicinePrescriptionTest extends TestCase
{
    public function test_staged_pdf_is_owner_bound_and_claimed_once(): void
    {
        if (! app()->environment('testing')) $this->markTestSkipped('Synthetic only');
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','medical_files.private_medicine_prescription_writes'=>true]);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        $name=null;
        try {
            Schema::create('users',function(Blueprint $t){$t->id();});
            DB::table('users')->insert([['id'=>1],['id'=>2]]);
            (require database_path('migrations/2026_12_04_220500_create_medicine_prescription_uploads.php'))->up();
            $service=new StagedMedicinePrescription();
            $key='d67163a6-8ec4-4308-b4a7-7355d6d146dd';
            $pdf="%PDF-1.4\nSynthetic document\n%%EOF\n";
            $service->stage(1,7,$key,UploadedFile::fake()->createWithContent('synthetic.pdf',$pdf));
            $name=$service->filename(1,7,$key);
            $service->stage(1,7,$key,UploadedFile::fake()->createWithContent('synthetic.pdf',$pdf));
            $this->assertSame($name,$service->filename(1,7,$key));
            foreach ([[2,7],[1,8]] as [$user,$pharmacy]) {
                try {$service->filename($user,$pharmacy,$key);$this->fail('Foreign attachment accepted');}
                catch (ValidationException $e) {$this->assertTrue(true);}
            }
            DB::transaction(fn()=>$service->claim(1,$key,42));
            $this->assertSame(42,(int) DB::table('medicine_prescription_uploads')->value('purchase_id'));
            $this->expectException(ValidationException::class);
            $service->filename(1,7,$key);
        } finally {
            if ($name) (new \App\Services\PrivatePrescriptionStorage())->discard($name);
            DB::disconnect('sqlite');
        }
    }
}
