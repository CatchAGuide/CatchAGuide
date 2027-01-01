{{--
    Desktop form modal. On screens from 992px, a click on a backoffice link to a create or edit page
    (path segment "create" or "edit") opens that page in a dialog, rendered without sidebar and header
    (?bo_modal=1, see the layout). The page's own form, validation and redirects are untouched:
    - a redirect back to a form (validation errors, "saved, keep editing") stays in the dialog;
    - a successful save that lands on any other page closes the dialog and loads that page behind it;
    - a success message after a save on the same form closes the dialog and reloads the page.
    The page's flash messages are carried over through sessionStorage. Links with data-bo-no-modal,
    target, download or Bootstrap toggles are left alone. Phones keep opening the full page.
--}}
<script>
    (function () {
        var FLASH_KEY = 'bo-modal-flash';
        var MIN_WIDTH = 992;
        var FORM_PATH = /^\/backoffice\/(?:.+\/)?(?:create|edit)(?:\/|$)/;

        function isFormUrl(url) {
            return url.origin === location.origin && FORM_PATH.test(url.pathname);
        }
        function withModalFlag(url) {
            var next = new URL(url.href);
            next.searchParams.set('bo_modal', '1');
            return next.href;
        }
        function withoutModalFlag(url) {
            var next = new URL(url.href);
            next.searchParams.delete('bo_modal');
            return next.href;
        }
        function linkFrom(event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return null; }
            var link = event.target.closest && event.target.closest('a[href]');
            if (!link || link.hasAttribute('download') || link.hasAttribute('data-bs-toggle') || link.closest('[data-bo-no-modal]')) { return null; }
            if (link.target && link.target !== '_self') { return null; }
            var href = link.getAttribute('href');
            if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) { return null; }
            return new URL(link.href, location.href);
        }

        // Messages from a save inside the dialog, shown on the page that loads afterwards.
        try {
            var carried = sessionStorage.getItem(FLASH_KEY);
            if (carried) {
                sessionStorage.removeItem(FLASH_KEY);
                var content = document.getElementById('bo-content');
                if (content) { content.insertAdjacentHTML('afterbegin', carried); }
            }
        } catch (e) {}

        var framed = document.body.classList.contains('bo-framed');

        if (framed) {
            // Inside the dialog: form links stay in it, every other link leaves it.
            document.addEventListener('click', function (event) {
                var url = linkFrom(event);
                if (!url || url.origin !== location.origin) { return; }
                event.preventDefault();
                if (isFormUrl(url)) {
                    location.href = withModalFlag(url);
                } else if (window.parent !== window && window.parent.BoFormModal) {
                    window.parent.BoFormModal.leave(url.href);
                } else {
                    location.href = url.href;
                }
            });
            return;
        }

        var dialog = document.getElementById('bo-form-modal');
        if (!dialog || typeof dialog.showModal !== 'function') { return; }
        var frame = dialog.querySelector('iframe');
        var title = dialog.querySelector('.bo-modal__title');
        var full = dialog.querySelector('[data-bo-modal-full]');
        var submitted = false;

        function busy(on) { dialog.classList.toggle('is-loading', on); }
        function carry(doc) {
            var html = Array.prototype.map.call(doc.querySelectorAll('.bo-flash'), function (el) { return el.outerHTML; }).join('');
            try { if (html) { sessionStorage.setItem(FLASH_KEY, html); } } catch (e) {}
        }
        function open(url) {
            submitted = false;
            title.textContent = '';
            full.href = withoutModalFlag(url);
            busy(true);
            frame.src = withModalFlag(url);
            if (!dialog.open) { dialog.showModal(); }
        }
        function close() {
            if (dialog.open) { dialog.close(); }
        }

        window.BoFormModal = {
            open: function (href) { open(new URL(href, location.href)); },
            // A link inside the dialog to a non-form page: the page behind it, or that page.
            leave: function (href) {
                var url = new URL(href, location.href);
                if (url.pathname === location.pathname && url.search === location.search) { close(); return; }
                location.href = url.href;
            },
        };

        document.addEventListener('click', function (event) {
            if (window.innerWidth < MIN_WIDTH) { return; }
            var url = linkFrom(event);
            if (!url || !isFormUrl(url) || !event.target.closest('.bo-content, .bo-header')) { return; }
            event.preventDefault();
            open(url);
        });

        dialog.addEventListener('click', function (event) {
            if (event.target.closest('[data-bo-modal-close]') || event.target === dialog) { close(); }
        });
        dialog.addEventListener('close', function () {
            frame.src = 'about:blank';
            busy(false);
        });

        frame.addEventListener('load', function () {
            var win, loc;
            try { win = frame.contentWindow; loc = win.location; } catch (e) { busy(false); return; }
            if (!dialog.open || loc.href === 'about:blank') { return; }
            var doc = win.document;
            var url = new URL(loc.href);

            if (url.searchParams.get('bo_modal') !== '1') {
                // The save went on to another page: show it behind the closed dialog.
                carry(doc);
                if (isFormUrl(url)) { open(url); return; }
                location.href = url.href;
                return;
            }
            if (submitted && doc.querySelector('.bo-flash--success, .alert-success') && !doc.querySelector('.is-invalid, .invalid-feedback, .bo-flash--error, .alert-danger')) {
                // Saved and sent back to the same form: done.
                carry(doc);
                location.reload();
                return;
            }

            submitted = false;
            title.textContent = (doc.title || '').replace(/\s+-\s+[^-]+$/, '');
            full.href = withoutModalFlag(url);
            busy(false);
            win.addEventListener('submit', function (event) {
                if (event.target.target && event.target.target !== '_self') { return; }
                submitted = true;
            });
            win.addEventListener('beforeunload', function () { busy(true); });
        });
    })();
</script>
