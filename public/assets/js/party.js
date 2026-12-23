/* Customer and vendor form: shows the fields that apply, and fills PAN and state from the GSTIN. */
(function () {
    'use strict';

    var form = document.querySelector('[data-party-form]');
    if (!form) return;

    var kindInputs = form.querySelectorAll('input[name="kind"]');
    var gst = form.elements.gst_treatment;

    function valueOf(name) {
        if (name === 'kind') return form.querySelector('input[name="kind"]:checked').value;
        return form.elements[name].value;
    }

    function label(name, text) {
        var el = form.querySelector('[data-label-for="' + name + '"]');
        if (el) el.textContent = text;
    }

    /* data-when="field:value,value" */
    function refresh() {
        form.querySelectorAll('[data-when]').forEach(function (el) {
            var parts = el.dataset.when.split(':');
            el.classList.toggle('d-none', parts[1].split(',').indexOf(valueOf(parts[0])) === -1);
        });
        label('name', form.elements.name.dataset[valueOf('kind') === 'business' ? 'labelBusiness' : 'labelIndividual']);
        form.querySelector('[data-star-for="name"]').classList.toggle('d-none', valueOf('kind') === 'business');
        label('pincode', gst.value === 'overseas' ? 'Postal code' : 'PIN code');
        label('bank_code', gst.value === 'overseas' ? 'SWIFT code' : 'IFSC code');
    }

    kindInputs.forEach(function (el) { el.addEventListener('change', refresh); });
    gst.addEventListener('change', refresh);

    form.elements.gstin.addEventListener('input', function () {
        var gstin = form.elements.gstin.value.replace(/\s/g, '').toUpperCase();
        if (!/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(gstin)) return;
        form.elements.pan.value = gstin.slice(2, 12);
        var state = form.elements.state.querySelector('[data-code="' + gstin.slice(0, 2) + '"]');
        if (state) {
            form.elements.state.value = state.value;
            form.elements.state.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    refresh();

    /* With one branch ticked, the old balance is owed to that one. */
    var owedTo = form.querySelector('[data-many-branches]');
    if (owedTo) {
        var countBranches = function () { owedTo.classList.toggle('d-none', form.querySelectorAll('input[name="branches[]"]:checked').length < 2); };
        form.addEventListener('change', countBranches);
        countBranches();
    }

    /* After a failed save, go straight to the first problem. */
    var bad = form.querySelector('.is-invalid');
    if (bad) bad.focus();
})();
