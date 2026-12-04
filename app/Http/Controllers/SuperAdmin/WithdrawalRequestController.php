<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\ProfessionalWithdrawalAllocation;
use App\Models\Setting;
use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WithdrawalRequestController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(auth()->user()?->hasRole('super admin') && (int) auth()->user()->status === 1, Response::HTTP_FORBIDDEN, '403 Forbidden');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = WithdrawalRequest::with(['holder', 'approver'])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('holder_type')) {
            $query->where('holder_type', $request->holder_type);
        }

        $requests = $query->paginate(15)->withQueryString();

        $currency = Setting::first()->currency_symbol ?? '';

        $counts = [
            'pending' => WithdrawalRequest::where('status', WithdrawalRequest::STATUS_PENDING)->count(),
            'approved' => WithdrawalRequest::where('status', WithdrawalRequest::STATUS_APPROVED)->count(),
            'rejected' => WithdrawalRequest::where('status', WithdrawalRequest::STATUS_REJECTED)->count(),
            'paid' => WithdrawalRequest::where('status', WithdrawalRequest::STATUS_PAID)->count(),
        ];

        return view('superAdmin.withdrawal.index', compact('requests', 'currency', 'counts'));
    }

    public function approve(int $id)
    {
        $changed = WithdrawalRequest::whereKey($id)->where('status', WithdrawalRequest::STATUS_PENDING)
            ->update(['status'=>WithdrawalRequest::STATUS_APPROVED,'approved_by'=>auth()->id()]);
        return redirect()->route('withdrawal_requests.index')->with(
            $changed ? 'status' : 'error',
            $changed ? __('Withdrawal request approved.') : __('Request cannot be approved.')
        );
    }

    public function reject(Request $request, int $id)
    {
        $request->validate(['rejected_reason'=>'nullable|string|max:500']);
        $changed = WithdrawalRequest::whereKey($id)->where('status', WithdrawalRequest::STATUS_PENDING)
            ->update(['status'=>WithdrawalRequest::STATUS_REJECTED,'rejected_reason'=>$request->rejected_reason,'approved_by'=>auth()->id()]);
        return redirect()->route('withdrawal_requests.index')->with(
            $changed ? 'status' : 'error',
            $changed ? __('Withdrawal request rejected.') : __('Request cannot be rejected.')
        );
    }

    public function markAsPaid(Request $request, int $id)
    {
        $validated = $request->validate([
            'payment_reference'=>'required|string|max:255',
            'notes'=>'nullable|string|max:500',
            'external_payment_confirmed'=>'accepted',
        ]);
        try {
            $withdrawal = WithdrawalRequest::findOrFail($id);
            if (in_array($withdrawal->holder_type, ['pharmacy','lab'], true)) {
                $request->validate(['facility_fulfillment_confirmed'=>'accepted']);
                (new \App\Services\FacilityWithdrawalAllocation())->record($id, $validated['payment_reference'], $validated['notes'] ?? null, (int) auth()->id());
            } else {
                (new ProfessionalWithdrawalAllocation())->record($id, $validated['payment_reference'], $validated['notes'] ?? null, (int) auth()->id());
            }
        } catch (\Illuminate\Validation\ValidationException $error) {
            return redirect()->route('withdrawal_requests.index')->with('error', __('Withdrawal requires reconciliation or is no longer eligible.'));
        } catch (\Illuminate\Database\QueryException $error) {
            logger()->warning('Withdrawal payment allocation could not be recorded.');
            return redirect()->route('withdrawal_requests.index')->with('error', __('Payment record not confirmed. Reconcile the external transfer before retrying.'));
        }
        return redirect()->route('withdrawal_requests.index')->with('status', __('Verified external payment recorded.'));
    }
}
