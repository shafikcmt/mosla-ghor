@php $fbRows = \App\Support\StoreSettings::business(); @endphp
@if($fbRows)
<address class="not-italic text-center text-xs text-green-300 leading-relaxed">
    @foreach($fbRows as $key => $row)
    <span class="block">{{ $row['label'] }}: @if($key === 'business_email')<a href="mailto:{{ $row['value'] }}" class="hover:text-[#c9a227]">{{ $row['value'] }}</a>@else{{ $row['value'] }}@endif</span>
    @endforeach
</address>
@endif
@if($fbMissing = \App\Support\StoreSettings::missingBusiness())
@include('partials.storefront.admin-todo', ['todo' => implode(', ', $fbMissing), 'todoUrl' => route('admin.store-settings.index')])
@endif
