<script>
(() => {
    const currencies = {
        PKR: 'Rs', USD: '$', AED: 'AED', SAR: 'SAR', GBP: '£',
        EUR: '€', CNY: '¥', INR: '₹', AFN: '؋',
    };
    const symbol = document.querySelector('[name=currency_symbol]');
    const code = document.querySelector('[name=currency_code]');
    if (!symbol || !code) return;

    const select = document.createElement('select');
    select.className = 'form-select mb-2';
    select.add(new Option(__('Choose currency'), ''));
    Object.entries(currencies).forEach(([key, value]) => select.add(new Option(`${key} (${value})`, key)));
    select.value = currencies[code.value] ? code.value : '';

    select.addEventListener('change', () => {
        if (!select.value) return;
        code.value = select.value;
        symbol.value = currencies[select.value];
    });

    symbol.before(select);
})();
</script>