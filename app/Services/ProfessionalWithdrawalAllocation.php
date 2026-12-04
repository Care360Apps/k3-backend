<?php

namespace App\Services;

use App\Models\Doctor;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Records a manually verified external payment; never initiates a transfer. */
final class ProfessionalWithdrawalAllocation
{
    private function reject(): never
    {
        throw ValidationException::withMessages(['withdrawal' => 'Withdrawal requires reconciliation or is no longer eligible.']);
    }

    public function record(int $id, string $reference, ?string $notes, int $actor): void
    {
        $reference = trim($reference);
        if ($reference === '' || strlen($reference) > 255 || $actor <= 0
            || ! Schema::hasTable('professional_withdrawal_payments') || ! Schema::hasTable('professional_withdrawal_allocations')) $this->reject();
        DB::transaction(function () use ($id, $reference, $notes, $actor) {
            $initial = WithdrawalRequest::findOrFail($id);
            if (! in_array($initial->holder_type, [WithdrawalRequest::HOLDER_DOCTOR, WithdrawalRequest::HOLDER_PROVIDER], true)) $this->reject();
            // Match the lock order of the request creation endpoint.
            $doctor = Doctor::whereKey($initial->holder_id)->lockForUpdate()->first();
            $withdrawal = WithdrawalRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            $balance = new ProfessionalWithdrawalBalance();
            if (! $doctor || $withdrawal->holder_id != $doctor->id
                || $withdrawal->holder_type !== $balance->holderType($doctor)
                || $withdrawal->status !== WithdrawalRequest::STATUS_APPROVED
                || ! $withdrawal->payout_account_name || ! $withdrawal->payout_account_number || ! $withdrawal->payout_bank_name) $this->reject();
            $unreserved = $balance->unreservedMinor($doctor);
            $amount = $balance->minor($withdrawal->amount);
            if ($unreserved === null || $unreserved < 0 || $amount === null || $amount <= 0) $this->reject();
            $hash = hash('sha256', strtolower($reference));
            if (DB::table('professional_withdrawal_payments')->where('reference_sha256', $hash)->exists()
                || WithdrawalRequest::where('status', WithdrawalRequest::STATUS_PAID)->whereRaw('LOWER(payment_reference) = ?', [strtolower($reference)])->exists()) $this->reject();

            $remaining = $amount;
            $allocations = [];
            foreach ($balance->eligible($doctor)->orderBy('id')->lockForUpdate()->get(['id', 'doctor_commission']) as $appointment) {
                $earned = $balance->minor($appointment->doctor_commission);
                if ($earned === null) $this->reject();
                $allocated = (int) DB::table('professional_withdrawal_allocations')->where('appointment_id', $appointment->id)->sum('amount_minor');
                if ($allocated < 0 || $allocated > $earned) $this->reject();
                $take = min($remaining, $earned - $allocated);
                if ($take > 0) {
                    $allocations[] = ['withdrawal_id'=>$id,'appointment_id'=>$appointment->id,'amount_minor'=>$take,'created_at'=>now(),'updated_at'=>now()];
                    $remaining -= $take;
                }
                if ($remaining === 0) break;
            }
            if ($remaining !== 0) $this->reject();
            DB::table('professional_withdrawal_payments')->insert([
                'withdrawal_id'=>$id,'reference_sha256'=>$hash,'amount_minor'=>$amount,'recorded_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('professional_withdrawal_allocations')->insert($allocations);
            $withdrawal->update([
                'status'=>WithdrawalRequest::STATUS_PAID,'paid_at'=>now(),'payment_reference'=>$reference,'notes'=>$notes,
            ]);
            // Never bulk-update legacy settlement flags. Allocation rows preserve
            // partial payouts; legacy reports must be reconciled separately.
        });
    }
}
