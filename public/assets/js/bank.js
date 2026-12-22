/* Bank account and bank entry forms: shows what applies to the account type, and only the branches that use the chosen account. */
(function () {
    'use strict';

    var form = document.querySelector('[data-bank-form]');
    if (!form) return;

    var type = form.querySelector('select[name="type"]');
    var account = form.elements.account;
    var branch = form.elements.branch;

    /* data-when="type:value,value" */
    function showFields() {
        form.querySelectorAll('[data-when]').forEach(function (el) {
            el.classList.toggle('d-none', el.dataset.when.split(':')[1].split(',').indexOf(type.value) === -1);
        });
    }

    function showBranches() {
        var allowed = account.selectedOptions[0].dataset.branches.split(' ');
        var keep = branch.dataset.keep.split(' '); /* an entry may keep the branch it already has */
        if (keep[0] === account.value) allowed.push(keep[1]);

        Array.prototype.forEach.call(branch.options, function (option) {
            option.hidden = option.disabled = allowed.indexOf(option.value) === -1;
        });
        if (!branch.selectedOptions.length || branch.selectedOptions[0].disabled) branch.value = allowed[0];
        branch.dispatchEvent(new Event('change', { bubbles: true })); /* shows it in the dropdown */
    }

    if (type) {
        type.addEventListener('change', showFields);
        showFields();
    }
    if (account && branch) {
        account.addEventListener('change', showBranches);
        showBranches();
    }

    /* The balance of the chosen account and, for a new entry, what it will be after saving. */
    var notes = form.querySelectorAll('[data-balance-note]');
    var rupees = function (n) { return (n < 0 ? '-' : '') + '₹' + Math.abs(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function showBalances() {
        var amount = parseFloat(form.elements.amount.value.replace(/[,₹\s]/g, '')) || 0;
        notes.forEach(function (note) {
            var option = note.parentElement.querySelector('select').selectedOptions[0];
            if (!option || !option.dataset.balance) { note.textContent = ''; return; }
            var after = Number(option.dataset.balance) + (note.dataset.balanceNote === 'in' ? amount : -amount);
            note.textContent = option.dataset.note + ('new' in form.dataset && amount > 0 ? ', ' + (option.dataset.due === undefined ? rupees(after) : (after < 0 ? rupees(-after) : 'nothing') + ' to pay') + ' after this' : '');
        });
    }
    /* Paying a credit card: one click for the bill, or for all that is owed. */
    var payCard = form.querySelector('[data-pay-card]');
    function showPay() {
        var card = form.elements.to_account.selectedOptions[0].dataset;
        var buttons = payCard.querySelectorAll('[data-pay]');
        buttons.forEach(function (button) {
            var sum = Number(card[button.dataset.pay]) || 0;
            button.hidden = sum <= 0 || (button.dataset.pay === 'owed' && card.owed === card.due);
            button.querySelector('span').textContent = rupees(sum);
        });
        payCard.hidden = !Array.prototype.some.call(buttons, function (button) { return !button.hidden; });
    }
    if (payCard) {
        form.elements.to_account.addEventListener('change', showPay);
        payCard.addEventListener('click', function (e) {
            var button = e.target.closest('[data-pay]');
            if (!button) return;
            form.elements.amount.value = Number(form.elements.to_account.selectedOptions[0].dataset[button.dataset.pay]).toFixed(2);
            showBalances();
        });
        showPay();
    }

    if (notes.length) {
        form.addEventListener('input', showBalances);
        form.addEventListener('change', showBalances);
        showBalances();
    }

    var swap = form.querySelector('[data-swap]');
    if (swap) {
        swap.addEventListener('click', function () {
            var to = form.elements.to_account;
            if (!to.value) return;
            var from = account.value;
            account.value = to.value;
            to.value = from;
            [account, to].forEach(function (select) { select.dispatchEvent(new Event('change', { bubbles: true })); });
        });
    }

    /* After a failed save, go straight to the first problem. */
    var bad = form.querySelector('.is-invalid');
    if (bad) bad.focus();
})();
