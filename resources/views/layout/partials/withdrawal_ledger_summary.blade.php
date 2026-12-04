<div class="card mb-3">
    <div class="card-header"><h4>{{ __('Withdrawal ledger — all time') }}</h4></div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-7">{{ __('Available for withdrawal') }}</dt>
            <dd class="col-sm-5">{{ $ledgerSummary['available'] === null ? __('Unavailable — reconciliation required') : $currency.number_format($ledgerSummary['available'],2) }}</dd>
            <dt class="col-sm-7">{{ __('Pending and approved requests') }}</dt>
            <dd class="col-sm-5">{{ $currency.number_format($ledgerSummary['reserved'],2) }}</dd>
            <dt class="col-sm-7">{{ __('Recorded external payouts (new ledger)') }}</dt>
            <dd class="col-sm-5">{{ $ledgerSummary['recorded'] === null ? __('Unavailable') : $currency.number_format($ledgerSummary['recorded'],2) }}</dd>
            <dt class="col-sm-7">{{ __('Historical paid requests without ledger record') }}</dt>
            <dd class="col-sm-5">{{ $ledgerSummary['unreconciled'] ?? __('Unavailable') }}</dd>
        </dl>
        <p class="small text-muted mb-0">{{ __('The legacy tables below are historical activity only; they are not verified payable balances and must not be used to authorize transfers.') }}</p>
    </div>
</div>
