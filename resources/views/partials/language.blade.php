{{-- __() for the page's scripts: __('Save'), __(':count items', { count: 3 }). Goes in the head, before other scripts. --}}
<script>
window.__ = function (text, values) {
    var out = (window.I18N && window.I18N[text]) || text;
    if (!values) return out;
    return out.replace(/:([a-z][a-z0-9_]*)/g, function (all, name) { return name in values ? String(values[name]) : all; });
};
</script>
@if(app()->getLocale() !== \App\Support\Language::DEFAULT)
<script src="{{ route('language.script', app()->getLocale()) }}?v={{ @filemtime(lang_path(app()->getLocale() . '.json')) }}"></script>
@endif
