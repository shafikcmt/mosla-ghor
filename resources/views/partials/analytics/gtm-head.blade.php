{{--
    Google Tag Manager — head snippet (official container code). Include IMMEDIATELY after the opening <head>.
    Container id: config('services.gtm.container_id'); empty = off. GA4 lives inside GTM (no Measurement ID here).
    The first <script> only describes the page (no "event" key → it fires nothing, so page_view is not doubled).
--}}
@if(\App\Support\Gtm::active())
<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push(@json(\App\Support\Gtm::pageContext($gtmPageType ?? null)));</script>
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','{{ \App\Support\Gtm::containerId() }}');</script>
<!-- End Google Tag Manager -->
@endif
