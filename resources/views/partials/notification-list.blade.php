@forelse($items as $n)
<li class="notification-message">
    <a href="{{ route('notifications.open', $n['key']) }}" class="noti-row {{ $n['unread'] ? 'is-unread' : '' }}">
        <span class="noti-icon is-{{ $n['tone'] }}" aria-hidden="true"><i data-feather="{{ $n['icon'] }}"></i></span>
        <span class="noti-body">
            <span class="noti-title">{{ $n['title'] }}</span>
            <span class="noti-details">{{ $n['text'] }}</span>
            @if($n['at'])<span class="notification-time">{{ \Illuminate\Support\Carbon::parse($n['at'])->diffForHumans() }}</span>@endif
        </span>
        @if($n['unread'])<span class="noti-dot" title="{{ __('Unread') }}"><span class="visually-hidden">{{ __('Unread') }}</span></span>@endif
    </a>
</li>
@empty
<li class="noti-empty"><i data-feather="check-circle"></i>{{ __('No notifications. Everything is fine.') }}</li>
@endforelse
