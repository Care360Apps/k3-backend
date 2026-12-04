<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Settle;
use App\Models\WithdrawalRequest;

/** Conservative withdrawal eligibility; historical settlement reconciliation is a separate release gate. */
final class ProfessionalWithdrawalBalance
{
    public function available(Doctor $doctor): ?float
    {
        $holderType = $doctor->user_role === 'provider'
            ? WithdrawalRequest::HOLDER_PROVIDER : WithdrawalRequest::HOLDER_DOCTOR;

        // Subscription purchases are expenses, not evidence of professional earnings.
        // Legacy settlement flags can represent bulk or partial payouts. Until
        // reconciled, an exact available amount cannot be established safely.
        if ($doctor->based_on !== 'commission'
            || Settle::where('doctor_id', $doctor->id)->where('doctor_status', 1)->exists()
            || WithdrawalRequest::where('holder_type', $holderType)->where('holder_id', $doctor->id)
                ->where('status', WithdrawalRequest::STATUS_PAID)->exists()) {
            return null;
        }

        // Count each eligible appointment once, even if legacy settlement rows
        // are duplicated. COD and unverified/manual payments require reconciliation.
        $earned = (float) Appointment::where('doctor_id', $doctor->id)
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
            })->sum('doctor_commission');

        $reserved = (float) WithdrawalRequest::where('holder_type', $holderType)
            ->where('holder_id', $doctor->id)
            ->whereIn('status', [WithdrawalRequest::STATUS_PENDING, WithdrawalRequest::STATUS_APPROVED])
            ->sum('amount');

        if (! is_finite($earned) || ! is_finite($reserved) || $reserved < 0) return null;
        return max(0.0, round($earned - $reserved, 2));
    }
}
