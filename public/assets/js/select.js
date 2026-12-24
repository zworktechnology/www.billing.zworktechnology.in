/* Turns every <select class="form-select"> into a searchable dropdown. An option may have data-note (a second line)
   and data-search (more words to find it by); the select may have data-placeholder, data-search-hint and data-empty.
   After adding a select to the page call searchableSelects(element); after setting a value send a "change" event.
   Without this script the plain dropdown still works. */
(function ($) {
    'use strict';

    if (!$ || !$.fn.select2) return;

    var clean = function (text) { return String(text || '').toLowerCase().replace(/\s+/g, ' ').trim(); };

    /* Every typed word must be found, in any order. */
    var matcher = function (params, data) {
        if (data.element && data.element.hidden) return null;
        var words = clean(params.term).split(' ');
        var extra = data.element ? data.element.dataset : {};
        var text = clean([data.text, extra.note, extra.search].join(' '));
        return words.every(function (word) { return text.indexOf(word) !== -1; }) ? data : null;
    };

    var row = function (item) {
        var note = item.element && item.element.dataset.note;
        if (!note) return item.text;
        return $('<span class="select-row"></span>').append($('<strong></strong>').text(item.text), $('<small></small>').text(note));
    };

    var count = 0;
    var enhance = function (select) {
        var $select = $(select);
        if ($select.data('select2')) return;

        $select.select2({
            theme: 'app',
            width: '100%',
            dropdownParent: $(select.closest('.modal') || document.body), /* a window keeps the cursor inside itself */
            minimumResultsForSearch: 0,
            matcher: matcher,
            templateResult: row,
            language: { noResults: function () { return select.dataset.empty || 'Nothing found'; } }
        });

        var box = $select.data('select2').$container.find('.select2-selection');
        var label = select.labels[0];
        if (label) {
            var name = label.contains(select) ? label.querySelector('span') : label; /* around the select, or beside it */
            name.id = name.id || 'select-label-' + (++count);
            box.attr('aria-labelledby', name.id + ' ' + box.attr('aria-labelledby'));
            label.addEventListener('click', function (e) {
                e.preventDefault();
                if (!e.target.closest('.select2-container')) box.trigger('focus');
            });
        }

        /* Other scripts listen for the browser's own event, and may put the cursor on the select. */
        $select.on('select2:select', function () { select.dispatchEvent(new Event('change', { bubbles: true })); });
        select.addEventListener('focus', function () { box.trigger('focus'); });
        $select.on('select2:open', function () {
            var search = document.querySelector('.select2-container--open .select2-search__field');
            if (!search) return;
            /* A list wider than its field must not run off the screen. */
            var list = search.closest('.select2-dropdown');
            list.style.marginLeft = Math.min(0, document.documentElement.clientWidth - 8 - list.getBoundingClientRect().right) + 'px';
            search.placeholder = select.dataset.searchHint || 'Search';
            search.focus();
            /* Select2 can miss a word that arrives all at once (pasted, or picked from a phone keyboard). */
            $(search).off('input.app').on('input.app', function () { $select.data('select2').trigger('query', { term: search.value }); });
        });
    };

    window.searchableSelects = function (root) { root.querySelectorAll('select.form-select').forEach(enhance); };
    window.searchableSelects(document);

    /* The Back button brings back earlier choices without telling anyone. */
    window.addEventListener('pageshow', function () { $('select.form-select').trigger('change.select2'); });
})(window.jQuery);
