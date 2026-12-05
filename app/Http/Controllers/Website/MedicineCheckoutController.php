<?php
namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Controllers\UserApiController;
use App\Models\Pharmacy;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\MedicineCheckoutStatus;
use App\Services\MedicineOrderPricing;
use App\Services\PaymentReceiptClaimService;
use App\Services\ProfessionalWithdrawalBalance;
use App\Services\StagedMedicinePrescription;
use App\Services\WebMedicineAttempt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Gated website adapter for the same keyed medicine order service as Patient. */
final class MedicineCheckoutController extends Controller
{
    private function user(Request $request): User
    {
        abort_unless(config('payment_security.verified_web_medicine_checkout',false),404);
        abort_unless($request->user() && (int) $request->user()->status===1,403);
        abort_unless(Schema::hasTable('medicine_web_attempts') && Schema::hasTable('medicine_order_requests'),503);
        return $request->user();
    }

    private function cart(Request $request): array
    {
        $id=(int) $request->session()->get('pharmacy')?->id;
        $items=array_values((array) $request->session()->get('cart',[]));
        if ($id<=0 || ! $items) throw ValidationException::withMessages(['cart'=>'Return to your cart and select medicines.']);
        return [$id,array_map(fn($item)=>['id'=>(int) $item['id'],'qty'=>$item['qty']],$items)];
    }

    private function online(Setting $setting): bool
    {
        $origin=parse_url((string) config('app.url'));
        return (int) $setting->paystack===1 && ! empty(config('services.paystack.secret'))
            && PaymentReceiptClaimService::enabled() && Schema::hasTable('payment_receipt_claims')
            && is_array($origin) && ($origin['scheme']??'')==='https' && !empty($origin['host'])
            && !isset($origin['user']) && !isset($origin['pass']) && !isset($origin['query']) && !isset($origin['fragment'])
            && ($origin['port']??443)===443;
    }

    private function render(Request $request,?array $quote=null)
    {
        $user=$this->user($request);
        $pending=(new WebMedicineAttempt())->read($user->id);
        $setting=Setting::firstOrFail();
        $pharmacy=null;
        if (! $pending) {
            $pharmacy=Pharmacy::where('status',1)->find((int) $request->session()->get('pharmacy')?->id);
        }
        return response()->view('website.verified_medicine_checkout',[
            'pending'=>$pending,'quote'=>$quote,'pharmacy'=>$pharmacy,
            'addresses'=>UserAddress::where('user_id',$user->id)->get(['id','address']),
            'cod'=>(int) $setting->cod===1,'online'=>$this->online($setting),
            'prescriptionReady'=>StagedMedicinePrescription::ready(),
        ])->header('Cache-Control','private, no-store');
    }

    public function index(Request $request)
    {
        return $this->render($request);
    }

    public function review(Request $request)
    {
        $user=$this->user($request);
        if ((new WebMedicineAttempt())->read($user->id)) return redirect()->route('website.medicine.checkout');
        $validated=$request->validate(['shipping_at'=>'required|in:Pharmacy,Home','address_id'=>'nullable|required_if:shipping_at,Home|integer']);
        [$id,$items]=$this->cart($request);
        $pharmacy=Pharmacy::where('status',1)->findOrFail($id);
        $order=(new MedicineOrderPricing())->price($pharmacy,$items,$validated['shipping_at'],$validated['address_id']??null,$user->id);
        $setting=Setting::firstOrFail();
        $quote=[
            'user_id'=>(int) $user->id,'order_request_id'=>(string) Str::uuid(),'pharmacy_id'=>$id,
            'medicines'=>json_encode($items,JSON_THROW_ON_ERROR),'shipping_at'=>$order['shipping_at'],'address_id'=>$order['address_id'],
            'items_total'=>number_format($order['items_total'],2,'.',''),'delivery_charge'=>number_format($order['delivery_charge'],2,'.',''),
            'expected_total'=>number_format($order['items_total']+$order['delivery_charge'],2,'.',''),
            'currency'=>strtoupper((string) $setting->currency_code),
            'requires_prescription'=>collect($order['lines'])->contains(fn($line)=>(int) $line['medicine']->prescription_required===1),
            'created_at'=>now()->timestamp,
        ];
        $request->session()->put('verified_medicine_quote',$quote);
        return $this->render($request,$quote);
    }

