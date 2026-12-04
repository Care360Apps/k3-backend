<?php
namespace App\Services;

use App\Models\WithdrawalRequest;
use App\Models\Pharmacy;
use App\Models\Lab;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Explicit receipt-backed facility earnings; does not initiate transfers. */
final class FacilityWithdrawalAllocation
{
    private function spec(string $type): array
    {
        return match ($type) {
            'pharmacy' => [Pharmacy::class, 'pharmacy_settle', 'pharmacy_id', 'pharmacy_status', 'pharmacy_amount', 'purchase_medicine', 'purchase_medicine_id', 'medicine'],
            'lab' => [Lab::class, 'lab_settle', 'lab_id', 'lab_status', 'lab_amount', 'report', 'report_id', 'lab'],
            default => throw ValidationException::withMessages(['withdrawal'=>'Unsupported facility.']),
        };
    }

    private function eligible(string $type, int $holder)
    {
        [, $settle, $fk, $status, $amount, $order, $orderFk, $product] = $this->spec($type);
        // Group by source order. Conflicting duplicate settlement amounts are
        // excluded instead of choosing a potentially inflated value.
        return DB::table($settle.' as s')->join($order.' as o','o.id','=','s.'.$orderFk)
            ->where('s.'.$fk,$holder)->where('o.'.$fk,$holder)
            ->where('s.'.$status,0)->where('s.payment',1)->where('o.payment_status',1)
            ->whereIn('o.payment_type',['PAYSTACK','STRIPE','PAYPAL','FLUTTERWAVE','RAZORPAY'])
            ->whereNotNull('o.payment_token')->where('o.payment_token','!=','')
            ->whereExists(function ($q) use ($product) {
                $q->selectRaw('1')->from('payment_receipt_claims as c')
                    ->where('c.product_type',$product)->whereColumn('c.product_id','o.id')
                    ->whereColumn('c.user_id','o.user_id')->whereColumn('c.gateway','o.payment_type');
            })
            ->where('s.'.$amount,'>',0)
            ->groupBy('o.id')->havingRaw('MIN(s.'.$amount.') = MAX(s.'.$amount.')')
            ->selectRaw('o.id as source_id, MIN(s.'.$amount.') as earned');
    }

    public function unreserved(string $type, int $holder): ?int
    {
        [, $settle, $fk, $status] = $this->spec($type);
        foreach (['payment_receipt_claims','professional_withdrawal_payments','facility_withdrawal_allocations'] as $table) {
            if (! Schema::hasTable($table)) return null;
        }
        if (DB::table($settle)->where($fk,$holder)->where($status,1)->exists()) return null;
        $requests = WithdrawalRequest::where('holder_type',$type)->where('holder_id',$holder);
        $money = new ProfessionalWithdrawalBalance();
        foreach ((clone $requests)->where('status','paid')->get() as $paid) {
            $record = DB::table('professional_withdrawal_payments')->where('withdrawal_id',$paid->id)->first();
            $minor = $money->minor($paid->amount);
            if (! $record || $minor === null || (int) $record->amount_minor !== $minor
                || (int) DB::table('facility_withdrawal_allocations')->where('withdrawal_id',$paid->id)->sum('amount_minor') !== $minor) return null;
        }
        $earned = 0;
        foreach ($this->eligible($type,$holder)->get() as $row) {
            $minor = $money->minor($row->earned);
            if ($minor === null) return null;
            $earned += $minor;
        }
        $reserved = $money->minor((clone $requests)->whereIn('status',['pending','approved','paid'])->sum('amount'));
        if ($reserved === null || $reserved < 0) return null;
        return $earned - $reserved;
    }

    public function available(string $type, int $holder): ?float
    {
        $minor = $this->unreserved($type,$holder);
        return $minor === null ? null : max(0,$minor)/100;
    }

    public function record(int $id,string $reference,?string $notes,int $actor): void
    {
        $reject = fn () => throw ValidationException::withMessages(['withdrawal'=>'Facility withdrawal requires reconciliation or is not eligible.']);
        $reference = trim($reference);
        if ($reference === '' || strlen($reference)>255 || $actor<=0) $reject();
        DB::transaction(function () use ($id,$reference,$notes,$actor,$reject) {
            $initial = WithdrawalRequest::findOrFail($id);
            [$model] = $this->spec($initial->holder_type);
            $holder = $model::whereKey($initial->holder_id)->where('status',1)->lockForUpdate()->first();
            $wr = WithdrawalRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! $holder || $wr->holder_type !== $initial->holder_type || $wr->holder_id != $holder->id || $wr->status !== 'approved'
                || ! $wr->payout_account_name || ! $wr->payout_account_number || ! $wr->payout_bank_name) $reject();
            $available = $this->unreserved($wr->holder_type,$holder->id);
            $money = new ProfessionalWithdrawalBalance();
            $amount = $money->minor($wr->amount);
            if ($available === null || $available < 0 || $amount === null || $amount <= 0) $reject();
            $hash = hash('sha256',strtolower($reference));
            if (DB::table('professional_withdrawal_payments')->where('reference_sha256',$hash)->exists()
                || WithdrawalRequest::where('status','paid')->whereRaw('LOWER(payment_reference) = ?', [strtolower($reference)])->exists()) $reject();
            $remaining = $amount;
            $allocations = [];
            foreach ($this->eligible($wr->holder_type,$holder->id)->orderBy('o.id')->get() as $row) {
                $earned = $money->minor($row->earned);
                $allocated = (int) DB::table('facility_withdrawal_allocations')->where('holder_type',$wr->holder_type)->where('source_id',$row->source_id)->sum('amount_minor');
                if ($earned === null || $allocated > $earned || $allocated < 0) $reject();
                $take = min($remaining,$earned-$allocated);
                if ($take>0) {
                    $allocations[] = ['withdrawal_id'=>$id,'holder_type'=>$wr->holder_type,'source_id'=>$row->source_id,'amount_minor'=>$take,'created_at'=>now(),'updated_at'=>now()];
                    $remaining -= $take;
                }
                if ($remaining===0) break;
            }
            if ($remaining!==0) $reject();
            DB::table('professional_withdrawal_payments')->insert(['withdrawal_id'=>$id,'reference_sha256'=>$hash,'amount_minor'=>$amount,'recorded_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('facility_withdrawal_allocations')->insert($allocations);
            $wr->update(['status'=>'paid','paid_at'=>now(),'payment_reference'=>$reference,'notes'=>$notes]);
        });
    }
}
