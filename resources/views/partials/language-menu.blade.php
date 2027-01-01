{{-- Choose the language; remembered for this user on this PC. In the header, and on the sign-in and PIN pages ($plain). --}}
@php $now = app()->getLocale(); @endphp
@if($plain ?? false)
<form method="POST" action="{{ route('language.update') }}" style="text-align: center; margin: 14px 0;">
    @csrf
    <select name="language" aria-label="{{ __('Language') }}" onchange="this.form.submit()"
            style="padding: 7px 12px; border: 1px solid #cbd2df; border-radius: 10px; background: #fff; color: #0e1628; font-size: 13px;">
        @foreach(\App\Support\Language::ALL as $code => $name)
        <option value="{{ $code }}" @selected($now === $code)>{{ $name }}</option>
        @endforeach
    </select>
</form>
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