    public function start(Request $request)
    {
        $user=$this->user($request);
        $validated=$request->validate(['order_request_id'=>'required|uuid','payment_type'=>'required|in:COD,PAYSTACK','pdf'=>'nullable|file|mimes:pdf|max:10240']);
        $quote=$request->session()->get('verified_medicine_quote');
        if (! is_array($quote) || ($quote['user_id']??0)!==(int) $user->id || ($quote['order_request_id']??null)!==$validated['order_request_id']
            || now()->timestamp-($quote['created_at']??0)>900) {
            return redirect()->route('website.medicine.checkout')->with('error','Review a fresh quotation.');
        }
        [$id,$items]=$this->cart($request);
        if ($id!==$quote['pharmacy_id'] || json_encode($items,JSON_THROW_ON_ERROR)!==$quote['medicines']) {
            return redirect()->route('website.medicine.checkout')->with('error','Your cart has changed. Review a fresh quotation.');
        }
        $setting=Setting::firstOrFail();
        $method=$validated['payment_type'];
        $total=(new ProfessionalWithdrawalBalance())->minor($quote['expected_total']);
        if ($total===null || $total<0 || $total>1000000000 || $quote['currency']!==strtoupper((string) $setting->currency_code)
            || ($method==='COD' && (int) $setting->cod!==1)
            || ($method==='PAYSTACK' && (! $this->online($setting) || ! $user->email || $total<100))) {
            throw ValidationException::withMessages(['payment_type'=>'Selected payment method is unavailable.']);
        }
        $pharmacy=Pharmacy::where('status',1)->findOrFail($id);
        $order=(new MedicineOrderPricing())->price($pharmacy,$items,$quote['shipping_at'],$quote['address_id'],$user->id);
        if ((new ProfessionalWithdrawalBalance())->minor($order['items_total']+$order['delivery_charge'])!==$total) {
            return redirect()->route('website.medicine.checkout')->with('error','Order price changed. Review again before paying.');
        }
        $required=collect($order['lines'])->contains(fn($line)=>(int) $line['medicine']->prescription_required===1);
        if (($required && ! $request->hasFile('pdf')) || ($request->hasFile('pdf') && ! StagedMedicinePrescription::ready())) {
            throw ValidationException::withMessages(['pdf'=>'A valid private prescription is required; secure upload must be available.']);
        }
        $attempts=new WebMedicineAttempt();
        $attempt=DB::transaction(function() use ($user,$quote,$id,$method,$request,$attempts) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($attempts->read($user->id) || DB::table('medicine_order_requests')->where('user_id',$user->id)
                ->where('request_key',$quote['order_request_id'])->exists()) return null;
            $attempt=array_intersect_key($quote,array_flip(['order_request_id','pharmacy_id','medicines','shipping_at','address_id','expected_total']));
            $attempt['payment_type']=$method;
            if ($request->hasFile('pdf')) {
                (new StagedMedicinePrescription())->stage($user->id,$id,$attempt['order_request_id'],$request->file('pdf'));
                $attempt['prescription_upload_id']=$attempt['order_request_id'];
            }
            if ($method==='PAYSTACK') $attempt['payment_token']='c360-medicine-'.$attempt['order_request_id'];
            $attempts->remember($user->id,$attempt);
            return $attempt;
        });
        $request->session()->forget('verified_medicine_quote');
        if (! $attempt || $method==='COD') return redirect()->route('website.medicine.checkout');
        // No initialization retry: the reference is persisted before contacting Paystack.
        try {
            $response=Http::withToken(config('services.paystack.secret'))->timeout(20)->withOptions(['allow_redirects'=>false])
                ->post('https://api.paystack.co/transaction/initialize',[
                    'email'=>$user->email,'amount'=>$total,'currency'=>$quote['currency'],
                    'reference'=>$attempt['payment_token'],
                    'metadata'=>['user_id'=>(string) $user->id,'purpose'=>'medicine_order','order_request_id'=>$attempt['order_request_id']],
                    'callback_url'=>rtrim((string) config('app.url'),'/').'/checkout',
                ]);
            $url=$response->json('data.authorization_url');
            $parts=is_string($url)?parse_url($url):false;
            if ($response->successful() && $response->json('status')===true && $response->json('data.reference')===$attempt['payment_token']
                && is_array($parts) && ($parts['scheme']??'')==='https'
                && in_array(strtolower($parts['host']??''),['checkout.paystack.com','checkout.paystack.co','standard.paystack.co'],true)
                && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment']) && ($parts['port']??443)===443) {
                return redirect()->away($url);
            }
        } catch (\Throwable $e) {
            // Do not log references, secrets or gateway bodies.
        }
        return redirect()->route('website.medicine.checkout')->with('error','Payment initialization was not confirmed. Check the existing reference before retrying.');
    }

    public function confirm(Request $request)
    {
        $user=$this->user($request);
        $attempts=new WebMedicineAttempt();
        $attempt=$attempts->read($user->id);
        if (! $attempt) return redirect()->route('website.medicine.checkout');
        $state=(new MedicineCheckoutStatus())->read($user->id,$attempt)['state'];
        if (! in_array($state,['order_confirmed','payment_verified','cod_unconfirmed'],true)) {
            return redirect()->route('website.medicine.checkout')->with('error',match($state) {
                'payment_pending'=>'Payment still pending. Check again; do not pay again.',
                'payment_failed','payment_abandoned','payment_reversed'=>'Payment needs reconciliation. Contact support before a replacement attempt.',
                'payment_already_used'=>'Reference already used. Check your orders or contact support.',
                default=>'Payment status unavailable. Preserve this reference and check again.',
            });
        }
        try {
            // Same authenticated user, same server-owned payload, same atomic order service.
            $orderRequest=Request::create('/book_medicine','POST',$attempt);
            $orderRequest->setUserResolver(fn()=>$user);
            $result=app(UserApiController::class)->apiBookMedicine($orderRequest)->getOriginalContent();
            if (($result['success']??false)!==true || (int) ($result['order_id']??0)<=0) throw new \RuntimeException('Unconfirmed order');
            $purchase=(int) $result['order_id'];
            $attempts->forgetConfirmed($user->id,$attempt['order_request_id'],$purchase);
            try {
                [$id,$items]=$this->cart($request);
                if ($id===$attempt['pharmacy_id'] && json_encode($items,JSON_THROW_ON_ERROR)===$attempt['medicines']) {
                    $request->session()->forget(['cart','pharmacy']);
                }
            } catch (ValidationException $e) {}
            return redirect()->route('website.medicine.checkout')->with('status','Order '.$purchase.' confirmed.');
        } catch (\Throwable $e) {
            return redirect()->route('website.medicine.checkout')->with('error','Order confirmation is incomplete. Keep the existing reference and retry confirmation only.');
        }
    }
}
