
{{-- Calculator Button --}}
<li class="nav-item nav-item-box">
    <a href="javascript:void(0);"
       data-bs-toggle="modal"
       data-bs-target="#calculator"
       title="{{ __('Calculator') }}"
       class="calc-trigger">
        <i class="fas fa-calculator"></i>
    </a>
</li>

{{-- Calculator Modal --}}
<div class="modal fade" id="calculator" tabindex="-1"
     aria-labelledby="calc-title" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered" style="max-width: 340px">
        <div class="modal-content calc-card">

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 text-white" id="calc-title">
                    <i class="fas fa-calculator me-2 calc-gold"></i>
                    {{ __('Calculator') }}
                </h5>

                <button type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal"
                        aria-label="{{ __('Close') }}">
                </button>
            </div>

            <input type="text"
                   id="calc-display"
                   class="calc-display"
                   value="0"
                   readonly
                   aria-label="{{ __('Calculator display') }}">

            <div class="calc-grid">
                @foreach (['C', '⌫', '%', '÷', '7', '8', '9', '×', '4', '5', '6', '−', '1', '2', '3', '+', '00', '0', '.', '='] as $key)
                    <button type="button"
                            data-key="{{ $key }}"
                            @class([
                                'calc-key',
                                'calc-func' => in_array($key, ['C', '⌫', '%']),
                                'calc-op' => in_array($key, ['÷', '×', '−', '+']),
                                'calc-equal' => $key === '=',
                            ])>
                        {{ $key }}
                    </button>
                @endforeach
            </div>

        </div>
    </div>
</div>

{{-- Calculator Styles --}}
<style>
  .calc-trigger i {
    color: inherit !important;
    font-size: 18px;
}

    .calc-gold {
        color: #e0b15e;
    }

    .calc-card {
        background: #111827;
        border: 0;
        border-radius: 20px;
        padding: 20px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, .4);
    }

    .calc-display {
        width: 100%;
        background: #1f2937;
        color: #fff;
        border: 0;
        border-radius: 14px;
        padding: 16px;
        margin-bottom: 14px;
        font-size: 34px;
        font-weight: 600;
        text-align: right;
        outline: 0;
    }

    .calc-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
    }

    .calc-key {
        height: 56px;
        border: 0;
        border-radius: 14px;
        background: #374151;
        color: #fff;
        font-size: 20px;
        font-weight: 600;
        transition: transform .08s, filter .15s;
        cursor: pointer;
    }

    .calc-key:hover {
        filter: brightness(1.2);
    }

    .calc-key:active {
        transform: scale(.95);
    }

    .calc-func {
        background: #4b5563;
        color: #fcd34d;
    }

    .calc-op {
        background: #3f3524;
        color: #e0b15e;
    }

    .calc-equal {
        background: #8a6420;
        color: #fff;
    }

    @media (max-width: 380px) {
        .calc-card {
            padding: 14px;
        }

        .calc-grid {
            gap: 7px;
        }

        .calc-key {
            height: 50px;
        }

        .calc-display {
            font-size: 28px;
        }
    }
</style>

