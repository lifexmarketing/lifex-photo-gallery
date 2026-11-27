/* LifeX Photo Gallery — frontend interactions */
(function () {
    'use strict';

    // ── Lightbox ─────────────────────────────────────────────────────────────
    // Initialize eagerly so GLightbox intercepts the very first click.
    // Call initLightbox() again after injecting new items (infinite scroll).
    let lxpgLightbox = null;

    function initLightbox() {
        if (typeof GLightbox === 'undefined') return;
        if (lxpgLightbox) lxpgLightbox.destroy();
        lxpgLightbox = GLightbox({
            selector: '.glightbox',
            touchNavigation: true,
            loop: true,
            autoplayVideos: false,
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initLightbox);
    } else {
        initLightbox();
    }

    // ── Restore scroll position after filter navigation ─────────────────────
    // When the page reloads due to a category/tag/location filter, scroll back
    // to the gallery instead of landing at the top of the page.
    document.addEventListener('DOMContentLoaded', function () {
        const params = new URLSearchParams(window.location.search);
        if ( params.has('lxpg_cat') || params.has('lxpg_tag') || params.has('lxpg_loc') || params.has('lxpg_s') ) {
            const gallery = document.getElementById('lxpg-gallery');
            if (!gallery) return;
            gallery.scrollIntoView({ block: 'start', behavior: 'instant' });
        }
    });

    // ── Location dropdown filter ─────────────────────────────────────────────
    const locationSelect = document.getElementById('lxpg-location-select');
    if (locationSelect) {
        locationSelect.addEventListener('change', function () {
            const locId   = this.value;
            const baseUrl = this.dataset.baseUrl || window.location.pathname;
            const url     = new URL(baseUrl, window.location.origin);

            const existingCat = new URLSearchParams(window.location.search).get('lxpg_cat');
            if (existingCat) url.searchParams.set('lxpg_cat', existingCat);

            const existingSearch = new URLSearchParams(window.location.search).get('lxpg_s');
            if (existingSearch) url.searchParams.set('lxpg_s', existingSearch);

            if (locId && locId !== '0') {
                url.searchParams.set('lxpg_loc', locId);
            } else {
                url.searchParams.delete('lxpg_loc');
            }
            window.location.href = url.toString() + '#lxpg-gallery';
        });
    }

    // ── Search: submit on Enter, auto-submit on clear ────────────────────────
    const searchInput = document.querySelector('.lxpg-search-input');
    if (searchInput) {
        // Submit the form when user presses Enter (form handles it natively),
        // but also submit when the field is cleared so results reset immediately.
        searchInput.addEventListener('search', function () {
            this.closest('form').submit();
        });
    }

    // ── Load More + Infinite Scroll ──────────────────────────────────────────
    const grid     = document.getElementById('lxpg-grid');
    const loadMore = document.querySelector('.lxpg-load-more');

    if (loadMore && grid && typeof lxpgData !== 'undefined') {
        let loading = false;

        function loadNextPage() {
            if (loading || loadMore.disabled || !loadMore.parentElement) return;

            loading          = true;
            loadMore.disabled    = true;
            loadMore.textContent = 'Loading…';

            const paged    = parseInt(loadMore.dataset.paged, 10);
            const maxPages = parseInt(loadMore.dataset.maxPages, 10);
            const perPage  = parseInt(document.querySelector('.lxpg-gallery')?.dataset.perPage || 12, 10);
            const cat      = loadMore.dataset.cat    || '0';
            const loc      = loadMore.dataset.loc    || '0';
            const tag      = loadMore.dataset.tag    || '';
            const search   = loadMore.dataset.search || '';

            const body = new URLSearchParams({
                action:   'lxpg_load_more',
                nonce:    lxpgData.nonce,
                per_page: perPage,
                paged:    paged,
                lxpg_cat: cat,
                lxpg_loc: loc,
                lxpg_tag: tag,
                lxpg_s:   search,
            });

            fetch(lxpgData.ajaxUrl, {
                method:  'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body:    body.toString(),
            })
            .then(r => r.json())
            .then(resp => {
                loading = false;
                if (!resp.success) return;

                grid.insertAdjacentHTML('beforeend', resp.data.html);
                initLightbox();

                if (resp.data.hasMore && paged < maxPages) {
                    loadMore.dataset.paged   = paged + 1;
                    loadMore.disabled        = false;
                    loadMore.textContent     = 'Load More';
                } else {
                    observer.disconnect();
                    loadMore.closest('.lxpg-pagination')?.remove();
                }
            })
            .catch(() => {
                loading              = false;
                loadMore.disabled    = false;
                loadMore.textContent = 'Load More';
            });
        }

        // Manual click still works
        loadMore.addEventListener('click', loadNextPage);

        // Auto-trigger when the button scrolls into view (infinite scroll)
        const observer = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting) loadNextPage();
        }, { rootMargin: '400px' });
        observer.observe(loadMore);
    }

})();
