@php $mine = $m->sender_uuid === auth()->user()->uuid; @endphp
<div class="msg {{ $mine ? 'is-mine' : '' }}">
    @if($showName && ! $mine)<span class="msg-name">{{ $m->sender_name }}</span>@endif
    <p dir="auto">{{ $m->body }}</p>
    <time datetime="{{ $m->sent_at->toIso8601String() }}">{{ $m->sent_at->isToday() ? $m->sent_at->format('h:i A') : $m->sent_at->format('d M, h:i A') }}</time>
</div>
