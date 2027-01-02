{{-- Script of the camp requests list, shared by the old list and the backoffice list. --}}
<script>
function campBookingCommentUrl(id) {
    return `{{ url($adminPath.'/camp-vacation-bookings') }}/${id}/comment`;
}

function showCampBookingCommentModal(id) {
    fetch(campBookingCommentUrl(id), {
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
    .then(function (data) {
        document.getElementById('camp-booking-comment-id').value = data.id;
        document.getElementById('camp-booking-comment-text').value = data.admin_comment || '';
        new bootstrap.Modal(document.getElementById('campBookingCommentModal')).show();
    })
    .catch(function () { alert('Failed to load comment.'); });
}

function saveCampBookingComment() {
    var id = document.getElementById('camp-booking-comment-id').value;
    var text = document.getElementById('camp-booking-comment-text').value;
    var token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    fetch(campBookingCommentUrl(id), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token
        },
        body: JSON.stringify({ admin_comment: text })
    })
    .then(function (r) {
        if (!r.ok) return r.text().then(function (t) { throw new Error(t || r.status); });
        return r.json();
    })
    .then(function (data) {
        if (data && data.success) {
            var inst = bootstrap.Modal.getInstance(document.getElementById('campBookingCommentModal'));
            if (inst) inst.hide();
            window.location.reload();
        }
    })
    .catch(function () { alert('Failed to save comment.'); });
}

    function validateManualCampVacationBookingForm() {
        const typeVal = document.getElementById('source-type-input')?.value;
        const idVal = document.getElementById('source-id-input')?.value;
        const errorEl = document.getElementById('source-error');
        if (!typeVal || !idVal) {
            if (errorEl) errorEl.classList.remove('d-none');
            return false;
        }
        if (errorEl) errorEl.classList.add('d-none');
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        // message modal
        document.querySelectorAll('.js-view-message').forEach(btn => {
            btn.addEventListener('click', function () {
                const msg = this.getAttribute('data-message') || '';
                const el = document.getElementById('messageModalContent');
                if (el) el.textContent = msg;
            });
        });

        // Keep status menus out of table overflow clipping (Bootstrap 5.0 has no data-bs-popper-config).
        document.querySelectorAll('#camp-vacation-bookings-datatable .js-status-dropdown-btn').forEach(function (btn) {
            if (typeof bootstrap === 'undefined' || !bootstrap.Dropdown) return;
            if (bootstrap.Dropdown.getInstance(btn)) return;
            new bootstrap.Dropdown(btn, {
                boundary: 'viewport',
                popperConfig: function (defaultBsPopperConfig) {
                    return Object.assign({}, defaultBsPopperConfig, { strategy: 'fixed' });
                }
            });
        });


        // Reply modal + CKEditor
        let replyEditorInitialized = false;
        function ensureReplyEditor() {
            if (replyEditorInitialized) return;
            if (typeof RichEditor !== 'undefined') {
                RichEditor.replace('reply_body');
                replyEditorInitialized = true;
            }
        }

        document.querySelectorAll('.js-reply-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name') || '';
                const email = this.getAttribute('data-email') || '';
                const subject = this.getAttribute('data-subject') || 'Re: Your booking request';
                const recipient = (name ? name + ' ' : '') + '<' + email + '>';

                const idEl = document.getElementById('reply_booking_id');
                const recEl = document.getElementById('reply_recipient_display');
                const recHiddenEl = document.getElementById('reply_recipient_hidden');
                const subjEl = document.getElementById('reply_subject');

                if (idEl) idEl.value = id || '';
                if (recEl) recEl.value = recipient;
                if (recHiddenEl) recHiddenEl.value = recipient;
                if (subjEl) subjEl.value = subject;

                ensureReplyEditor();
                if (typeof RichEditor !== 'undefined' && RichEditor.instances.reply_body) {
                    RichEditor.instances.reply_body.setData('');
                } else {
                    const bodyEl = document.getElementById('reply_body');
                    if (bodyEl) bodyEl.value = '';
                }
            });
        });

        // History modal
        document.querySelectorAll('.js-history-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const url = this.getAttribute('data-url');
                const loading = document.getElementById('historyLoading');
                const empty = document.getElementById('historyEmpty');
                const list = document.getElementById('historyList');
                if (!loading || !empty || !list) return;

                loading.classList.remove('d-none');
                empty.classList.add('d-none');
                list.classList.add('d-none');
                list.innerHTML = '';

                fetch(url, { headers: { 'Accept': 'application/json' } })
                    .then(r => r.json())
                    .then(data => {
                        loading.classList.add('d-none');
                        const items = (data && data.items) ? data.items : [];
                        if (!items.length) {
                            empty.classList.remove('d-none');
                            return;
                        }
                        const html = items.map(item => {
                            const body = item.body_html ? item.body_html : '<em>No body saved.</em>';
                            return `
                                <div class="card mb-3">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <div class="fw-semibold">${item.subject || ''}</div>
                                                <div class="text-muted small">${item.created_at || ''} · ${item.email || ''}</div>
                                            </div>
                                            <span class="badge bg-light text-dark">#${item.id}</span>
                                        </div>
                                        <hr>
                                        <div>${body}</div>
                                    </div>
                                </div>
                            `;
                        }).join('');
                        list.innerHTML = html;
                        list.classList.remove('d-none');
                    })
                    .catch(() => {
                        loading.classList.add('d-none');
                        empty.textContent = 'Failed to load email history.';
                        empty.classList.remove('d-none');
                    });
            });
        });
    });

    // Camp/Vacation dropdown search + selection (lazy load + search + infinite scroll)
    (function () {
        const searchInput = document.getElementById('source-search-input');
        const typeInput = document.getElementById('source-type-input');
        const idInput = document.getElementById('source-id-input');
        const dropdown = document.getElementById('source-dropdown');
        const listEl = document.getElementById('source-dropdown-list');
        const loadingEl = document.getElementById('source-dropdown-loading');
        const emptyEl = document.getElementById('source-dropdown-empty');
        if (!searchInput || !dropdown || !listEl || !typeInput || !idInput) return;

        const apiUrl = @json(route('admin.camp-vacation-bookings.sources-search'));

        let currentTerm = '';
        let currentPage = 1;
        let nextPage = null;
        let isLoading = false;
        let debounceTimer = null;

        function openDropdown() { dropdown.classList.remove('d-none'); }
        function closeDropdown() { dropdown.classList.add('d-none'); }
        function setLoading(state) {
            isLoading = state;
            if (loadingEl) loadingEl.classList.toggle('d-none', !state);
        }
        function clearList() {
            listEl.innerHTML = '';
            if (emptyEl) emptyEl.classList.add('d-none');
        }

        function renderSourceCard(item) {
            const div = document.createElement('div');
            div.className = 'source-card border-0 border-bottom';
            div.dataset.sourceType = item.type;
            div.dataset.sourceId = item.id;
            div.dataset.label = item.title;
            const placeholderUrl = @json(asset('images/placeholder_guide.jpg'));
            div.innerHTML = `
                <div class="card-body py-2 px-2 d-flex align-items-center">
                    <div class="me-3">
                        <img src="${item.thumbnail_url}"
                             alt="Source thumbnail"
                             class="rounded"
                             loading="lazy"
                             onerror="this.onerror=null;this.src='${placeholderUrl}';"
                             style="width: 40px; height: 40px; object-fit: cover;">
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-warning text-dark" style="font-size: 0.7rem;">Camp</span>
                            <div class="fw-semibold mb-0">${item.title}</div>
                        </div>
                        <div class="text-muted small">
                            ID #${item.id}${item.location ? ' · ' + item.location : ''}
                        </div>
                    </div>
                </div>
            `;

            div.addEventListener('click', function () {
                const type = 'camp';
                const id = this.dataset.sourceId;
                const label = this.dataset.label || ('ID #' + id);
                typeInput.value = type;
                idInput.value = id;
                searchInput.value = label;

                const errorEl = document.getElementById('source-error');
                if (errorEl) errorEl.classList.add('d-none');
                closeDropdown();
            });

            return div;
        }

        function loadSources({ reset = false } = {}) {
            if (isLoading) return;

            if (reset) {
                currentPage = 1;
                nextPage = null;
                clearList();
            }

            setLoading(true);

            const params = new URLSearchParams();
            params.set('page', String(currentPage));
            params.set('per_page', '20');
            if (currentTerm) params.set('q', currentTerm);

            fetch(apiUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(json => {
                    const data = Array.isArray(json.data) ? json.data : [];
                    if (reset && data.length === 0) {
                        if (emptyEl) emptyEl.classList.remove('d-none');
                    } else {
                        if (emptyEl) emptyEl.classList.add('d-none');
                    }
                    data.forEach(item => listEl.appendChild(renderSourceCard(item)));
                    nextPage = json.next_page || null;
                    currentPage = json.current_page || currentPage;
                })
                .catch(() => {
                    if (reset && emptyEl) {
                        emptyEl.textContent = 'Failed to load results.';
                        emptyEl.classList.remove('d-none');
                    }
                })
                .finally(() => setLoading(false));
        }

        function ensureInitialLoaded() {
            if (!listEl.childElementCount && !isLoading) {
                loadSources({ reset: true });
            }
        }

        searchInput.addEventListener('focus', function () { openDropdown(); ensureInitialLoaded(); });
        searchInput.addEventListener('click', function () { openDropdown(); ensureInitialLoaded(); });

        searchInput.addEventListener('input', function () {
            currentTerm = this.value.toLowerCase().trim();
            if (debounceTimer) window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(() => loadSources({ reset: true }), 250);
        });

        dropdown.addEventListener('scroll', function () {
            if (!nextPage || isLoading) return;
            const threshold = 40;
            if (dropdown.scrollTop + dropdown.clientHeight + threshold >= dropdown.scrollHeight) {
                currentPage = nextPage;
                loadSources();
            }
        });

        document.addEventListener('click', function (e) {
            if (!dropdown.contains(e.target) && e.target !== searchInput) {
                closeDropdown();
            }
        });
    })();

    // Prevent double-submit (disable button after first submit)
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.querySelector('#manualCampVacationBookingModal form');
        if (!form) return;
        form.addEventListener('submit', function () {
            const btn = form.querySelector('button[type="submit"]');
            if (!btn) return;
            btn.disabled = true;
            btn.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Creating…';
        });
    });
</script>
