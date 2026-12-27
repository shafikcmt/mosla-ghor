{{-- Web fonts load without blocking the first paint; text shows in a system font until they arrive. --}}
@php $fontsHref = 'https://fonts.googleapis.com/css2?family=Noto+Serif+Bengali:wght@400;600;700&family=Noto+Sans+Bengali:wght@300;400;500;600&display=swap'; @endphp
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="{{ $fontsHref }}" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="{{ $fontsHref }}"></noscript>
