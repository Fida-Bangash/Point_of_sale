<link rel="icon" type="image/svg+xml" href="{{ asset('assets/img/smartbiz/brand-icon.svg') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/img/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/bootstrap-datetimepicker.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/animate.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/fontawesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/plugins/fontawesome/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}?v={{ @filemtime(public_path('assets/css/style.css')) }}">
    {{-- One design over the theme for every page (colours, type, cards, tables, forms) --}}
    <link rel="stylesheet" href="{{ asset('assets/css/pos-pro.css') }}?v={{ @filemtime(public_path('assets/css/pos-pro.css')) }}">
        @include('partials.zoom')
    @include('partials.auto-dismiss')
