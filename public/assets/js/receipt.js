/* New payment receipt, or a changed one: shows which invoices the money goes to: the ticked ones first, then the oldest. The server divides it again when saving. */
(function () {
    'use strict';

    var form = document.querySelector('[data-receipt-form]');
    if (!form) return;

    var read = function (name) { return JSON.parse(form.querySelector(name).textContent); };
    var open = read('[data-open-bills]'), paidBefore = read('[data-paid-bills]');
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
        return row.appendChild(td);
    }

    /* The rows of the chosen customer, each with a tick box. */
    var lines = [];
    function build(ticked) {
        rows.textContent = '';
        lines = (open[customer.value] || []).map(function (bill) {
            var row = document.createElement('tr'), label = document.createElement('label'), box = document.createElement('input');
            box.type = 'checkbox';
            box.name = 'bills[]';
            box.value = bill.id;
            box.className = 'form-check-input';
            box.checked = ticked.indexOf(bill.id) !== -1;
            box.addEventListener('change', update);
            label.className = 'split__pick';
            label.append(box, bill.number);
            cell(row, '', 'text-nowrap').appendChild(label);
            cell(row, bill.date, 'text-nowrap');
            cell(row, show(paise(bill.balance)), 'num money');
            var line = { bill: bill, box: box, row: row, due: paise(bill.balance), paid: 0, now: cell(row, '', 'num money split__paid'), left: cell(row, '', 'num money') };
            rows.appendChild(row);
            return line;
        });
        update();
    }

    function update() {
        var free = paise(amount.value), total = { due: 0, paid: 0, left: 0 };
        /* With the same amount and the same bills, each keeps the share it has. */
        var kept = 'amount' in form.dataset && free === paise(form.dataset.amount)
            && lines.every(function (line) { return line.box.checked === (paidBefore.indexOf(line.bill.id) !== -1); });
        var pay = function (line) {
            line.paid = kept ? paise(line.bill.now) : Math.min(line.due, free);
            free -= line.paid;
        };

        lines.filter(function (line) { return line.box.checked; }).forEach(pay);
        lines.filter(function (line) { return !line.box.checked; }).forEach(pay);
        lines.forEach(function (line) {
            total.due += line.due;
            total.paid += line.paid;
            total.left += line.due - line.paid;
            line.row.className = line.paid ? 'is-paid' : '';
            line.now.textContent = line.paid ? show(line.paid) : '—';
            line.left.textContent = show(line.due - line.paid);
        });
        Object.keys(total).forEach(function (key) { form.querySelector('[data-total="' + key + '"]').textContent = show(total[key]); });

        table.hidden = !lines.length;
        empty.hidden = !!lines.length;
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
    customer.addEventListener('change', function () { build([]); });
    amount.addEventListener('input', update);
    build(read('[data-ticked-bills]'));

    var bad = form.querySelector('.is-invalid');
    if (bad) bad.focus();
})();
