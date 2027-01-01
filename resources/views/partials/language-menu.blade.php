{{-- Choose the language; remembered for this user on this PC. In the header, and on the sign-in and PIN pages ($plain). --}}
@php $now = app()->getLocale(); @endphp
@if($plain ?? false)
{{-- The buttons send #language-form, which the page places outside its own form (a form cannot stand inside another). --}}
<details class="lang-pick {{ $class ?? '' }}">
    <summary aria-label="{{ __('Language') }}: {{ \App\Support\Language::ALL[$now] ?? 'English' }}">
        <i class="fas fa-globe" aria-hidden="true"></i><span>{{ \App\Support\Language::ALL[$now] ?? 'English' }}</span><i class="fas fa-chevron-down" aria-hidden="true"></i>
    </summary>
    <div class="lang-pick-list">
        @foreach(\App\Support\Language::ALL as $code => $name)
        <button form="language-form" name="language" value="{{ $code }}" @if($now === $code) aria-current="true" @endif><span>{{ $name }}</span>@if($now === $code)<i class="fas fa-check" aria-hidden="true"></i>@endif</button>
        @endforeach
    </div>
</details>
<script>
    (function () {
        var pick = document.querySelector('.lang-pick');
        document.addEventListener('click', function (e) { if (!pick.contains(e.target)) { pick.open = false; } });
        pick.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && pick.open) { pick.open = false; pick.querySelector('summary').focus(); }
        });
    })();
</script>
@else
<li class="nav-item nav-item-box dropdown language-menu">
    <a href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="{{ __('Language') }}" aria-label="{{ __('Language') }}"><i data-feather="globe"></i></a>
    <form method="POST" action="{{ route('language.update') }}" class="dropdown-menu dropdown-menu-end">
        @csrf
        @foreach(\App\Support\Language::ALL as $code => $name)
        <button name="language" value="{{ $code }}" class="dropdown-item {{ $now === $code ? 'active' : '' }}" @if($now === $code) aria-current="true" @endif>{{ $name }}</button>
        @endforeach
    </form>
</li>
@endif
