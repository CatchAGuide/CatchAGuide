{{-- Clicks on <x-favourite-heart> anywhere on the page (also cards loaded later): one POST, then
     every heart of the same listing on the page updates. Guests get the login modal. --}}
<div class="visually-hidden" aria-live="polite" data-fav-live></div>
<script>
(function () {
    if (window.cagFavouriteHearts) {
        return;
    }
    window.cagFavouriteHearts = true;

    var failed = @json(__('guide_area.customer.favourites.failed'));

    function setState(key, saved) {
        document.querySelectorAll('[data-fav-key="' + key + '"]').forEach(function (heart) {
            var label = saved ? heart.dataset.labelUnsave : heart.dataset.labelSave;
            heart.classList.toggle('is-saved', saved);
            heart.setAttribute('aria-pressed', saved ? 'true' : 'false');
            heart.setAttribute('aria-label', label);
            heart.setAttribute('title', label);
        });
    }

    function announce(message) {
        var live = document.querySelector('[data-fav-live]');
        if (live) {
            live.textContent = message;
        }
    }

    document.addEventListener('click', function (event) {
        var heart = event.target.closest('[data-fav-toggle]');
        if (!heart) {
            return;
        }
        // The heart sits on the card image, which is a link or a gallery: don't open the listing.
        event.preventDefault();
        event.stopPropagation();
        if (heart.classList.contains('is-busy')) {
            return;
        }

        var key = heart.dataset.favKey;
        var wasSaved = heart.classList.contains('is-saved');
        var token = document.querySelector('meta[name="csrf-token"]');

        heart.classList.add('is-busy');
        setState(key, !wasSaved);

        fetch(heart.dataset.favUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.content : ''
            }
        }).then(function (response) {
            if (response.status === 401 || response.status === 419) {
                setState(key, wasSaved);
                if (typeof window.openLoginModal === 'function') {
                    window.openLoginModal();
                }
                return null;
            }
            if (!response.ok) {
                throw new Error('favourite ' + response.status);
            }
            return response.json();
        }).then(function (data) {
            if (data) {
                setState(key, data.saved);
                announce(data.message);
            }
        }).catch(function () {
            setState(key, wasSaved);
            announce(failed);
        }).finally(function () {
            heart.classList.remove('is-busy');
        });
    }, true);
})();
</script>
