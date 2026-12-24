/* "Already billed": asks for the bill, and for its number when it was made outside this software. */
(function () {
    'use strict';

    var box = document.getElementById('already-billed');
    if (!box) return;

    var bill = box.querySelector('[name="bill"]');
    var number = box.querySelector('[data-other-bill]');

    function refresh() { number.classList.toggle('d-none', bill.value !== 'other'); }

    bill.addEventListener('change', function () {
        refresh();
        if (bill.value === 'other') number.querySelector('input').focus();
    });

    /* Tick the renewal whose button was pressed. */
    box.addEventListener('show.bs.modal', function (e) {
        if (!e.relatedTarget) return;
        box.querySelectorAll('[data-service]').forEach(function (tick) { tick.checked = tick.dataset.service === e.relatedTarget.dataset.service; });
    });

    refresh();
    if (box.hasAttribute('data-open')) bootstrap.Modal.getOrCreateInstance(box).show();
})();
