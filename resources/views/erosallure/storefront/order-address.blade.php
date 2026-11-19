<address class="ea-order-address">
    @if ($address->company_name)
        <span>{{ $address->company_name }}</span>
    @endif
    <strong>{{ $address->name }}</strong>
    <span class="ea-order-address-lines">{{ $address->address }}</span>
    <span>{{ $address->city }}{{ $address->state ? ', '.$address->state : '' }} {{ $address->postcode }}</span>
    <span>{{ core()->countryName($address->country) }}</span>
    @if ($address->phone)
        <span>{{ $address->phone }}</span>
    @endif
</address>
