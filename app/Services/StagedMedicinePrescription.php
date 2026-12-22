<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Pre-payment private attachment; key scoped to owner and pharmacy. */
final class StagedMedicinePrescription
{
    public static function ready(): bool
    {
        return config('medical_files.private_medicine_prescription_writes', false) === true
            && Schema::hasTable('medicine_prescription_uploads');
    }

    private function reject(): never
    {
        throw ValidationException::withMessages(['pdf'=>'Secure prescription attachment is unavailable or does not match this order.']);
    }

    public function stage(int $user,int $pharmacy,string $key,UploadedFile $file): void
    {
        if (! self::ready() || $user<=0 || $pharmacy<=0 || ! $file->isValid()) $this->reject();
        $key=strtolower($key);
        $digest=hash_file('sha256',$file->getRealPath());
        if (! is_string($digest)) $this->reject();
        DB::transaction(function () use ($user,$pharmacy,$key,$file,$digest) {
            User::whereKey($user)->lockForUpdate()->firstOrFail();
            $rows=DB::table('medicine_prescription_uploads')->where('user_id',$user);
            $old=(clone $rows)->where('request_key',$key)->first();
            if ($old) {
                if ((int) $old->pharmacy_id !== $pharmacy || ! hash_equals($old->content_sha256,$digest) || $old->purchase_id !== null) $this->reject();
                $this->filename($user,$pharmacy,$key);
                return;
            }
            if ((clone $rows)->whereNull('purchase_id')->count()>=5) $this->reject();
            $name=(new PrivatePrescriptionStorage())->store($file);
            DB::table('medicine_prescription_uploads')->insert([
                'user_id'=>$user,'pharmacy_id'=>$pharmacy,'request_key'=>$key,'filename'=>$name,
                'content_sha256'=>$digest,'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
    }

    public function filename(int $user,int $pharmacy,string $key): string
    {
        if (! self::ready()) $this->reject();
        $row=DB::table('medicine_prescription_uploads')->where('user_id',$user)
            ->where('pharmacy_id',$pharmacy)->where('request_key',strtolower($key))->whereNull('purchase_id')->first();
        if (! $row || ! PrivatePrescriptionStorage::isPrivateFilename($row->filename)) $this->reject();
        $folder=storage_path('app/private/medical/prescriptions');
        $root=realpath(storage_path('app'));
        $public=realpath(public_path());
        $base=realpath($folder);
        $file=$folder.DIRECTORY_SEPARATOR.$row->filename;
        $full=realpath($file);
        if ($root===false || $public===false || $base===false || $full===false ||
            ! str_starts_with($base,$root.DIRECTORY_SEPARATOR) || $base===$public ||
            str_starts_with($base,$public.DIRECTORY_SEPARATOR) || ! str_starts_with($full,$base.DIRECTORY_SEPARATOR) ||
            is_link($file) || ! is_file($full) || ! hash_equals($row->content_sha256,hash_file('sha256',$full) ?: '')) $this->reject();
        return $row->filename;
    }

    public function claim(int $user,string $key,int $purchase): void
    {
        if (DB::table('medicine_prescription_uploads')->where('user_id',$user)->where('request_key',strtolower($key))
            ->whereNull('purchase_id')->update(['purchase_id'=>$purchase,'updated_at'=>now()])!==1) $this->reject();
    }
}
