{{-- "প্রিমিয়াম কাজুবাদাম (Premium Cashew Nuts)" → Bangla name, with the English name small below it. --}}
@php preg_match('/^(.+?)\s*\(([^()]+)\)\s*(.*)$/u', (string) $name, $nameParts); @endphp
<span class="ad-name" title="{{ $name }}">{{ $nameParts ? trim($nameParts[1].' '.$nameParts[3]) : $name }}</span>
@if($nameParts)<span class="ad-sub" title="{{ $name }}">{{ $nameParts[2] }}</span>@endif
