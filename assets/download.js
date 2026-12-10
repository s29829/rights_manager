// Rights Manager - warning before a download on the resource page. The text is in the page
// (element with data-rm-download); blocked downloads are also refused by the server.
(function () {
    'use strict';
    if (window.rightsManagerDownload) { return; }
    window.rightsManagerDownload = true;
    var link = /(\/|%2F)pages(\/|%2F)download(_progress|_usage)?\.php|directDownload\(|format_chooser(\/|%2F)pages(\/|%2F)convert\.php/i;

    document.addEventListener('click', function (e) {
        var el = e.target.closest ? e.target.closest('a, button, input') : null;
        var target = el ? (el.getAttribute('href') || '') + ' ' + (el.getAttribute('onclick') || '') : '';
        if (!link.test(target) || (/noattach=(true|1)/.test(target) && /[?&]size=\w/.test(target))) { return; } // previews are allowed
        // the resource page can be open in a window above another one
        var note = null;
        for (var box = el.parentElement; box && !note; box = box.parentElement) { note = box.querySelector('[data-rm-download]'); }
        if (!note) { return; }
        var text = note.getAttribute('data-rm-text');
        var go = false;
        if (note.getAttribute('data-rm-download') === 'block') { window.alert(text); } else { go = window.confirm(text + '\n\nDownload anyway?'); }
        if (!go) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);
})();
