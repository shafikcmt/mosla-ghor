{{-- Google Tag Manager (noscript) — include IMMEDIATELY after the opening <body>. --}}
@if(\App\Support\Gtm::active())
<!-- Google Tag Manager (noscript) -->
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ \App\Support\Gtm::containerId() }}"
height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<!-- End Google Tag Manager (noscript) -->
@endif