{{-- Calculator Script --}}
<script>
(() => {
    const box = document.getElementById('calculator');

    if (!box || box.dataset.initialized === 'true') {
        return;
    }

    document.body.appendChild(box);
    box.dataset.initialized = 'true';

    const display = box.querySelector('#calc-display');

    const operators = ['+', '−', '×', '÷'];

    let expression = '';
    let current = '0';
    let fresh = false;
    let lastOperator = null;
    let lastOperand = null;

    const format = number => {
        if (!Number.isFinite(number)) {
            return __('Error');
        }

        if (Object.is(number, -0)) {
            number = 0;
        }

        return String(Number(number.toPrecision(12)));
    };

    const updateDisplay = () => {
        display.value = current;
    };

    const reset = () => {
        expression = '';
        current = '0';
        fresh = false;
        lastOperator = null;
        lastOperand = null;
        updateDisplay();
    };

    const evaluate = input => {
        const tokens = input.match(/\d*\.?\d+|[+−×÷]/g);

        if (!tokens || tokens.join('') !== input) {
            throw new Error('Invalid expression');
        }

        const values = [];
        const ops = [];

        const priority = op =>
            ['×', '÷'].includes(op) ? 2 : 1;

        const calculateStep = () => {
            const b = values.pop();
            const a = values.pop();
            const op = ops.pop();

            let result;

            switch (op) {
                case '+':
                    result = a + b;
                    break;

                case '−':
                    result = a - b;
                    break;

                case '×':
                    result = a * b;
                    break;

                case '÷':
                    if (b === 0) {
                        throw new Error('Division by zero');
                    }
                    result = a / b;
                    break;

                default:
                    throw new Error('Invalid operator');
            }

            if (!Number.isFinite(result)) {
                throw new Error('Invalid result');
            }

            values.push(result);
        };

        let expectNumber = true;

        for (let i = 0; i < tokens.length; i++) {
            const token = tokens[i];

            if (!operators.includes(token)) {
                if (!expectNumber) {
                    throw new Error('Invalid expression');
                }

                values.push(Number(token));
                expectNumber = false;
            } else {
                if (expectNumber) {
                    if (token === '−') {
                        values.push(0);
                    } else {
                        throw new Error('Invalid expression');
                    }
                }

                while (
                    ops.length &&
                    priority(ops[ops.length - 1]) >= priority(token)
                ) {
                    calculateStep();
                }

                ops.push(token);
                expectNumber = true;
            }
        }

        if (expectNumber) {
            throw new Error('Incomplete expression');
        }

        while (ops.length) {
            calculateStep();
        }

        return values[0];
    };

    const calculate = () => {
        if (!expression) {
            if (lastOperator !== null && lastOperand !== null) {
                expression = current + lastOperator + lastOperand;
            } else {
                return;
            }
        }

        const match = expression.match(/([+−×÷])(\d*\.?\d+)$/);

        try {
            const result = evaluate(expression);

            if (match) {
                lastOperator = match[1];
                lastOperand = match[2];
            }

            current = format(result);
            expression = '';
            fresh = true;

        } catch {
            current = __('Error');
            expression = '';
            lastOperator = null;
            lastOperand = null;
            fresh = true;
        }

        updateDisplay();
    };

    const press = key => {
        if (key === 'C') {
            reset();
            return;
        }

        if (current === __('Error')) {
            reset();
        }

        if (/^\d+$/.test(key)) {
            if (fresh) {
                expression = '';
                current = '0';
                lastOperator = null;
                lastOperand = null;
                fresh = false;
            }

            const number = expression.split(/[+−×÷]/).pop() || '';

            if (number === '0' && key !== '00') {
                expression = expression.slice(0, -1) + key;
            } else {
                expression += key;
            }

            current = expression || '0';
        }

        else if (key === '.') {
            if (fresh) {
                expression = '';
                current = '0';
                fresh = false;
                lastOperator = null;
                lastOperand = null;
            }

            const number = expression.split(/[+−×÷]/).pop() || '';

            if (!number.includes('.')) {
                expression += number === '' ? '0.' : '.';
            }

            current = expression || '0';
        }

        else if (key === '⌫') {
            if (fresh) {
                expression = '';
                current = '0';
                fresh = false;
            } else {
                expression = expression.slice(0, -1);
                current = expression || '0';
            }

            lastOperator = null;
            lastOperand = null;
        }

        else if (key === '%') {
            if (!expression) {
                return;
            }

            const match = expression.match(/(\d*\.?\d+)$/);

            if (!match) {
                return;
            }

            let percentage = Number(match[0]) / 100;

            const prefix = expression.slice(0, -match[0].length);

            if (prefix.endsWith('+') || prefix.endsWith('−')) {
                const base = Number(
                    prefix.slice(0, -1)
                );

                percentage = base * percentage;
            }

            expression = prefix + format(percentage);
            current = expression;
            fresh = false;
        }

        else if (operators.includes(key)) {
            if (fresh) {
                expression = current;
                fresh = false;
                lastOperator = null;
                lastOperand = null;
            }

            if (!expression) {
                if (key === '−') {
                    expression = '−';
                } else {
                    return;
                }
            } else if (operators.includes(expression.slice(-1))) {
                expression = expression.slice(0, -1) + key;
            } else {
                expression += key;
            }

            current = expression;
        }

        else if (key === '=') {
            calculate();
            return;
        }

        updateDisplay();
    };

    box.addEventListener('click', event => {
        const button = event.target.closest('[data-key]');

        if (button && box.contains(button)) {
            press(button.dataset.key);
        }
    });

    document.addEventListener('keydown', event => {
        if (!box.classList.contains('show')) {
            return;
        }

        const map = {
            '*': '×',
            '/': '÷',
            '-': '−',
            'Enter': '=',
            'Backspace': '⌫',
            'Escape': 'C',
            'Delete': 'C'
        };

        const key = map[event.key] || event.key;

        if (
            /^\d+$/.test(key) ||
            ['+', '−', '×', '÷', '.', '%', '=', '⌫', 'C'].includes(key)
        ) {
            event.preventDefault();
            press(key);
        }
    });

    box.addEventListener('hidden.bs.modal', reset);

    updateDisplay();
})();
</script>
