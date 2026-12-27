{{--
    GTM data layer events built on the server for this page (view_item, begin_checkout, purchase, and
    login / sign_up / contact_form_submit flashed from the previous request) + the browser helper for
    cart / search / click events. Include just before </body> on storefront shells.
    ecommerce is cleared before each e-commerce push (GA4 recommendation) so objects never leak between events.
--}}
@if(\App\Support\Gtm::active())
@php $gtmEvents = \App\Support\Gtm::events(); @endphp
<script>
window.MoslaGtmConfig = @json(['currency' => \App\Support\Gtm::CURRENCY]);
(function (events) {
    window.dataLayer = window.dataLayer || [];
    events.forEach(function (e) {
        if (e && e.ecommerce) window.dataLayer.push({ ecommerce: null });
        window.dataLayer.push(e);
    });
})(@json($gtmEvents, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE));
</script>
<script src="{{ asset('js/mosla-datalayer.js') }}?v={{ @filemtime(public_path('js/mosla-datalayer.js')) }}" defer></script>
@endif
