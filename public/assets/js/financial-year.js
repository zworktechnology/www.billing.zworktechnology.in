/* Financial year form: fills the end date and FY code from the start date, and previews the document numbers. */
(function () {
    'use strict';

    var form = document.querySelector('[data-fy-form]');
    if (!form) return;

    var f = form.elements;
    var numbers = form.querySelector('[data-fy-numbers]');
    var codes = numbers.querySelectorAll('[data-fy-code]');

    /* ZW-2627-1226-001: code, financial year, month and year, number. Same as FinancialYear::sampleNumber(). */
    function showPreview() {
        var start = f.starts_on.value, end = f.ends_on.value, today = numbers.dataset.today;
        if (!start || !end) return;
        var month = today >= start && today <= end ? today : start;
        var rest = [start.slice(2, 4) + end.slice(2, 4), month.slice(5, 7) + month.slice(2, 4), '001'].join('-');
        codes.forEach(function (code) {
            code.parentElement.querySelector('output').textContent = (code.value.trim().toUpperCase() || '__') + '-' + rest;
        });
    }

    function showScheme() {
        var composition = f.gst_scheme.value === 'composition';
        form.querySelectorAll('[data-regular-only]').forEach(function (el) { el.classList.toggle('d-none', composition); });
    }

    /* The checkbox, not the hidden "0" field of the same name. */
    var filesGst = form.querySelector('input[type="checkbox"][name="files_gst"]');
    function showGst() {
        form.querySelectorAll('[data-gst-only]').forEach(function (el) { el.classList.toggle('d-none', !filesGst.checked); });
    }

    f.starts_on.addEventListener('change', function () {
        var parts = f.starts_on.value.split('-').map(Number);
        if (!parts[0] || parts[0] < 2017) return;
        var year = parts[1] >= 4 ? parts[0] : parts[0] - 1;
        f.ends_on.value = (year + 1) + '-03-31';
        f.code.value = year + '-' + String(year + 1).slice(-2);
        showPreview();
    });

    [f.ends_on].concat(Array.from(codes)).forEach(function (el) { el.addEventListener('input', showPreview); });
    f.gst_scheme.addEventListener('change', showScheme);
    filesGst.addEventListener('change', showGst);
    showGst();
    showScheme();
    showPreview();
})();
