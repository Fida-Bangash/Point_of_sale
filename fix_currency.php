<?php

$files = [
    'partials/product-form' => [
        "'Profit per unit: Rs ' +" => "'Profit per unit: ' + @json(\$currency) + ' ' +",
        '(Rs)' => '({{ $currency }})',
    ],
    'pages/tax-rates' => [
        "'Rs ' +" => "@json(\$currency) + ' ' +",
        'Rs ' => '{{ $currency }} ',
    ],
    'pages/product-details' => ['>Rs ' => '>{{ $currency }} '],
    'pages/rates'           => ['by Rs<' => 'by {{ $currency }}<'],
    'pages/printer-test'    => ['>Rs ' => '>{{ $currency }} '],
];

$header = "@php \$currency = \\App\\Models\\ShopSetting::current()->currency_symbol ?: 'Rs'; @endphp\n";

foreach ($files as $name => $replacements) {
    $path = __DIR__ . "/resources/views/{$name}.blade.php";
    $content = file_get_contents($path);

    if (str_contains($content, '$currency =')) {
        continue;
    }

    file_put_contents($path, $header . strtr($content, $replacements));
    echo "Updated: {$name}\n";
}