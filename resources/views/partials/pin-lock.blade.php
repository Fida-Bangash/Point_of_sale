@auth
<form id="pin-lock-form" method="POST" action="{{ route('pin.lock') }}" class="pin-dock">
    @csrf
    <button title="Lock screen"><i class="fas fa-lock"></i> Lock</button>
    <a href="{{ route('pin.manage') }}" title="PIN settings"><i class="fas fa-key"></i> PIN</a>
</form>

@unless (request()->routeIs('pos'))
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
@endunless
@endauth