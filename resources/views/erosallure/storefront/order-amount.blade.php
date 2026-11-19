@if (in_array($display, ['including_tax', 'both']))
    <span>{{ core()->formatPrice($includingTax ?? $amount, $currency) }}</span>
    <small class="ea-order-tax-label">@lang('erosallure.order-success.incl-tax')</small>
    @if ($display === 'both')
        <small class="ea-order-excl-tax">{{ core()->formatPrice($amount, $currency) }} @lang('erosallure.order-success.excl-tax')</small>
    @endif
@else
    <span>{{ core()->formatPrice($amount, $currency) }}</span>
@endif
