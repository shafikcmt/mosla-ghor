{{-- Date / month filter fields for an admin list form. Needs $dates (App\Support\DateFilter). --}}
<span class="inline-flex flex-wrap items-center gap-1.5" x-data="{ period: @js($dates->period) }">
    <select name="period" x-model="period" aria-label="তারিখ / মাস"
            @change="if (period !== 'custom') $el.form.submit()"
            class="text-sm border border-gray-300 rounded px-3 py-1.5 bg-white focus:outline-none focus:ring-1 focus:ring-gray-400">
        <option value="">সব তারিখ</option>
        @foreach(\App\Support\DateFilter::PRESETS as $key => $label)
        <option value="{{ $key }}" @selected($dates->period === $key)>{{ $label }}</option>
        @endforeach
        <optgroup label="মাস">
            @foreach($dates->months() as $key => $label)
            <option value="{{ $key }}" @selected($dates->period === $key)>{{ $label }}</option>
            @endforeach
        </optgroup>
        <option value="custom" @selected($dates->period === 'custom')>নিজে তারিখ দিন…</option>
    </select>
    <span class="inline-flex items-center gap-1.5" x-show="period === 'custom'" @if($dates->period !== 'custom') style="display:none" @endif>
        <input type="date" name="from" aria-label="শুরুর তারিখ" :disabled="period !== 'custom'"
               value="{{ $dates->period === 'custom' ? $dates->from?->toDateString() : '' }}"
               class="text-sm border border-gray-300 rounded px-3 py-1.5">
        <span class="text-xs text-gray-500">থেকে</span>
        <input type="date" name="to" aria-label="শেষ তারিখ" :disabled="period !== 'custom'"
               value="{{ $dates->period === 'custom' ? $dates->to?->toDateString() : '' }}"
               class="text-sm border border-gray-300 rounded px-3 py-1.5">
    </span>
</span>
