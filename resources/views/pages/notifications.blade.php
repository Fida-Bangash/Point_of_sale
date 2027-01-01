@extends('layouts.app')

@section('content')
<div class="page-wrapper"><div class="content">
    <div class="page-header">
        <div class="page-title">
            <h4>{{ __('Notifications') }}</h4>
            <h6>{{ __('What needs attention now, and what happened in the last 7 days') }}</h6>
        </div>
        @if(collect($items)->contains('unread', true))
        <form method="POST" action="{{ route('notifications.read') }}">@csrf<button class="btn btn-primary">{{ __('Mark all as read') }}</button></form>
        @endif
    </div>
    <div class="card"><div class="card-body p-0 notifications is-page">
        <ul class="notification-list">@include('partials.notification-list')</ul>
    </div></div>
</div></div>
@endsection
