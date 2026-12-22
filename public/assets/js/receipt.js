/* New payment receipt, or a changed one: shows which invoices the money goes to, oldest first. The server divides it again when saving. */
(function () {
    'use strict';

    var form = document.querySelector('[data-receipt-form]');
    if (!form) return;

    var open = JSON.parse(form.querySelector('[data-open-bills]').textContent);
    var customer = form.elements.customer, amount = form.elements.amount;
    var account = form.elements.account, method = form.elements.method;
    var empty = form.querySelector('[data-split-empty]');
    var table = form.querySelector('[data-split-table]');
    var rows = form.querySelector('[data-split-rows]');
    var advance = form.querySelector('[data-split-advance]');

    var paise = function (value) { return Math.max(0, Math.round((parseFloat(String(value).replace(/[,₹\s]/g, '')) || 0) * 100)); };
    var show = function (n) { return '₹' + (n / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

    function cell(row, text, name) {
        var td = document.createElement('td');
        td.textContent = text;
        if (name) td.className = name;
        row.appendChild(td);
    }

    function update() {
        var bills = open[customer.value] || [];
        /* With the same amount the invoices keep the share they have. */
        var kept = 'amount' in form.dataset && paise(amount.value) === paise(form.dataset.amount);
        var free = paise(amount.value), total = { due: 0, paid: 0, left: 0 };

        rows.textContent = '';
        bills.forEach(function (bill) {
            var due = paise(bill.balance), paid = kept ? paise(bill.now) : Math.min(due, free), row = document.createElement('tr');
            free -= paid;
            total.due += due;
            total.paid += paid;
            total.left += due - paid;
            if (paid) row.className = 'is-paid';
            cell(row, bill.number, 'text-nowrap cell-title');
            cell(row, bill.date, 'text-nowrap');
            cell(row, show(due), 'num money');
            cell(row, paid ? show(paid) : '—', 'num money split__paid');
            cell(row, show(due - paid), 'num money');
            rows.appendChild(row);
        });
        Object.keys(total).forEach(function (key) { form.querySelector('[data-total="' + key + '"]').textContent = show(total[key]); });

        table.hidden = !bills.length;
        empty.hidden = !!bills.length;
        empty.firstElementChild.textContent = customer.value ? 'No unpaid invoices in this branch.' : 'Choose a customer to see the unpaid invoices.';
        advance.hidden = !(customer.value && free);
        advance.textContent = show(free) + ' is more than what is to pay. It is kept as advance and used for the next invoice.';
    }

    /* Cash in hand only takes cash. */
    account.addEventListener('change', function () {
        var cash = account.selectedOptions[0].dataset.cash === '1';
        if (cash === (method.value === 'cash')) return;
        method.value = cash ? 'cash' : 'upi';
        method.dispatchEvent(new Event('change', { bubbles: true }));
    });
    customer.addEventListener('change', update);
    amount.addEventListener('input', update);
    update();

    var bad = form.querySelector('.is-invalid');
    if (bad) bad.focus();
})();
