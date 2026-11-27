<p style="margin:0 0 4px;font-weight:bold;color:#172d38;">{{ $heading }}</p>
<div style="padding-bottom:12px;">
    @foreach ([$address->company_name, $address->name, ...preg_split('/\R/u', (string) $address->address)] as $line)
        @if (filled($line))
            <div>{{ $line }}</div>
        @endif
    @endforeach
    <div>{{ implode(', ', array_filter([$address->city, $address->state], 'filled')) }} {{ $address->postcode }}</div>
    @if (filled($address->country))
        <div>{{ core()->countryName($address->country) ?: $address->country }}</div>
    @endif
    @if (filled($address->phone))
        <div>{{ __($labels . 'contact') }}: <a href="tel:{{ $address->phone }}" style="color:#394e59;"><span dir="ltr">{{ $address->phone }}</span></a></div>
    @endif
</div>
