<?php
namespace App\Services;

use App\Models\Doctor;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only report, scoped to a holder already authorized by its controller. */
final class WithdrawalLedgerSummary
{
    public function forHolder(string $type, int $id): array
    {
        $requests = WithdrawalRequest::where('holder_type',$type)->where('holder_id',$id);
        $available = null;
        $recorded = null;
        $unreconciled = null;
        if (Schema::hasTable('professional_withdrawal_payments')) {
            $recorded = (float) DB::table('professional_withdrawal_payments as p')
                ->join('withdrawal_requests as w','w.id','=','p.withdrawal_id')
                ->where('w.holder_type',$type)->where('w.holder_id',$id)->where('w.status','paid')
                ->sum('p.amount_minor') / 100;
            $unreconciled = (clone $requests)->where('status','paid')->whereNotExists(function($q) {
                $q->selectRaw('1')->from('professional_withdrawal_payments as p')->whereColumn('p.withdrawal_id','withdrawal_requests.id');
            })->count();
        }
        if (in_array($type,['doctor','provider'],true)) {
            $doctor = Doctor::find($id);
            if ($doctor && (new ProfessionalWithdrawalBalance())->holderType($doctor)===$type) {
                $available = (new ProfessionalWithdrawalBalance())->available($doctor);
            }
        } elseif (in_array($type,['pharmacy','lab'],true)) {
            $available = (new FacilityWithdrawalAllocation())->available($type,$id);
        }
        return ['available'=>$available,'recorded'=>$recorded,'unreconciled'=>$unreconciled,
            'reserved'=>(float) (clone $requests)->whereIn('status',['pending','approved'])->sum('amount')];
    }
}
