@extends('layouts.app')
@section('title', __('Day Report'))
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header d-print-none">
            <div class="page-title"><h4>{{ __('Day Report') }}</h4></div>
            <div>
                <button class="btn btn-primary" onclick="window.print()">{{ __('Print') }}</button>
                @can('cash.history')
                    <a href="{{ route('cash-history') }}" class="btn btn-outline-secondary">{{ __('Back') }}</a>
                @endcan
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success d-print-none">{{ session('success') }}</div>
        @endif

        <div class="card" style="max-width: 900px;">
            <div class="card-body">
                <h5 class="mb-1">{{ $shop->shop_name ?? config('app.name') }}</h5>
                <div class="text-muted small mb-3">
                    {{ __('Opened: :opened_at (:opener)', ['opened_at' => $session->opened_at->translatedFormat('d M Y, h:i A'), 'opener' => $session->opener?->name ?? '-']) }}<br>
                    @if ($session->closed_at)
                        {{ __('Closed: :closed_at (:closer)', ['closed_at' => $session->closed_at->translatedFormat('d M Y, h:i A'), 'closer' => $session->closer?->name ?? '-']) }}
                    @else
                        <span class="badge bg-warning">{{ __('Still open') }}</span>
                    @endif
                </div>

                @include('partials.cash-summary', ['summary' => $summary, 'shop' => $shop])

                @unless ($session->isOpen())
                    <table class="table table-sm mt-3 mb-0">
                        <tr>
                            <td>{{ __('Counted cash') }}</td>
                            <td class="text-end">{{ $shop->money($session->counted_cash) }}</td>
                        </tr>
                        <tr class="{{ $session->adjustments->isEmpty() ? 'fw-bold' : '' }}">
                            <td>{{ $session->adjustments->isEmpty() ? __('Difference') : __('Difference at closing') }} ({{ $session->closingDifferenceLabel() }})</td>
                            <td class="text-end {{ (float) $session->difference < 0 ? 'text-danger' : ((float) $session->difference > 0 ? 'text-success' : '') }}">
                                {{ $shop->money($session->difference) }}
                            </td>
                        </tr>
                        @if ($session->adjustments->isNotEmpty())
                            <tr>
                                <td>{{ __('Corrections after closing') }}</td>
                                <td class="text-end">{{ $shop->money($session->adjustmentsTotal()) }}</td>
                            </tr>
                            <tr class="fw-bold">
                                <td>{{ __('Difference now (:difference_label)', ['difference_label' => $session->differenceLabel()]) }}</td>
                                <td class="text-end {{ $session->adjustedDifference() < 0 ? 'text-danger' : ($session->adjustedDifference() > 0 ? 'text-success' : '') }}">
                                    {{ $shop->money($session->adjustedDifference()) }}
                                </td>
                            </tr>
                        @endif
                    </table>
                    @if ($session->closing_note)
                        <p class="mt-3 mb-0"><strong>{{ __('Note') }}:</strong> {{ $session->closing_note }}</p>
                    @endif
                @endunless

                @unless ($session->isOpen())
                    @if ($session->adjustments->isNotEmpty())
                        <h6 class="mt-4">{{ __('Corrections after closing') }}</h6>
                        <table class="table table-sm">
                            @foreach ($session->adjustments as $a)
                                <tr>
                                    <td>{{ $a->adjusted_at->translatedFormat('d M Y, h:i A') }}</td>
                                    <td>{{ $a->user?->name ?? '-' }}</td>
                                    <td>{{ \App\Support\Language::note($a->reason) }}</td>
                                    <td class="text-end {{ (float) $a->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $shop->money($a->amount) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    @endif

                    @can('cash.adjust')
                        <form method="POST" action="{{ route('cash-sessions.adjust', $session) }}" class="d-print-none mt-3 border rounded p-3">
                            @csrf
                            <h6 class="mb-1">{{ __('Correct this day') }}</h6>
                            <p class="text-muted small mb-2">{{ __('The closed day is never edited. Enter + if cash turned up, - if more cash is missing.') }}</p>
                            @error('amount') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('reason') <div class="text-danger small">{{ $message }}</div> @enderror
                            <div class="row g-2">
                                <div class="col-md-3"><input type="number" step="0.01" name="amount" class="form-control" placeholder="{{ __('Amount (+/-)') }}" value="{{ old('amount') }}" required></div>
                                <div class="col-md-6"><input type="text" name="reason" maxlength="255" class="form-control" placeholder="{{ __('Reason (required)') }}" value="{{ old('reason') }}" required></div>
                                <div class="col-md-3"><button class="btn btn-outline-primary w-100">{{ __('Save correction') }}</button></div>
                            </div>
                        </form>
                    @endcan
                @endunless

                @include('partials.cash-breakdown', ['cashiers' => $cashiers, 'payments' => $payments, 'shop' => $shop])

                @if ($session->movements->isNotEmpty())
                    <h6 class="mt-4">{{ __('Manual cash movements') }}</h6>
                    <table class="table table-sm">
                        @foreach ($session->movements as $m)
                            <tr>
                                <td>{{ $m->moved_at->format('h:i A') }}</td>
                                <td>{{ $m->type === 'in' ? __('In') : __('Out') }}</td>
                                <td>{{ \App\Support\Language::note($m->reason) }}</td>
                                <td class="text-end">{{ $shop->money($m->amount) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection