/* Saves an A4 paper as PDF, JPG or PNG. It is made in the browser, so the file looks exactly like the page.
   Works from the Download menu of the page itself, and from the download buttons of lists, which stay where they are. */
(function () {
    'use strict';

    var WIDTH = 794, PAGE = 1123, EDGE = 34; /* A4 in CSS pixels; EDGE is the blank strip where a long invoice is cut */
    var SHARP = 3; /* about 290 dots per inch */
    var loaded = {};

    var load = function (url) {
        loaded[url] = loaded[url] || new Promise(function (done, fail) {
            var script = document.createElement('script');
            script.src = url;
            script.onload = done;
            script.onerror = function () { delete loaded[url]; fail(new Error('Could not load ' + url)); };
            document.head.appendChild(script);
        });
        return loaded[url];
    };

    /* A full-size copy outside the screen: on a phone the page itself is shown smaller. */
    var fullSize = function (paper) {
        var holder = document.createElement('div');
        holder.style.cssText = 'position:fixed;top:0;left:-10000px;width:' + WIDTH + 'px;';
        holder.setAttribute('aria-hidden', 'true');
        var copy = document.importNode(paper, true);
        copy.style.setProperty('--paper-zoom', 1);
        copy.style.boxShadow = 'none';
        holder.appendChild(copy);
        document.body.appendChild(holder);
        return copy;
    };

    var draw = function (copy) {
        var height = copy.offsetHeight;
        return window.htmlToImage.toCanvas(copy, {
            width: WIDTH, height: height, backgroundColor: '#ffffff',
            pixelRatio: Math.min(SHARP, Math.sqrt(16e6 / (WIDTH * height))), /* iPhones refuse larger pictures */
            stabilizationAttempts: 2 /* Safari leaves out the logo and font the first time */
        });
    };

    /* Where each page starts and ends: never through a row or a section. */
    var pages = function (copy) {
        var height = copy.offsetHeight;
        if (height <= PAGE) return [[0, height]];
        var top = copy.getBoundingClientRect().top;
        var ends = Array.prototype.map.call(copy.querySelectorAll('tr, .paper__sum, .paper__pay, .paper__end, .paper__foot'), function (el) {
            return Math.ceil(el.getBoundingClientRect().bottom - top) + (el.matches('tr') ? 2 : 0);
        });
        var list = [], start = 0;
        while (start < height) {
            var limit = start + PAGE - (start ? 2 : 1) * EDGE;
            var fits = ends.filter(function (end) { return end > start && end <= limit; });
            var end = limit >= height ? height : fits.length ? Math.max.apply(null, fits) : limit;
            list.push([start, end]);
            start = end;
        }
        return list;
    };

    /* Each line of text with its place, so the text in the PDF can be searched and copied. */
    var textLines = function (copy) {
        var origin = copy.getBoundingClientRect();
        var walker = document.createTreeWalker(copy, NodeFilter.SHOW_TEXT);
        var range = document.createRange();
        var lines = [], node;
        while ((node = walker.nextNode())) {
            if (node.parentElement.closest('svg, .paper__cancelled')) continue;
            var words = /\S+/g, word, line = null;
            while ((word = words.exec(node.data))) {
                range.setStart(node, word.index);
                range.setEnd(node, word.index + word[0].length);
                var box = range.getBoundingClientRect();
                if (line && Math.abs(line.y - (box.bottom - origin.top)) < 3) {
                    line.text += ' ' + word[0];
                    line.width = box.right - origin.left - line.x;
                } else {
                    line = { text: word[0], x: box.left - origin.left, y: box.bottom - origin.top, height: box.height, width: box.width };
                    lines.push(line);
                }
            }
        }
        return lines;
    };

    /* Draws one part of the paper. A long one is kept as a drawing (svg), so that every page of it is sharp. */
    var partOf = function (page, source, ratio) {
        var part = document.createElement('canvas');
        part.width = Math.round(WIDTH * ratio);
        part.height = Math.round((page[1] - page[0]) * ratio);
        var pen = part.getContext('2d');
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, part.width, part.height);
        if (source instanceof HTMLCanvasElement) {
            pen.drawImage(source, 0, -Math.round(page[0] * ratio));
        } else {
            pen.scale(ratio, ratio);
            pen.drawImage(source, 0, -page[0]);
        }
        return part;
    };

    var drawing = async function (copy) {
        var picture = new Image();
        picture.src = await window.htmlToImage.toSvg(copy, { width: WIDTH, height: copy.offsetHeight, backgroundColor: '#ffffff' });
        await picture.decode();
        return picture;
    };

    var makePdf = function (copy, source, name) {
        var pdf = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4', compress: true });
        var mm = 210 / WIDTH, ratio = source instanceof HTMLCanvasElement ? source.width / WIDTH : 2.5;
        var lines = textLines(copy);
        pdf.setProperties({ title: name });
        pages(copy).forEach(function (page, index) {
            var offset = index ? EDGE : 0;
            var part = partOf(page, source, ratio);
            if (index) pdf.addPage();
            pdf.addImage(part.toDataURL('image/jpeg', 0.95), 'JPEG', 0, offset * mm, 210, (page[1] - page[0]) * mm);
            lines.forEach(function (line) {
                if (line.y <= page[0] || line.y > page[1]) return;
                var text = line.text.replace(/₹/g, 'Rs.').replace(/[“”]/g, '"').replace(/[‘’]/g, "'").replace(/[–—]/g, '-');
                if (/[^\x20-\x7e\xa0-\xff]/.test(text)) return; /* the built-in PDF font has no other letters */
                pdf.setFontSize(line.height * 0.7 * 0.75);
                var scale = line.width * mm / (pdf.getTextWidth(text) || 1);
                pdf.text(text, line.x * mm, (line.y - line.height * 0.27 - page[0] + offset) * mm, { renderingMode: 'invisible', horizontalScale: scale });
            });
        });
        return pdf.output('blob');
    };

    var save = function (blob, name) {
        var link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 60000);
    };

    /* menu is the Download menu of the page the paper is on: it has the file name and the libraries. */
    var make = async function (paper, menu, format) {
        var name = menu.dataset.download.replace(/[\\/:*?"<>|]+/g, ' ').trim();
        var copy;
        try {
            await Promise.all([load(menu.dataset.imageLib), format === 'pdf' ? load(menu.dataset.pdfLib) : null]);
            copy = fullSize(paper);
            copy.getBoundingClientRect(); /* starts loading the fonts it uses */
            await document.fonts.ready;
            /* Without this the logo can be missing, and everything below it out of place. */
            await Promise.all(Array.prototype.map.call(copy.querySelectorAll('img'), function (img) { return img.decode(); }));
            var canvas = format === 'pdf' && copy.offsetHeight > 3 * PAGE ? await drawing(copy) : await draw(copy);
            var blob = format === 'pdf' ? makePdf(copy, canvas, name) : await new Promise(function (done) {
                canvas.toBlob(done, format === 'png' ? 'image/png' : 'image/jpeg', 0.95);
            });
            if (!blob) throw new Error('No file was made');
            save(blob, name + '.' + format);
        } finally {
            if (copy) copy.parentNode.remove();
        }
    };

    var failed = function (error) {
        console.error(error);
        window.notify('danger', 'The file could not be made. Check your internet and try again, or use Print.', { title: 'Download failed' });
    };

    /* ---------- Download buttons of lists: the paper is fetched, and this page stays open ---------- */

    var busy = false;

    var style = function (page) {
        var from = page.querySelector('link[href*="invoice.css"]');
        if (!from || document.querySelector('link[href*="invoice.css"]')) return null;
        return new Promise(function (done, fail) {
            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = from.getAttribute('href');
            link.onload = function () { done(link); };
            link.onerror = function () { link.remove(); fail(new Error('Could not load ' + link.href)); };
            document.head.appendChild(link);
        });
    };

    document.addEventListener('click', async function (e) {
        var link = e.target.closest('a[href*="download=pdf"]');
        if (!link || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (busy) return;
        busy = true;

        var icon = link.querySelector('i');
        var spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm';
        spinner.setAttribute('aria-hidden', 'true');
        if (icon) icon.replaceWith(spinner);
        link.setAttribute('aria-busy', 'true');
        var sheet = null;
        try {
            var address = new URL(link.href);
            address.searchParams.delete('download');
            var answer = await fetch(address, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
            var page = new DOMParser().parseFromString(await answer.text(), 'text/html');
            var paper = page.querySelector('[data-paper-frame] .paper');
            var source = page.querySelector('[data-download]');
            if (!answer.ok || !paper || !source) { window.location.assign(link.href); return; } /* signed out, or no longer there: that page says why */
            sheet = await style(page);
            await make(paper, source, 'pdf');
        } catch (error) {
            failed(error);
        } finally {
            if (sheet) sheet.remove(); /* it is made for the page with the paper, not for this one */
            if (icon) spinner.replaceWith(icon);
            link.removeAttribute('aria-busy');
            busy = false;
        }
    });

    /* ---------- The Download menu on the page with the paper ---------- */

    var menu = document.querySelector('[data-download]');
    var paper = document.querySelector('[data-paper-frame] .paper');
    if (!menu || !paper) return;
    var toggle = menu.querySelector('[data-bs-toggle]');

    menu.addEventListener('click', async function (e) {
        var button = e.target.closest('[data-format]');
        if (!button || toggle.disabled) return;

        var label = toggle.innerHTML;
        toggle.disabled = true;
        toggle.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Preparing';
        try {
            await make(paper, menu, button.dataset.format);
        } catch (error) {
            failed(error);
        } finally {
            toggle.innerHTML = label;
            toggle.disabled = false;
        }
    });

    /* A download link opened in a new tab lands here with ?download=pdf. Reloading must not download again. */
    var address = new URL(window.location.href);
    if (address.searchParams.get('download') === 'pdf') {
        address.searchParams.delete('download');
        window.history.replaceState(null, '', address);
        menu.querySelector('[data-format="pdf"]').click();
    }
})();
