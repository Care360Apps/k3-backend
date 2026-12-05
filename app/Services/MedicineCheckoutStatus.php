<?php
namespace App\Services;

use App\Models\Setting;
use App\Models\PurchaseMedicine;
use App\Models\Appointment;
use App\Models\Report;
use App\Models\DoctorSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/** Read-only recovery state; never creates a payment, order or refund. */
final class MedicineCheckoutStatus
{
    public function read(int $user,array $input): array
    {
        $unknown=['state'=>'unknown'];
        if ($user<=0 || ! Schema::hasTable('medicine_order_requests')) return $unknown;
        $minor=(new ProfessionalWithdrawalBalance())->minor($input['expected_total']);
        if ($minor===null || $minor<0) return $unknown;
        $row=DB::table('medicine_order_requests')->where('user_id',$user)
            ->where('request_key',strtolower($input['order_request_id']))->first();
        if ($row) {
            $order=PurchaseMedicine::whereKey($row->purchase_id)->where('user_id',$user)->first();
            if (! $order || strtoupper((string) $order->payment_type)!==$input['payment_type']
                || (new ProfessionalWithdrawalBalance())->minor((float) $order->amount+(float) $order->delivery_charge)!==$minor
                || ($input['payment_type']==='PAYSTACK' && ! hash_equals((string) $order->payment_token,(string) ($input['payment_token']??'')))) return $unknown;
            return ['state'=>'order_confirmed','order_id'=>(int) $order->id];
        }
        if ($input['payment_type']==='COD') return ['state'=>'cod_unconfirmed'];
        $reference=(string) ($input['payment_token']??'');
        $secret=config('services.paystack.secret');
        if (! $secret || ! preg_match('/^[A-Za-z0-9._=\\-]{1,200}$/D',$reference) ||
            str_starts_with($reference,'c360-wallet-') || ! Schema::hasTable('payment_receipt_claims')) return $unknown;
        try {
            $reply=Http::withToken($secret)->timeout(15)->withOptions(['allow_redirects'=>false])
                ->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
            $data=$reply->json('data');
            $currency=strtoupper((string) Setting::query()->value('currency_code'));
            if (! $reply->successful() || $reply->json('status')!==true || ! is_array($data)
                || ($data['reference']??null)!==$reference || $currency==='' || ($data['currency']??null)!==$currency
                || ! is_int($data['amount']??null) || $data['amount']!==$minor
                || (string) data_get($data,'metadata.user_id','')!==(string) $user
                || data_get($data,'metadata.purpose')==='wallet_funding') return $unknown;
            if (($data['status']??null)==='success') {
                if (DB::table('payment_receipt_claims')->where('receipt_sha256',hash('sha256',$reference))->exists()) return ['state'=>'payment_already_used'];
                foreach ([PurchaseMedicine::class,Appointment::class,Report::class,DoctorSubscription::class] as $model) {
                    if ($model::where('payment_token',$reference)->exists()) return ['state'=>'payment_already_used'];
                }
                return ['state'=>'payment_verified'];
            }
            return ['state'=>match($data['status']??null) {
                'pending','ongoing','processing','queued'=>'payment_pending',
                'failed'=>'payment_failed',
                'abandoned'=>'payment_abandoned',
                'reversed'=>'payment_reversed',
                default=>'unknown',
            }];
        } catch (\Throwable $e) {
            return $unknown;
        }
    }
}
