@extends('layouts.app')
@section('title', 'Day Report')
@section('content')
<div class="page-wrapper">
    <div class="content">
        <div class="page-header d-print-none">
            <div class="page-title"><h4>Day Report</h4></div>
            <div>
                <button class="btn btn-primary" onclick="window.print()">Print</button>
                @can('cash.history')
                    <a href="{{ route('cash-history') }}" class="btn btn-outline-secondary">Back</a>
                @endcan
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success d-print-none">{{ session('success') }}</div>
        @endif

        <div class="card" style="max-width: 640px;">
            <div class="card-body">
                <h5 class="mb-1">{{ $shop->shop_name ?? config('app.name') }}</h5>
                <div class="text-muted small mb-3">
                    Opened: {{ $session->opened_at->format('d M Y, h:i A') }} ({{ $session->opener?->name ?? '-' }})<br>
                    @if ($session->closed_at)
                        Closed: {{ $session->closed_at->format('d M Y, h:i A') }} ({{ $session->closer?->name ?? '-' }})
                    @else
                        <span class="badge bg-warning">Still open</span>
                    @endif
                </div>

                @include('partials.cash-summary', ['summary' => $summary, 'shop' => $shop])

                @unless ($session->isOpen())
                    <table class="table table-sm mt-3 mb-0">
                        <tr>
                            <td>Counted cash</td>
                            <td class="text-end">{{ $shop->money($session->counted_cash) }}</td>
                        </tr>
                        <tr class="fw-bold">
                            <td>Difference ({{ $session->differenceLabel() }})</td>
                            <td class="text-end {{ (float) $session->difference < 0 ? 'text-danger' : ((float) $session->difference > 0 ? 'text-success' : '') }}">
                                {{ $shop->money($session->difference) }}
                            </td>
                        </tr>
                    </table>
                    @if ($session->closing_note)
                        <p class="mt-3 mb-0"><strong>Note:</strong> {{ $session->closing_note }}</p>
                    @endif
                @endunless

                @if ($session->movements->isNotEmpty())
                    <h6 class="mt-4">Manual cash movements</h6>
                    <table class="table table-sm">
                        @foreach ($session->movements as $m)
                            <tr>
                                <td>{{ $m->moved_at->format('h:i A') }}</td>
                                <td>{{ $m->type === 'in' ? 'In' : 'Out' }}</td>
                                <td>{{ $m->reason }}</td>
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