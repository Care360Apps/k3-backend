<?php
namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** One durable pending website attempt per account; no patient details in plaintext payload. */
final class WebMedicineAttempt
{
    public function read(int $user): ?array
    {
        $row=DB::table('medicine_web_attempts')->where('user_id',$user)->first();
        if (! $row) return null;
        $payload=json_decode(Crypt::decryptString($row->encrypted_payload),true,512,JSON_THROW_ON_ERROR);
        if (! is_array($payload) || ($payload['order_request_id']??null)!==$row->request_key) {
            throw new \RuntimeException('Pending checkout could not be verified.');
        }
        return $payload;
    }

    /** Caller serializes on the user row before inserting. */
    public function remember(int $user,array $payload): void
    {
        DB::table('medicine_web_attempts')->insert([
            'user_id'=>$user,'request_key'=>$payload['order_request_id'],
            'encrypted_payload'=>Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR)),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    /** Only call after shared order confirmation. */
    public function forgetConfirmed(int $user,string $key,int $purchase): void
    {
        if (! DB::table('medicine_order_requests')->where('user_id',$user)->where('request_key',$key)->where('purchase_id',$purchase)->exists()) {
            throw new \RuntimeException('Order not confirmed.');
        }
        DB::table('medicine_web_attempts')->where('user_id',$user)->where('request_key',$key)->delete();
    }
}
