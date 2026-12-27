{{-- Business details on the legal/about pages. Empty ones are invisible to visitors; a signed-in admin sees a reminder. --}}
@php
    $bizRows    = \App\Support\StoreSettings::business();
    $bizMissing = \App\Support\StoreSettings::missingBusiness();
@endphp
@if($bizRows || $bizMissing)
<section id="business-info">
    <h2>ব্যবসার তথ্য / Business information</h2>
    @if($bizRows)
    <ul>
        @foreach($bizRows as $key => $row)
        <li>{{ $row['label'] }}: @if($key === 'business_email')<a href="mailto:{{ $row['value'] }}">{{ $row['value'] }}</a>@else{{ $row['value'] }}@endif</li>
        @endforeach
    </ul>
    @endif
    @if($bizMissing)
    @include('partials.storefront.admin-todo', ['todo' => implode(', ', $bizMissing), 'todoUrl' => route('admin.store-settings.index')])
    @endif
</section>
@endif
