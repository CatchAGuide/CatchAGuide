{{-- Script of the trip requests list, shared by the old list and the backoffice list. --}}
<script>
function tripBookingCommentUrl(id) {
    return `{{ url($adminPath.'/trip-bookings') }}/${id}/comment`;
}

function showTripBookingCommentModal(id) {
    fetch(tripBookingCommentUrl(id), {
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        document.getElementById('trip-booking-comment-id').value = data.id;
        document.getElementById('trip-booking-comment-text').value = data.admin_comment || '';
        var el = document.getElementById('tripBookingCommentModal');
        new bootstrap.Modal(el).show();
    })
    .catch(function () { alert('Failed to load comment.'); });
}

function saveTripBookingComment() {
    var id = document.getElementById('trip-booking-comment-id').value;
    var text = document.getElementById('trip-booking-comment-text').value;
    var token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    fetch(tripBookingCommentUrl(id), {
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
            var modalEl = document.getElementById('tripBookingCommentModal');
            var inst = bootstrap.Modal.getInstance(modalEl);
            if (inst) inst.hide();
            window.location.reload();
        }
    })
    .catch(function () { alert('Failed to save comment.'); });
}

function validateManualTripBookingForm() {
    const tripId = document.getElementById('trip-id-input')?.value;
    const errorEl = document.getElementById('trip-error');
    if (!tripId) {
        if (errorEl) errorEl.classList.remove('d-none');
        return false;
    }
    if (errorEl) errorEl.classList.add('d-none');
    return true;
}

document.addEventListener('DOMContentLoaded', function () {
    // WYSIWYG (RichEditor/Jodit is loaded globally in the admin layout)
    if (typeof RichEditor !== 'undefined' && !RichEditor.instances.trip_reply_body) {
        RichEditor.replace('trip_reply_body', { height: 260 });
    }

    // View message
    document.querySelectorAll('.js-view-message').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var msg = btn.getAttribute('data-message') || '';
            var el = document.querySelector('#messageModal .js-message-text');
            if (el) el.textContent = msg;
        });
    });

    // Reply modal prefill
    document.querySelectorAll('.js-reply-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = btn.getAttribute('data-id');
            var email = btn.getAttribute('data-email') || '';
            var name = btn.getAttribute('data-name') || '';
            var subject = btn.getAttribute('data-subject') || 'Re: Booking request';
            var to = (name ? (name + ' <' + email + '>') : email);

            var idEl = document.getElementById('replyTripBookingId');
            var toEl = document.getElementById('replyTo');
            var subjectEl = document.getElementById('replySubject');
            if (idEl) idEl.value = id || '';
            if (toEl) toEl.value = to;
            if (subjectEl) subjectEl.value = subject;
        });
    });

    // Ensure editor content is posted
    var replyForm = document.getElementById('tripReplyForm');
    if (replyForm) {
        replyForm.addEventListener('submit', function () {
            if (typeof RichEditor !== 'undefined' && RichEditor.instances.trip_reply_body) {
                RichEditor.instances.trip_reply_body.updateElement();
            }
        });
    }

    // Keep status menus out of table overflow clipping (Bootstrap 5.0 has no data-bs-popper-config).
    document.querySelectorAll('#trip-bookings-datatable .js-status-dropdown-btn').forEach(function (btn) {
        if (typeof bootstrap === 'undefined' || !bootstrap.Dropdown) return;
        if (bootstrap.Dropdown.getInstance(btn)) return;
        new bootstrap.Dropdown(btn, {
            boundary: 'viewport',
            popperConfig: function (defaultBsPopperConfig) {
                return Object.assign({}, defaultBsPopperConfig, { strategy: 'fixed' });
            }
        });
    });


    // History modal loader
    var historyModal = document.getElementById('historyModal');
    if (historyModal) {
        historyModal.addEventListener('show.bs.modal', function (event) {
            var trigger = event.relatedTarget;
            var url = trigger ? trigger.getAttribute('data-url') : null;
            var loading = historyModal.querySelector('.js-history-loading');
            var empty = historyModal.querySelector('.js-history-empty');
            var list = historyModal.querySelector('.js-history-list');
            if (loading) loading.classList.remove('d-none');
            if (empty) empty.classList.add('d-none');
            if (list) { list.classList.add('d-none'); list.innerHTML = ''; }
            if (!url) return;

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function(r){ return r.json(); })
                .then(function(data){
                    if (loading) loading.classList.add('d-none');
                    var items = (data && data.items) ? data.items : [];
                    if (!items.length) {
                        if (empty) empty.classList.remove('d-none');
                        return;
                    }
                    if (!list) return;
                    list.classList.remove('d-none');
                    items.forEach(function(item){
                        var wrapper = document.createElement('div');
                        wrapper.className = 'border rounded p-3 mb-2';
                        wrapper.innerHTML =
                            '<div class="d-flex justify-content-between gap-2">' +
                              '<div><strong>' + (item.subject || '') + '</strong><div class="text-muted small">' + (item.created_at || '') + '</div></div>' +
                              '<div class="text-muted small">' + (item.email || '') + '</div>' +
                            '</div>' +
                            (item.body_html ? ('<hr><div style="white-space: normal;">' + item.body_html + '</div>') : '');
                        list.appendChild(wrapper);
                    });
                })
                .catch(function(){
                    if (loading) loading.classList.add('d-none');
                    if (empty) empty.classList.remove('d-none');
                });
        });
    }
});

