@extends('layouts.app')

@section('title', __('Updates'))

@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="page-title">
                <h4>{{ __('Software Update') }}</h4>
                <h6>{{ __('Check for new versions and install them') }}</h6>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <p class="mb-3">{!! __('Current version: <strong>:version</strong>', ['version' => e($version)]) !!}</p>

                @if ($status === 'checking')
                    <div class="alert alert-info">{{ __('Checking for updates, please wait...') }}</div>

                @elseif ($status === 'none')
                    <div class="alert alert-success" data-stay>{{ __('You are on the latest version.') }}</div>

                @elseif ($status === 'available')
                    <div class="alert alert-warning">
                        {{ __('A new version :new_version is available.', ['new_version' => $newVersion ? '(' . $newVersion . ')' : '']) }}
                    </div>
                    <form method="POST" action="{{ route('updates.download') }}">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ __('Download Update') }}</button>
                    </form>

                @elseif ($status === 'downloading')
                    <div class="alert alert-info">{{ __('Downloading the update, please wait...') }}</div>

                @elseif ($status === 'downloaded')
                    <div class="alert alert-success" data-stay>{{ __('The update is ready. The app will close and reopen to finish installing.') }}</div>
                    <form method="POST" action="{{ route('updates.install') }}">
                        @csrf
                        <button type="submit" class="btn btn-success">{{ __('Install Now') }}</button>
                    </form>

                @elseif ($status === 'error')
                    <div class="alert alert-danger" data-stay>{{ __('Could not check for updates. Please check your internet connection and try again.') }}</div>
                @endif

                @if (! in_array($status, ['checking', 'downloading', 'downloaded', 'available']))
                    <form method="POST" action="{{ route('updates.check') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">{{ __('Check for Updates') }}</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>

@if (in_array($status, ['checking', 'downloading']))
<script>
    // While checking or downloading, refresh the page every 4 seconds
    setTimeout(function () { window.location.reload(); }, 4000);
</script>
@endif
@endsection