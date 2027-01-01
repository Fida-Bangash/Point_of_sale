{{-- Add / edit one money account. $account is null when adding. --}}
@php($isEdit = isset($account) && $account)
<form method="POST" action="{{ $isEdit ? route('accounts.update', $account) : route('accounts.store') }}">
    @csrf
    @if ($isEdit) @method('PUT') @endif

    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label">{{ __('Name') }}</label>
            <input type="text" name="name" maxlength="100" class="form-control"
                   value="{{ old('name', $account->name ?? '') }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">{{ __('Type') }}</label>
            <select name="type" class="form-select" required>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" @selected(old('type', $account->type ?? 'bank') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label">{{ __('Opening balance') }}</label>
            <input type="number" step="0.01" name="opening_balance" class="form-control"
                   value="{{ old('opening_balance', $account->opening_balance ?? 0) }}" required>
        </div>
        <div class="col-md-2 d-flex align-items-end">
            <div class="form-check mb-2">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input" type="checkbox" name="is_active" value="1"
                       id="active-{{ $account->id ?? 'new' }}" @checked(old('is_active', $account->is_active ?? true))>
                <label class="form-check-label" for="active-{{ $account->id ?? 'new' }}">{{ __('Active') }}</label>
            </div>
        </div>
    </div>

    <div class="mt-2">
        @if (! $isEdit || ($account->ownMethod() && $account->type !== 'cash'))
            <div class="alert alert-info small py-2 mb-2">
                {{ __(':account can be chosen by its own name when a payment is taken. Nothing needs to be ticked for that.', ['account' => $isEdit ? $account->name : __('A new bank or wallet')]) }}
            </div>
        @endif
        <label class="form-label mb-1">{{ __('Also count these payments here') }} <span class="text-muted fw-normal">{{ __('(optional)') }}</span></label>
        <div class="d-flex flex-wrap gap-3">
            @php($selected = old('methods', $isEdit ? $account->methodList() : []))
            @foreach ($methods as $key => $label)
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="methods[]" value="{{ $key }}"
                           id="m-{{ $account->id ?? 'new' }}-{{ $key }}" @checked(in_array($key, $selected, true))>
                    <label class="form-check-label" for="m-{{ $account->id ?? 'new' }}-{{ $key }}">{{ $label }}</label>
                </div>
            @endforeach
        </div>
        <div class="form-text">{{ __('Sales and customer payments taken with a ticked method are counted in this account automatically. A method belongs to one account only.') }}@if ($isEdit) {{ __('Removing a tick also takes the earlier payments of that method out of this balance.') }}@endif</div>
    </div>

    <button class="btn btn-primary mt-3">{{ $isEdit ? __('Save changes') : __('Add account') }}</button>
</form>
