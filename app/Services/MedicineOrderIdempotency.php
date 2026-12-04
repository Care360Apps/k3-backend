<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Keyed order replay contract; caller holds the user row during remember(). */
final class MedicineOrderIdempotency
{
    public function fingerprint(Request $request): string
    {
        return hash('sha256',json_encode([
            'pharmacy_id'=>(int) $request->pharmacy_id,
            'medicines'=>json_decode((string) $request->medicines,true),
            'shipping_at'=>strtolower((string) $request->shipping_at),
            'address_id'=>(int) $request->address_id,
            'payment_type'=>strtoupper((string) $request->payment_type),
            'receipt'=>hash('sha256',(string) $request->payment_token),
            'expected_total'=>(string) $request->expected_total,
            'pdf'=>$request->hasFile('pdf') ? hash_file('sha256',$request->file('pdf')->getRealPath()) : null,
            ...($request->filled('prescription_upload_id') ? ['prescription_upload_id'=>strtolower((string) $request->prescription_upload_id)] : []),
        ],JSON_THROW_ON_ERROR));
    }

    public function lookup(int $user,string $key,string $fingerprint): ?int
    {
        if (! Schema::hasTable('medicine_order_requests')) {
            throw ValidationException::withMessages(['order_request_id'=>'Keyed checkout unavailable. Do not retry a payment.']);
        }
        $row = DB::table('medicine_order_requests')->where('user_id',$user)->where('request_key',strtolower($key))->first();
        if (! $row) return null;
        if (! hash_equals($row->payload_sha256,$fingerprint)) {
            throw ValidationException::withMessages(['order_request_id'=>'Order request key already belongs to a different request.']);
        }
        return (int) $row->purchase_id;
    }

    public function remember(int $user,string $key,string $fingerprint,int $purchase): void
    {
        DB::table('medicine_order_requests')->insert([
            'user_id'=>$user,'request_key'=>strtolower($key),'payload_sha256'=>$fingerprint,'purchase_id'=>$purchase,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
}
