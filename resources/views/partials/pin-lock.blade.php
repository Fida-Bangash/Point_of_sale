@auth
<form id="pin-lock-form" method="POST" action="{{ route('pin.lock') }}" class="position-fixed bottom-0 end-0 m-2" style="z-index: 1040">
    @csrf
    <button class="btn btn-dark btn-sm">Lock</button>
    <a href="{{ route('pin.manage') }}" class="btn btn-light btn-sm">PIN</a>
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