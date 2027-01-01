@extends('layouts.app')

@section('content')
<div class="page-wrapper msg-page"><div class="content">
    <div class="page-header"><div class="page-title">
        <h4>{{ __('Messages') }}</h4>
        <h6>{{ __('Write to one person or to the whole shop') }}</h6>
    </div></div>

    <div class="card msg-box">
        <nav class="msg-people" aria-label="{{ __('People') }}">
            @foreach($contacts as $c)
            <a href="{{ route('messages', ['with' => $c->peer]) }}" class="{{ $c->peer === $peer ? 'active' : '' }}" data-peer="{{ $c->peer }}" @if($c->peer === $peer) aria-current="page" @endif>
                <span class="user-initials" aria-hidden="true">@if($c->initials){{ $c->initials }}@else<i data-feather="users"></i>@endif</span>
                <span class="msg-who"><strong>{{ $c->name }}</strong><small>{{ $c->last ? Str::limit($c->last->body, 40) : $c->role }}</small></span>
                <span class="msg-count" @if(! $c->unread) hidden @endif>{{ $c->unread }}</span>
            </a>
            @endforeach
        </nav>

        <section class="msg-talk" aria-label="{{ __('Conversation with :current', ['current' => $current->name]) }}">
            <header><strong>{{ $current->name }}</strong><small>{{ $current->role }}</small></header>
            <div class="msg-list" id="msg-list" role="log" tabindex="0">
                @foreach($messages as $m)@include('partials.message-bubble', ['showName' => $peer === 'all'])@endforeach
                @if($messages->isEmpty())<p class="msg-none" id="msg-none">{{ __('No messages yet.') }}</p>@endif
            </div>
            @if($current->active)
            <form id="msg-form">
                <textarea id="msg-body" rows="1" maxlength="1000" dir="auto" placeholder="{{ __('Write a message') }}" aria-label="{{ __('Message') }}" required autofocus></textarea>
                <button class="btn btn-primary" id="msg-send">{{ __('Send') }}</button>
            </form>
            <p class="msg-error" id="msg-error" role="alert" hidden></p>
            @endif
        </section>
    </div>
</div></div>
@endsection

@push('scripts_after')
<script>
(function () {
    var list = document.getElementById('msg-list'), form = document.getElementById('msg-form'), body = document.getElementById('msg-body');
    var error = document.getElementById('msg-error'), send = document.getElementById('msg-send');
    var peer = @json($peer), last = {{ $lastId }}, loading = null;
    var CSRF = document.querySelector('meta[name=csrf-token]').content;

    function down() { list.scrollTop = list.scrollHeight; }
    down();

    async function load() {
        var res = await fetch('{{ route('messages.fresh') }}?' + new URLSearchParams({ with: peer, after: last }), { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        var data = await res.json();
        if (data.html) {
            var atEnd = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
            document.getElementById('msg-none')?.remove();
            list.insertAdjacentHTML('beforeend', data.html);
            last = data.last;
            if (atEnd) down();
        }
        document.querySelectorAll('.msg-people a').forEach(function (a) {
            var n = data.unread[a.dataset.peer] || 0, badge = a.querySelector('.msg-count');
            badge.textContent = n;
            badge.hidden = !n;
        });
    }
    // One request at a time, so a message is never added twice
    function refresh() { return loading || (loading = load().catch(function () {}).finally(function () { loading = null; })); }

    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (!body.value.trim() || send.disabled) return;
            send.disabled = true;
            error.hidden = true;
            try {
                var res = await fetch('{{ route('messages.store') }}', {
                    method: 'POST', body: JSON.stringify({ to: peer, body: body.value }),
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF }
                });
                if (!res.ok) throw new Error((await res.json().catch(function () { return {}; })).message || '');
                body.value = '';
                if (loading) await loading;
                await refresh();
                down();
                window.syncNow && window.syncNow();   // on its way to the other PCs straight away
            } catch (e) {
                error.textContent = e.message && !/fetch/i.test(e.message) ? e.message : __('The message was not sent. Please try again.');
                error.hidden = false;
            }
            send.disabled = false;
            body.focus();
        });
        body.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
        });
    }

    // While this page is open, new messages are fetched more often than the usual once a minute
    setInterval(function () { if (!document.hidden) refresh(); }, 10 * 1000);
    setInterval(function () { if (!document.hidden && window.syncNow) window.syncNow(); }, 30 * 1000);
})();
</script>
@endpush