// Trip dropdown search + selection (lazy load + search + infinite scroll)
(function () {
    const searchInput = document.getElementById('trip-search-input');
    const tripIdInput = document.getElementById('trip-id-input');
    const dropdown = document.getElementById('trip-dropdown');
    const listEl = document.getElementById('trip-dropdown-list');
    const loadingEl = document.getElementById('trip-dropdown-loading');
    const emptyEl = document.getElementById('trip-dropdown-empty');
    if (!searchInput || !dropdown || !listEl || !tripIdInput) return;

    const apiUrl = @json(route('admin.trip-bookings.trips-search'));

    let currentTerm = '';
    let currentPage = 1;
    let nextPage = null;
    let isLoading = false;
    let debounceTimer = null;

    function openDropdown() {
        dropdown.classList.remove('d-none');
    }

    function closeDropdown() {
        dropdown.classList.add('d-none');
    }

    function setLoading(state) {
        isLoading = state;
        if (loadingEl) loadingEl.classList.toggle('d-none', !state);
    }

    function clearList() {
        listEl.innerHTML = '';
        if (emptyEl) emptyEl.classList.add('d-none');
    }

    function renderTripCard(item) {
        const div = document.createElement('div');
        div.className = 'guiding-card border-0 border-bottom';
        div.dataset.tripId = item.id;
        div.dataset.label = item.title;
        const placeholderUrl = @json(asset('images/placeholder_guide.jpg'));
        div.innerHTML = `
            <div class="card-body py-2 px-2 d-flex align-items-center">
                <div class="me-3">
                    <img src="${item.thumbnail_url}"
                         alt="Trip thumbnail"
                         class="rounded"
                         loading="lazy"
                         onerror="this.onerror=null;this.src='${placeholderUrl}';"
                         style="width: 40px; height: 40px; object-fit: cover;">
                </div>
                <div class="flex-grow-1">
                    <div class="fw-semibold">${item.title}</div>
                    <div class="text-muted small">
                        ID #${item.id}${item.location ? ' · ' + item.location : ''}
                    </div>
                </div>
            </div>
        `;

        div.addEventListener('click', function () {
            const id = this.dataset.tripId;
            const label = this.dataset.label || ('ID #' + id);
            tripIdInput.value = id;
            searchInput.value = label;

            const errorEl = document.getElementById('trip-error');
            if (errorEl) errorEl.classList.add('d-none');

            closeDropdown();
        });

        return div;
    }

    function loadTrips({ reset = false } = {}) {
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

        fetch(apiUrl + '?' + params.toString(), {
            headers: { 'Accept': 'application/json' },
        })
            .then(r => r.json())
            .then(json => {
                const data = Array.isArray(json.data) ? json.data : [];

                if (reset && data.length === 0) {
                    if (emptyEl) emptyEl.classList.remove('d-none');
                } else {
                    if (emptyEl) emptyEl.classList.add('d-none');
                }

                data.forEach(item => listEl.appendChild(renderTripCard(item)));

                nextPage = json.next_page || null;
                currentPage = json.current_page || currentPage;
            })
            .catch(() => {
                if (reset && emptyEl) {
                    emptyEl.textContent = 'Failed to load trips.';
                    emptyEl.classList.remove('d-none');
                }
            })
            .finally(() => setLoading(false));
    }

    function ensureInitialLoaded() {
        if (!listEl.childElementCount && !isLoading) {
            loadTrips({ reset: true });
        }
    }

    searchInput.addEventListener('focus', function () {
        openDropdown();
        ensureInitialLoaded();
    });
    searchInput.addEventListener('click', function () {
        openDropdown();
        ensureInitialLoaded();
    });

    searchInput.addEventListener('input', function () {
        currentTerm = this.value.toLowerCase().trim();
        if (debounceTimer) window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(() => loadTrips({ reset: true }), 250);
    });

    dropdown.addEventListener('scroll', function () {
        if (!nextPage || isLoading) return;
        const threshold = 40;
        if (dropdown.scrollTop + dropdown.clientHeight + threshold >= dropdown.scrollHeight) {
            currentPage = nextPage;
            loadTrips();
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
    const form = document.querySelector('#manualTripBookingModal form');
    if (!form) return;
    form.addEventListener('submit', function () {
        const btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Creating…';
    });
});
</script>
