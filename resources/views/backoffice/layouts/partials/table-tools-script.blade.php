{{--
    Backoffice only (the old /admin never loads this). Two things for the old pages' plain tables:
    - Phones: every cell gets its column title as data-label, so the CSS can show each row as a card
      (see "Tables as cards" in _legacy-pages.scss). DataTables redraws re-label their rows.
    - Tables with more than PER_PAGE rows and no pagination of their own (no DataTables, no server
      pager next to them) are split into pages in the browser. The rows are already on the page, so
      nothing changes on the server or in the old admin.
    Opt out per table with data-bo-table="plain" (no cards) or data-bo-paginate="off".
--}}
<script>
    (function () {
        var PER_PAGE = 25;
        var content = document.getElementById('bo-content');
        if (!content) { return; }
        var t = {
            prev: @json(__('admin.backoffice.table.previous')),
            next: @json(__('admin.backoffice.table.next')),
            range: @json(__('admin.backoffice.table.range')),
            label: @json(__('admin.backoffice.table.pagination')),
        };

        function directRows(table) {
            var rows = [];
            Array.prototype.forEach.call(table.tBodies, function (body) {
                Array.prototype.forEach.call(body.rows, function (row) { rows.push(row); });
            });
            return rows;
        }

        function headerLabels(table) {
            var head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
            if (!head) { return []; }
            var labels = [];
            Array.prototype.forEach.call(head.cells, function (cell) {
                var text = (cell.textContent || '').replace(/\s+/g, ' ').trim();
                for (var i = 0; i < (cell.colSpan || 1); i++) { labels.push(text); }
            });
            return labels;
        }

        function label(table) {
            if (table.dataset.boTable === 'plain') { return; }
            var labels = headerLabels(table);
            if (!labels.length) { return; }
            table.classList.add('bo-stack-table');
            directRows(table).forEach(function (row) {
                var index = 0;
                Array.prototype.forEach.call(row.cells, function (cell) {
                    if (!cell.hasAttribute('data-label') && labels[index]) { cell.setAttribute('data-label', labels[index]); }
                    if (row.cells.length === 1) { cell.classList.add('bo-stack-full'); }
                    index += cell.colSpan || 1;
                });
            });
        }

        function hasOwnPager(table) {
            if (table.closest('.dataTables_wrapper') || table.classList.contains('dataTable')) { return true; }
            if (window.jQuery && window.jQuery.fn.dataTable && window.jQuery.fn.dataTable.isDataTable(table)) { return true; }
            var scope = table.closest('.card, .bo-card, section') || table.parentElement;
            return !!(scope && scope.querySelector('.pagination, .bo-pager, .dataTables_paginate, [data-bo-pager]'));
        }

        function paginate(table) {
            if (table.dataset.boPaginate === 'off' || hasOwnPager(table)) { return; }
            var rows = directRows(table);
            if (rows.length <= PER_PAGE) { return; }
            var pages = Math.ceil(rows.length / PER_PAGE);
            var page = 1;
            var bar = document.createElement('nav');
            bar.className = 'bo-table-pager';
            bar.setAttribute('data-bo-pager', '');
            bar.setAttribute('aria-label', t.label);
            var wrap = table.closest('.table-responsive, .bo-table-wrap') || table;
            wrap.insertAdjacentElement('afterend', bar);
            // Should DataTables take the table over later, it brings its own pager: step aside.
            table.boUnpaginate = function () {
                rows.forEach(function (row) { row.hidden = false; });
                bar.remove();
                delete table.boUnpaginate;
            };

            function show(next) {
                page = Math.min(Math.max(next, 1), pages);
                var from = (page - 1) * PER_PAGE;
                rows.forEach(function (row, i) { row.hidden = i < from || i >= from + PER_PAGE; });
                render(from);
            }

            function button(text, target, disabled, current) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'bo-table-pager__btn' + (current ? ' is-on' : '');
                b.textContent = text;
                b.disabled = !!disabled;
                if (current) { b.setAttribute('aria-current', 'page'); }
                b.addEventListener('click', function () {
                    show(target);
                    var top = table.getBoundingClientRect().top;
                    if (top < 0) { table.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
                });
                return b;
            }

            function render(from) {
                bar.innerHTML = '';
                var info = document.createElement('span');
                info.className = 'bo-table-pager__info';
                info.textContent = t.range.replace(':from', from + 1).replace(':to', Math.min(from + PER_PAGE, rows.length)).replace(':total', rows.length);
                bar.appendChild(info);
                var list = document.createElement('div');
                list.className = 'bo-table-pager__pages';
                list.appendChild(button('‹ ' + t.prev, page - 1, page === 1));
                var shown = {};
                [1, page - 1, page, page + 1, pages].forEach(function (p) { if (p >= 1 && p <= pages) { shown[p] = true; } });
                var last = 0;
                Object.keys(shown).map(Number).sort(function (a, b) { return a - b; }).forEach(function (p) {
                    if (p - last > 1) {
                        var gap = document.createElement('span');
                        gap.className = 'bo-table-pager__gap';
                        gap.textContent = '…';
                        list.appendChild(gap);
                    }
                    list.appendChild(button(String(p), p, false, p === page));
                    last = p;
                });
                list.appendChild(button(t.next + ' ›', page + 1, page === pages));
                bar.appendChild(list);
            }

            show(1);
        }

        function tables() {
            // Nested tables stay as they are.
            return Array.prototype.filter.call(content.querySelectorAll('table'), function (table) {
                return !table.parentElement.closest('table');
            });
        }

        tables().forEach(label);
        // Paginate after the pages' own scripts ran (DataTables is often set up on load).
        window.addEventListener('load', function () {
            window.setTimeout(function () { tables().forEach(paginate); }, 300);
        });
        // DataTables draws its rows after load and on every page change: label the new rows.
        if (window.jQuery) {
            window.jQuery(document).on('preInit.dt', function (event) {
                if (event.target && event.target.boUnpaginate) { event.target.boUnpaginate(); }
            });
            window.jQuery(document).on('draw.dt init.dt responsive-display.dt', function (event) {
                var table = event.target && event.target.tagName === 'TABLE' ? event.target : null;
                if (table) { label(table); }
            });
        }
    })();
</script>
