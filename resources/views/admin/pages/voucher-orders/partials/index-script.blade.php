{{-- Script of the voucher orders list, shared by the old list and the backoffice list. --}}
<script>
    document.querySelectorAll('#voucher-orders-table [data-bs-toggle="popover"]').forEach(function (el) {
        new bootstrap.Popover(el);
    });

    (function () {
        var modalEl = document.getElementById('voucherCommentModal');
        var textEl = document.getElementById('voucher-comment-text');
        var text = {{ Js::from([
            'load_failed' => __('admin.voucher_orders.comment_load_failed'),
            'save_failed' => __('admin.voucher_orders.comment_save_failed'),
        ]) }};
        var current = null;

        document.querySelectorAll('.js-voucher-comment').forEach(function (btn) {
            btn.addEventListener('click', function () {
                fetch(btn.dataset.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                    .then(function (data) {
                        current = btn;
                        textEl.value = data.admin_comment || '';
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    })
                    .catch(function () { alert(text.load_failed); });
            });
        });

        document.getElementById('voucher-comment-save').addEventListener('click', function () {
            if (!current) return;
            var btn = current;
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : ''
                },
                body: JSON.stringify({ admin_comment: textEl.value })
            })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (data) {
                    if (!data || !data.success) throw new Error('failed');
                    var hasComment = textEl.value.trim() !== '';
                    btn.classList.toggle('btn-warning', hasComment);
                    btn.classList.toggle('btn-outline-secondary', !hasComment);
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                })
                .catch(function () { alert(text.save_failed); });
        });
    })();
</script>
