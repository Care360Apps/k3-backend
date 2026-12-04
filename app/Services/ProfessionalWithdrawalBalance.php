<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Settle;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Conservative withdrawal eligibility, with exact allocations for new payouts. */
final class ProfessionalWithdrawalBalance
{
    public function eligible(Doctor $doctor): Builder
    {
        return Appointment::where('doctor_id', $doctor->id)
            ->whereIn('appointment_status', ['complete', 'completed'])
            ->where('payment_status', 1)
            ->whereIn('payment_type', ['STRIPE', 'PAYPAL', 'PAYSTACK', 'FLUTTERWAVE', 'RAZORPAY'])
            ->whereNotNull('payment_token')->where('payment_token', '!=', '')
            ->where('doctor_commission', '>', 0)
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('settle')
                    ->whereColumn('settle.appointment_id', 'appointment.id')
                    ->whereColumn('settle.doctor_id', 'appointment.doctor_id')
                    ->where('settle.payment', 1)->where('settle.doctor_status', 0);
            });
    }

    public function holderType(Doctor $doctor): string
    {
        return $doctor->user_role === 'provider'
            ? WithdrawalRequest::HOLDER_PROVIDER : WithdrawalRequest::HOLDER_DOCTOR;
    }

    public function available(Doctor $doctor): ?float
    {
        $remaining = $this->unreservedMinor($doctor);
        return $remaining === null ? null : max(0, $remaining) / 100;
    }

    public function unreservedMinor(Doctor $doctor): ?int
    {
        if ($doctor->based_on !== 'commission'
            || Settle::where('doctor_id', $doctor->id)->where('doctor_status', 1)->exists()) {
            return null;
        }
        $requests = WithdrawalRequest::where('holder_type', $this->holderType($doctor))
            ->where('holder_id', $doctor->id);
        $paid = (clone $requests)->where('status', WithdrawalRequest::STATUS_PAID)->get();
        // Old payouts have no allocation evidence. Never reconstruct them by guessing.
        if ($paid->isNotEmpty()) {
            if (! Schema::hasTable('professional_withdrawal_payments') || ! Schema::hasTable('professional_withdrawal_allocations')) return null;
            foreach ($paid as $withdrawal) {
                $record = DB::table('professional_withdrawal_payments')->where('withdrawal_id', $withdrawal->id)->first();
                $minor = $this->minor($withdrawal->amount);
                if (! $record || $minor === null || (int) $record->amount_minor !== $minor
                    || (int) DB::table('professional_withdrawal_allocations')->where('withdrawal_id', $withdrawal->id)->sum('amount_minor') !== $minor) return null;
            }
        }
        $earned = $this->minor($this->eligible($doctor)->sum('doctor_commission'));
        $reserved = $this->minor((clone $requests)->whereIn('status', [
            WithdrawalRequest::STATUS_PENDING, WithdrawalRequest::STATUS_APPROVED, WithdrawalRequest::STATUS_PAID,
        ])->sum('amount'));
        if ($earned === null || $reserved === null || $earned < 0 || $reserved < 0) return null;
        return $earned - $reserved;
    }

    public function minor($value): ?int
    {
        if (! is_numeric($value)) return null;
        $number = (float) $value;
        if (! is_finite($number) || abs($number) > 9000000000000 || abs($number * 100 - round($number * 100)) > 0.001) return null;
        return (int) round($number * 100);
    }
}
