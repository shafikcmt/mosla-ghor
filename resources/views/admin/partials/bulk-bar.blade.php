{{-- Tick rows and act on them together. Usage: @include('admin.partials.bulk-bar', ['list' => 'products'])
     and data-bulk-id="{{ $row->id }}" on each <tr>; public/js/admin-bulk.js adds the checkboxes.
     Optional data-bulk-warn on a row: named in the question before deleting. --}}
@php $bulkActions = \App\Http\Controllers\Admin\BulkActionController::actions($list); @endphp
<form method="POST" action="{{ route('admin.bulk', $list) }}" class="ad-bulk" data-bulk hidden>
    @csrf
    <strong><span data-bulk-count>0</span>টি নির্বাচিত</strong>
    <select name="action" aria-label="একসাথে কী করবেন">
        <option value="">একসাথে কী করবেন?</option>
        @foreach(\Illuminate\Support\Arr::except($bulkActions, 'delete') as $key => $label)
        <option value="{{ $key }}">{{ $label }}</option>
        @endforeach
    </select>
    <button type="submit" class="ad-bulk-go">প্রয়োগ করুন</button>
    @isset($bulkActions['delete'])
    @if($list === 'orders')<input type="text" name="delete_reason" maxlength="500" placeholder="মুছার কারণ (ঐচ্ছিক)" aria-label="মুছার কারণ">@endif
    <button type="submit" class="ad-bulk-del" data-bulk-action="delete">🗑 {{ $bulkActions['delete'] }}</button>
    @endisset
    <button type="button" class="ad-bulk-clear" data-bulk-clear>বাছাই বাদ দিন</button>
</form>
<script defer src="{{ asset('js/admin-bulk.js') }}?v={{ @filemtime(public_path('js/admin-bulk.js')) }}"></script>
