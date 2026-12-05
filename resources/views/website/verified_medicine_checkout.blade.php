@extends('layout.mainlayout',['activePage'=>'pharmacy'])
@section('content')
<section class="mx-auto px-5 py-10" style="max-width:920px;color:#123e4d">
    <div style="background:#123e4d;color:white;border-radius:24px;padding:28px;margin-bottom:20px">
        <p style="color:#bdeae0;font-size:13px;letter-spacing:1px">CARE360 MEDICINE CHECKOUT</p>
        <h1 style="font-size:30px;font-weight:700;margin:10px 0">{{ __('Review your order') }}</h1>
        <p>{{ __('Prices are verified by the server before you pay. Existing payment references are preserved for recovery.') }}</p>
    </div>
    @if(session('status')) <p role="status" class="p-4 mb-4">{{ session('status') }}</p> @endif
    @if(session('error')) <p role="alert" class="p-4 mb-4">{{ session('error') }}</p> @endif
    @if($errors->any()) <div role="alert" class="p-4 mb-4">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
    <div style="background:white;border:1px solid #d7e4e1;border-radius:18px;padding:24px">
    @if($pending)
        <h2 class="text-xl font-semibold mb-3">{{ __('Existing checkout') }}</h2>
        <p>{{ __('Check this attempt before initiating another payment.') }}</p>
        <p class="break-all mt-3">{{ __('Order request') }}: {{ $pending['order_request_id'] }}</p>
        @if(isset($pending['payment_token']))<p class="break-all">{{ __('Payment reference') }}: {{ $pending['payment_token'] }}</p>@endif
        <form method="POST" action="{{ route('website.medicine.confirm') }}" class="mt-5">
            @csrf
            <button type="submit" style="background:#087d76;color:white;border-radius:12px;padding:14px 20px">{{ __('Check and confirm existing order') }}</button>
        </form>
    @elseif($quote)
        <h2 class="text-xl font-semibold mb-3">{{ __('Verified quotation') }}</h2>
        <dl class="space-y-3 mb-5">
            <div class="flex justify-between gap-4"><dt>{{ __('Medicines') }}</dt><dd>{{ $quote['currency'] }} {{ $quote['items_total'] }}</dd></div>
            <div class="flex justify-between gap-4"><dt>{{ __('Delivery') }}</dt><dd>{{ $quote['currency'] }} {{ $quote['delivery_charge'] }}</dd></div>
            <div class="flex justify-between gap-4 font-bold text-lg"><dt>{{ __('Total') }}</dt><dd>{{ $quote['currency'] }} {{ $quote['expected_total'] }}</dd></div>
        </dl>
        <form method="POST" enctype="multipart/form-data" action="{{ route('website.medicine.start') }}">
            @csrf
            <input type="hidden" name="order_request_id" value="{{ $quote['order_request_id'] }}">
            @if($quote['requires_prescription'] || $prescriptionReady)
                <label for="verified-pdf" class="block mb-2">{{ __('Prescription PDF (maximum 10 MB)') }}</label>
                @if($prescriptionReady)
                    <input type="file" id="verified-pdf" name="pdf" accept="application/pdf,.pdf" @if($quote['requires_prescription']) required @endif class="block w-full mb-4">
                    <p class="mb-4">{{ __('Stored privately before payment for review by the assigned pharmacy.') }}</p>
                @else
                    <p role="alert" class="mb-4">{{ __('Secure prescription upload is unavailable. Payment cannot proceed.') }}</p>
                @endif
            @endif
            <fieldset class="mb-5"><legend class="font-semibold mb-2">{{ __('Payment method') }}</legend>
                @if($cod)<label class="block p-3"><input type="radio" name="payment_type" value="COD" required> {{ __('Cash on delivery or collection') }}</label>@endif
                @if($online)<label class="block p-3"><input type="radio" name="payment_type" value="PAYSTACK" required> {{ __('Paystack hosted checkout') }}</label>@endif
            </fieldset>
            <p class="mb-4 text-sm">{{ __('Other medicine payment methods and discounts are not yet supported in verified checkout.') }}</p>
            <button type="submit" @disabled((!$cod&&!$online)||($quote['requires_prescription']&&!$prescriptionReady)) style="background:#087d76;color:white;border-radius:12px;padding:14px 20px">{{ __('Confirm quotation and continue') }}</button>
        </form>
        <a href="{{ route('website.medicine.checkout') }}" class="block mt-4 underline">{{ __('Change delivery or review again') }}</a>
    @elseif($pharmacy)
        <h2 class="text-xl font-semibold mb-3">{{ __('Delivery preferences') }}</h2>
        <form method="POST" action="{{ route('website.medicine.review') }}">
            @csrf
            <fieldset class="mb-4"><legend class="font-semibold">{{ __('Collection or delivery') }}</legend>
                <label class="block p-3"><input type="radio" name="shipping_at" value="Pharmacy" checked> {{ __('Collect from pharmacy') }}</label>
                @if($pharmacy->is_shipping==1)<label class="block p-3"><input type="radio" name="shipping_at" value="Home"> {{ __('Home delivery') }}</label>@endif
            </fieldset>
            @if($pharmacy->is_shipping==1)
                <label for="verified-address" class="block mb-2">{{ __('Saved address for home delivery') }}</label>
                <select id="verified-address" name="address_id" class="block w-full border p-3 mb-4">
                    <option value="">{{ __('Select saved address') }}</option>
                    @foreach($addresses as $address)<option value="{{ $address->id }}">{{ $address->address }}</option>@endforeach
                </select>
                <a href="{{ url('patient-address') }}" class="block mb-4 underline">{{ __('Manage saved addresses') }}</a>
            @endif
            <button type="submit" style="background:#087d76;color:white;border-radius:12px;padding:14px 20px">{{ __('Review verified total') }}</button>
        </form>
    @else
        <p>{{ __('There is no active cart. Visit the pharmacy directory to select medicines.') }}</p>
        <a href="{{ url('all-pharmacies') }}" class="block mt-4 underline">{{ __('Browse pharmacies') }}</a>
    @endif
    </div>
</section>
@endsection
