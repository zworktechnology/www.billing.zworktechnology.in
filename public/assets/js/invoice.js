/* Proforma, tax and non tax invoices: adding lines and live sums in the form; fitting and printing the finished page. */
(function () {
    'use strict';

    var form = document.querySelector('[data-invoice-form]');
    if (form) {
        var lines = form.querySelector('[data-lines]');
        var template = form.querySelector('[data-line-template]');
        var customer = form.elements.customer;
        var next = 1000; /* clear of the lines already on the page */

        var number = function (text) { return Math.round((parseFloat(String(text).replace(/[,₹\s]/g, '')) || 0) * 100); };
        var show = function (paise) {
            return (paise < 0 ? '-' : '') + '₹' + (Math.abs(paise) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };

        /* The same sums as InvoiceMath.php, in paise. The server works them out again when saving. */
        var update = function () {
            var choice = form.querySelector('input[name="with_tax"][value="1"]');
            var withTax = choice ? choice.checked : form.dataset.taxed === '1';
            var option = customer.selectedOptions[0];
            var interstate = !!option && option.dataset.interstate === '1';
            var amount = 0, tax = 0;

            form.classList.toggle('is-plain', !withTax);
            lines.querySelectorAll('[data-line]').forEach(function (line) {
                var sum = Math.round(number(line.querySelector('[data-qty]').value) * number(line.querySelector('[data-rate]').value) / 100);
                var percent = withTax ? number(line.querySelector('[data-tax-rate]').value) : 0;
                amount += sum;
                var gst = interstate ? Math.round(sum * percent / 10000) : 2 * Math.round(sum * percent / 20000);
                tax += gst;
                line.querySelector('[data-amount]').textContent = show(sum + gst); /* with its GST, like on the invoice */
            });

            var due = amount + tax - number(form.elements.discount.value);
            var net = Math.round(due / 100) * 100;
            var sums = { amount: amount, tax: tax, half: tax / 2, round_off: net - due, net: net };
            form.querySelectorAll('[data-sum]').forEach(function (el) { el.textContent = show(sums[el.dataset.sum]); });
            form.querySelectorAll('[data-local]').forEach(function (el) { el.hidden = interstate; });
            form.querySelectorAll('[data-interstate]:not(option)').forEach(function (el) { el.hidden = !interstate; });
        };

        form.querySelector('[data-add-line]').addEventListener('click', function () {
            var last = lines.querySelector('[data-line]:last-of-type');
            var box = document.createElement('div');
            box.innerHTML = template.innerHTML.replace(/__i__/g, next++);
            var line = box.querySelector('[data-line]');
            lines.appendChild(line);
            if (last) {
                line.querySelector('[data-hsn]').value = last.querySelector('[data-hsn]').value;
                line.querySelector('[data-tax-rate]').value = last.querySelector('[data-tax-rate]').value;
            }
            if (window.searchableSelects) window.searchableSelects(line);
            line.querySelector('input').focus();
            update();
        });

        lines.addEventListener('click', function (e) {
            var button = e.target.closest('[data-remove-line]');
            if (!button) return;
            var line = button.closest('[data-line]');
            if (lines.querySelectorAll('[data-line]').length === 1) {
                line.querySelectorAll('input:not([data-hsn])').forEach(function (i) { i.value = i.matches('[data-qty]') ? '1' : ''; });
            } else {
                line.remove();
            }
            update();
        });

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();

        /* A new bill is due after the customer's payment terms, until someone picks another date. */
        var due = form.elements.due_date;
        if (due && 'new' in form.dataset && !due.value) {
            var suggest = function (e) {
                if (e.target === due) form.removeEventListener('change', suggest);
                if (e.target !== customer && e.target !== form.elements.invoice_date) return;
                var option = customer.selectedOptions[0];
                var days = option ? parseInt(option.dataset.days, 10) || 0 : 0;
                var date = new Date(form.elements.invoice_date.value + 'T00:00:00Z');
                if (isNaN(date)) return;
                date.setUTCDate(date.getUTCDate() + days);
                due.value = days ? date.toISOString().slice(0, 10) : '';
            };
            form.addEventListener('change', suggest);
            suggest({ target: customer });
        }

        /* After a failed save, go straight to the first problem. */
        var bad = form.querySelector('.is-invalid');
        if (bad) bad.focus();
    }

    /* The page is always A4 size; on a narrow screen it is shown smaller. */
    var frame = document.querySelector('[data-paper-frame]');
    if (frame) {
        var paper = frame.querySelector('.paper');
        var fit = function () { paper.style.setProperty('--paper-zoom', Math.min(1, frame.clientWidth / 794)); };
        window.addEventListener('resize', fit);
        fit();

        /* An invoice longer than one page is printed with room at the edges. */
        var measure = function () {
            paper.style.setProperty('--paper-zoom', 1);
            paper.classList.toggle('is-long', paper.offsetHeight > 1122);
            fit();
        };
        document.fonts.ready.then(measure);
    }

    /* The page title becomes the name of the PDF. */
    var print = document.querySelector('[data-print]');
    if (print) {
        var title = document.title;
        window.addEventListener('beforeprint', function () { document.title = print.dataset.print.replace(/[\\/:*?"<>|]+/g, ' '); });
        window.addEventListener('afterprint', function () { document.title = title; });
        print.addEventListener('click', function () { window.print(); });

        /* The print button of a list opens the page with ?print=1. Reloading must not print again. */
        var address = new URL(window.location.href);
        if (address.searchParams.has('print')) {
            address.searchParams.delete('print');
            window.history.replaceState(null, '', address);
            window.addEventListener('load', function () { document.fonts.ready.then(function () { setTimeout(function () { window.print(); }, 100); }); });
        }
    }
})();
