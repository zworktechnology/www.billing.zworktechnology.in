/* App shell: mobile sidebar, confirm buttons. */
(function () {
    'use strict';

    var sidebar = document.getElementById('app-sidebar');
    var backdrop = document.querySelector('.app-backdrop');

    /* Phone and tablet: the menu slides over the page. */
    var opener = document.querySelector('[data-sidebar-open]');
    function setSidebar(open) {
        if (!sidebar || open === sidebar.classList.contains('is-open')) return;
        sidebar.classList.toggle('is-open', open);
        if (backdrop) backdrop.classList.toggle('is-open', open);
        document.body.style.overflow = open ? 'hidden' : '';
        if (opener) opener.setAttribute('aria-expanded', open);
        var next = open ? sidebar.querySelector('[data-sidebar-close]') : opener;
        if (next) next.focus();
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-sidebar-open]')) setSidebar(true);
        if (e.target.closest('[data-sidebar-close]')) setSidebar(false);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') setSidebar(false);
    });

    window.matchMedia('(min-width: 992px)').addEventListener('change', function () { setSidebar(false); });

    /* The open page is always in view, also when the menu is longer than the screen. */
    var here = sidebar && sidebar.querySelector('.app-nav .is-active');
    if (here) here.scrollIntoView({ block: 'nearest' });

    /* Access form: username follows the name until it is edited by hand; availability check. */
    var userInput = document.querySelector('[data-username-target]');
    var nameInput = document.querySelector('[data-username-source]');
    if (userInput) {
        var hint = document.querySelector('[data-username-hint]');
        var hintText = hint ? hint.textContent.trim() : '';
        var timer = null;
        var seq = 0;

        var check = function () {
            var params = new URLSearchParams({ name: nameInput ? nameInput.value : '', username: userInput.value.trim().toLowerCase(), ignore: userInput.getAttribute('data-ignore') || '' });
            var mine = ++seq;
            fetch(userInput.getAttribute('data-check-url') + '?' + params, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data || mine !== seq) return;
                    if (!userInput.dataset.touched) {
                        userInput.value = nameInput && nameInput.value.trim() ? data.suggestion : '';
                        if (hint) { hint.textContent = userInput.value ? 'Available. Filled in from the name — you can change it.' : hintText; hint.className = 'form-text' + (userInput.value ? ' username-ok' : ''); }
                        return;
                    }
                    if (!hint) return;
                    if (data.available === true) { hint.textContent = 'Available.'; hint.className = 'form-text username-ok'; }
                    else if (data.available === false) { hint.textContent = 'Already taken. Try ' + data.suggestion + '.'; hint.className = 'form-text username-bad'; }
                    else { hint.textContent = hintText; hint.className = 'form-text'; }
                })
                .catch(function () {});
        };
        var later = function () { clearTimeout(timer); timer = setTimeout(check, 250); };

        if (nameInput) nameInput.addEventListener('input', function () { if (!userInput.dataset.touched) later(); });
        userInput.addEventListener('input', function () {
            userInput.value = userInput.value.toLowerCase().replace(/[^a-z0-9._-]/g, '');
            userInput.dataset.touched = userInput.value ? '1' : '';
            later();
        });
        if (!userInput.value && nameInput && nameInput.value) later();
    }

    /* filter a list of choice cards: <input data-choice-filter="x"> + <div data-choice-list="x"> */
    document.addEventListener('input', function (e) {
        var key = e.target.getAttribute && e.target.getAttribute('data-choice-filter');
        if (!key) return;
        var q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('[data-choice-list="' + key + '"] [data-choice-text]').forEach(function (el) {
            el.hidden = q !== '' && el.getAttribute('data-choice-text').indexOf(q) === -1;
        });
    });

    /* <select data-auto-submit>: choosing is enough, no button needed */
    document.addEventListener('change', function (e) {
        var select = e.target;
        if (!select.matches('[data-auto-submit]')) return;
        /* "Choose dates" first asks for the dates */
        var dates = select.dataset.autoSubmit === 'dates' && select.form.querySelector('[data-dates]');
        if (dates) dates.hidden = select.value !== 'dates';
        if (dates && !dates.hidden) dates.querySelector('input').focus();
        else select.form.submit();
    });

    /* Filters nobody chose stay out of the address */
    document.querySelectorAll('[data-filters]').forEach(function (form) {
        form.addEventListener('formdata', function (e) {
            var period = e.formData.get('period');
            Array.from(e.formData.entries()).forEach(function (pair) {
                if (!pair[1] || (period !== 'dates' && (pair[0] === 'from' || pair[0] === 'to'))) e.formData.delete(pair[0]);
            });
        });
    });

    /* branch switcher filter */
    document.addEventListener('input', function (e) {
        if (!e.target.matches('[data-branch-filter]')) return;
        var q = e.target.value.trim().toLowerCase();
        var menu = e.target.closest('.branch-menu');
        var shown = 0;
        menu.querySelectorAll('[data-branch-item]').forEach(function (item) {
            var hit = item.getAttribute('data-branch-item').indexOf(q) !== -1;
            item.hidden = !hit;
            if (hit) shown++;
        });
        var none = menu.querySelector('.branch-menu__none');
        if (none) none.hidden = shown > 0;
    });

    /* Permission matrix: open a module to see what its letters mean. */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-matrix-toggle]');
        if (!btn) return;
        var open = btn.getAttribute('aria-expanded') !== 'true';
        btn.setAttribute('aria-expanded', open);
        document.getElementById(btn.getAttribute('aria-controls')).classList.toggle('is-open', open);
    });

    /* Nobody can use a module they can't see: ticking anything ticks View, and removing View removes the rest. */
    document.addEventListener('change', function (e) {
        var cell = e.target.closest('[data-matrix-cell]');
        if (!cell) return;
        var view = cell.querySelector('[data-letter="V"]');
        if (!view || view.disabled) return;
        if (e.target !== view && e.target.checked) view.checked = true;
        if (e.target === view && !view.checked) {
            cell.querySelectorAll('input:not(:disabled)').forEach(function (b) { b.checked = false; });
        }
    });

    /* <button data-check-all="group"> toggles every enabled checkbox with data-check-group="group" */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-check-all]');
        if (!btn) return;
        var group = btn.getAttribute('data-check-all');
        var selector = group === 'all' ? '[data-check-group]' : '[data-check-group="' + group + '"]';
        var boxes = Array.prototype.slice.call(document.querySelectorAll(selector + ':not(:disabled)'));
        var on = boxes.some(function (b) { return !b.checked; });
        boxes.forEach(function (b) { b.checked = on; });
    });

    /* Settings tabs: on narrow screens, bring the current tab into view. */
    var tabs = document.querySelector('.settings-tabs');
    var tab = tabs && tabs.querySelector('.is-active');
    if (tab) tabs.scrollLeft = tab.offsetLeft - tabs.offsetLeft - 16;

    /* Profile picture: shrink the chosen photo to a small square here, so big phone photos upload fast. */
    var avatarForm = document.querySelector('[data-avatar-form]');
    if (avatarForm) {
        avatarForm.elements.avatar.addEventListener('change', function () {
            var input = avatarForm.elements.avatar;
            var file = input.files[0];
            var error = document.querySelector('[data-avatar-error]');
            var label = avatarForm.querySelector('[data-avatar-label]');
            var before = label.textContent;
            if (!file) return;
            error.textContent = '';
            label.textContent = 'Uploading…';

            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                var side = Math.min(img.naturalWidth, img.naturalHeight);
                var canvas = document.createElement('canvas');
                canvas.width = canvas.height = 640;
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, 640, 640);
                ctx.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, 640, 640);
                URL.revokeObjectURL(url);
                canvas.toBlob(function (blob) {
                    if (blob) {
                        var box = new DataTransfer();
                        box.items.add(new File([blob], 'avatar.jpg', { type: 'image/jpeg' }));
                        input.files = box.files;
                    }
                    avatarForm.submit();
                }, 'image/jpeg', 0.9);
            };
            img.onerror = function () {
                URL.revokeObjectURL(url);
                input.value = '';
                label.textContent = before;
                error.textContent = 'This file could not be opened as a picture. Use a JPG, PNG or WebP.';
            };
            img.src = url;
        });
    }

    /* Password box for two-factor changes: takes its text and target from the button that opened it. */
    var confirmBox = document.getElementById('confirm-password');
    if (confirmBox) {
        confirmBox.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            var form = confirmBox.querySelector('[data-confirm-form]');
            if (!btn) return;
            form.action = btn.dataset.action;
            form.elements._method.value = btn.dataset.verb;
            form.elements.on.value = btn.dataset.on || '1';
            form.elements.current_password.value = '';
            confirmBox.querySelector('.panel__title').textContent = btn.dataset.title;
            confirmBox.querySelector('[data-confirm-text]').textContent = btn.dataset.text;
            confirmBox.querySelector('[data-confirm-button]').textContent = btn.dataset.button;
        });
        confirmBox.addEventListener('shown.bs.modal', function () { document.getElementById('tf_password').focus(); });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-copy-codes]');
        if (!btn) return;
        var codes = Array.prototype.map.call(document.querySelectorAll('[data-recovery-codes] li'), function (li) { return li.textContent.trim(); });
        if (!navigator.clipboard) { btn.textContent = 'Select and copy them by hand'; return; }
        navigator.clipboard.writeText(codes.join('\n')).then(
            function () { btn.textContent = 'Copied'; },
            function () { btn.textContent = 'Select and copy them by hand'; }
        );
    });

    /* <button data-confirm="Question?" data-confirm-note="What happens" data-confirm-yes="Delete">: asks in our own window, then submits. */
    var ask = document.getElementById('confirm-action');
    if (ask) {
        var go = ask.querySelector('[data-confirm-go]');
        var asked = null, agreed = false;

        document.addEventListener('submit', function (e) {
            var btn = e.submitter || e.target.querySelector('[data-confirm]');
            if (!btn || !btn.hasAttribute('data-confirm') || agreed) return;
            e.preventDefault();
            e.stopImmediatePropagation();

            var danger = /danger/.test(btn.className);
            var icon = btn.querySelector('i');
            asked = btn;
            ask.querySelector('.confirm-box__title').textContent = btn.dataset.confirm;
            ask.querySelector('.confirm-box__note').textContent = btn.dataset.confirmNote || '';
            ask.querySelector('.confirm-box__icon').classList.toggle('is-danger', danger);
            ask.querySelector('.confirm-box__icon i').className = icon ? icon.className : 'ri-question-line';
            go.textContent = btn.dataset.confirmYes || 'Continue';
            go.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
            go.disabled = false;
            bootstrap.Modal.getOrCreateInstance(ask).show();
        }, true);

        go.addEventListener('click', function () {
            if (!asked) return;
            go.disabled = true;
            agreed = true;
            asked.form.requestSubmit(asked);
            agreed = false;
        });

        /* Start on Cancel, so pressing Enter by mistake never deletes anything. */
        ask.addEventListener('shown.bs.modal', function () { ask.querySelector('[data-bs-dismiss]').focus(); });
        ask.addEventListener('hidden.bs.modal', function () { if (asked) asked.focus(); asked = null; });
        /* Coming back with the browser's Back button must not show the old question. */
        window.addEventListener('pageshow', function (e) { if (e.persisted) bootstrap.Modal.getOrCreateInstance(ask).hide(); });
    }
})();
