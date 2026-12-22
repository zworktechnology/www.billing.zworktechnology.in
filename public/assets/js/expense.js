/* Expense form: the balance of the chosen account, and the uploaded bill. */
(function () {
    'use strict';

    var form = document.querySelector('[data-expense-form]');
    if (!form) return;

    var account = form.elements.account;
    var note = form.querySelector('[data-account-note]');
    var day = form.elements.expense_date;
    var showNote = function () {
        var chosen = account.selectedOptions[0].dataset;
        var text = chosen.note;
        var date = day.value.split('-').map(Number);
        if (chosen.billDay && date.length === 3) {
            /* Spent before the bill day: this month's bill. From that day on: next month's. */
            var bill = new Date(date[0], date[1] - 1 + (date[2] < Number(chosen.billDay) ? 0 : 1), Number(chosen.billDay));
            text += '. This goes on the bill of ' + bill.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).replace('Sept', 'Sep') + '.';
        }
        note.textContent = text;
    };
    account.addEventListener('change', showNote);
    day.addEventListener('change', showNote);
    showNote();

    /* A photo from a phone is often larger than the server takes, so it is made smaller here. */
    var input = form.elements.file;
    var fileNote = form.querySelector('[data-file-note]');
    var help = fileNote.textContent;
    var max = Number(input.dataset.max);
    var LONGEST = 2000;

    var smaller = async function (file) {
        var picture = await createImageBitmap(file);
        var scale = Math.min(1, LONGEST / Math.max(picture.width, picture.height));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(picture.width * scale);
        canvas.height = Math.round(picture.height * scale);
        var pen = canvas.getContext('2d');
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.drawImage(picture, 0, 0, canvas.width, canvas.height);
        var blob = await new Promise(function (done) { canvas.toBlob(done, 'image/jpeg', 0.85); });
        return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    };

    var busy = null;
    var choose = async function () {
        var file = input.files[0];
        input.classList.remove('is-invalid');
        fileNote.textContent = help;
        if (!file || file.size <= max) return;
        try {
            if (!/^image\//.test(file.type)) throw new Error('Not a picture');
            var copy = await smaller(file);
            if (copy.size > max) throw new Error('Still too large');
            var list = new DataTransfer();
            list.items.add(copy);
            input.files = list.files;
        } catch (error) {
            input.value = '';
            input.classList.add('is-invalid');
            fileNote.textContent = fileNote.dataset.tooBig;
        }
    };
    input.addEventListener('change', function () { busy = choose().finally(function () { busy = null; }); });

    /* Saving waits until the photo is ready. Runs before the code that locks the button. */
    form.addEventListener('submit', function (e) {
        if (!busy) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        busy.then(function () { if (input.files.length) form.requestSubmit(); });
    }, true);

    var bad = form.querySelector('.is-invalid');
    if (bad) bad.focus();
})();
