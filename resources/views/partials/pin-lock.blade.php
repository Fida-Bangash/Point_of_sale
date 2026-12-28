@auth
{{-- Sent by the lock button in the header and by the idle timer below --}}
<form id="pin-lock-form" method="POST" action="{{ route('pin.lock') }}" class="d-none">@csrf</form>

@if (! request()->routeIs('pos') && auth()->user()->canLockScreen())
<script>
    (() => {
        let timer;
        const reset = () => {
            clearTimeout(timer);
            timer = setTimeout(() => document.getElementById('pin-lock-form').submit(), 5 * 60 * 1000);
        };
        ['mousemove', 'keydown', 'click', 'touchstart'].forEach(e => document.addEventListener(e, reset));
        reset();
    })();
</script>
@endif
@endauth