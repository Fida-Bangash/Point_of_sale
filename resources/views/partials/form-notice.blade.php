{{-- Why a popup form was not saved. Put it above the form, inside the modal body.
     $what: what is being saved ("Category"). $title: optional heading. --}}
@php
    // One mistake, one message: when the name is wrong, the slug made from it is not mentioned as well.
    $noticeErrors = collect($errors->getMessages())
        ->when($errors->has('name'), fn ($fields) => $fields->forget('slug'));
@endphp
<div class="form-notice" role="alert">
    <span class="form-notice-icon" aria-hidden="true"><i class="fas fa-exclamation"></i></span>
    <div class="form-notice-text">
        <strong>{{ $title ?? __(':what not saved', ['what' => __($what)]) }}</strong>
        @foreach ($noticeErrors->flatten() as $message)
            <p>{{ $message }}</p>
        @endforeach
    </div>
    <button type="button" class="form-notice-close" aria-label="{{ __('Close message') }}"><i class="fas fa-times"></i></button>
</div>
<script>
    // Mark the wrong fields; a field is cleared when it is edited, everything when the popup closes.
    document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById(@json(old('_form')));
        if (!modal) return;

        var notice = modal.querySelector('.form-notice');
        var fields = @json($noticeErrors->keys()).map(function (name) { return modal.querySelector('input[name="' + name + '"]'); }).filter(Boolean);

        fields.forEach(function (field) {
            field.classList.add('is-invalid');
            field.setAttribute('aria-invalid', 'true');
            field.addEventListener('input', function () { unmark(field); });
        });

        function unmark(field) { field.classList.remove('is-invalid'); field.removeAttribute('aria-invalid'); }

        notice.querySelector('.form-notice-close').addEventListener('click', function () { notice.remove(); });
        modal.addEventListener('shown.bs.modal', function () { if (fields[0]) { fields[0].focus(); fields[0].select(); } }, { once: true });
        modal.addEventListener('hidden.bs.modal', function () { notice.remove(); fields.forEach(unmark); }, { once: true });
    });
</script>
