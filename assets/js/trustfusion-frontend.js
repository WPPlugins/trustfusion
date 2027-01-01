(function () {

    // ── Read More / Show Less ──────────────────────────────────────────
    function initReadMore(root) {
        root = root || document;
        root.querySelectorAll('.tf-read-more-btn').forEach(function (btn) {
            if (btn._tfBound) return;
            btn._tfBound = true;
            btn.addEventListener('click', function () {
                var wrap = btn.closest('.tf-text');
                if (!wrap) return;
                var s = wrap.querySelector('.tf-text-short');
                var f = wrap.querySelector('.tf-text-full');
                if (s) s.hidden = true;
                if (f) f.hidden = false;
            });
        });
        root.querySelectorAll('.tf-read-less-btn').forEach(function (btn) {
            if (btn._tfBound) return;
            btn._tfBound = true;
            btn.addEventListener('click', function () {
                var wrap = btn.closest('.tf-text');
                if (!wrap) return;
                var s = wrap.querySelector('.tf-text-short');
                var f = wrap.querySelector('.tf-text-full');
                if (f) f.hidden = true;
                if (s) s.hidden = false;
            });
        });
    }

    // ── Carousel (grid/list have none; used by the carousel layout and
    //    review-multi.php's carousel branch) ─────────────────────────────
    function initCarousels(root) {
        root = root || document;
        var GAP = 16;

        root.querySelectorAll('.tf-carousel-outer').forEach(function (wrap) {
            if (wrap._tfBound) return;
            wrap._tfBound = true;

            var viewport = wrap.querySelector('.tf-carousel-wrapper');
            var track    = wrap.querySelector('.tf-carousel-track');
            var dotsWrap = wrap.querySelector('.tf-carousel-dots');
            var btnPrev  = wrap.querySelector('.tf-carousel-prev');
            var btnNext  = wrap.querySelector('.tf-carousel-next');
            if (!viewport || !track || !dotsWrap) return;
            var page  = 0;
            var timer;
            var hovering = false;
            var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');

            // Arrows sit on the card edges so the cards line up with the rest of the page.
            // Where there is no room for half an arrow outside, move the cards in instead.
            function fitArrows() {
                if (!btnNext) return;
                wrap.classList.remove('tf-arrows-indent');
                var box = wrap.getBoundingClientRect();
                var need = btnNext.offsetWidth / 2;
                var left = 0;
                var right = document.documentElement.clientWidth;
                for (var el = wrap.parentElement; el && el !== document.body && el !== document.documentElement; el = el.parentElement) {
                    if (getComputedStyle(el).overflowX !== 'visible') {
                        var r = el.getBoundingClientRect();
                        left = Math.max(left, r.left);
                        right = Math.min(right, r.right);
                    }
                }
                if (box.width && (box.left - left < need || right - box.right < need)) {
                    wrap.classList.add('tf-arrows-indent');
                }
            }

            // Re-queried live (not cached) so pageCount() stays correct after a
            // review is hidden and its slide removed from the DOM via _tfRefresh().
            function slides() { return wrap.querySelectorAll('.tf-carousel-slide'); }

            // Cards per view follow the carousel's own width (not the screen), so
            // they never get squeezed below MIN_CARD even beside a side panel.
            var MIN_CARD = 260;
            function visible() {
                var v = Math.max(1, Math.min(3, Math.floor((viewport.offsetWidth + GAP) / (MIN_CARD + GAP))));
                // Inline layout: one review at a time on tablet and smaller, so each dot is one review.
                if (v > 1 && window.innerWidth <= 1024 && wrap.closest('.tf-layout-carousel-inline-option-main')) v = 1;
                if (wrap._tfV !== v) {
                    wrap._tfV = v;
                    wrap.style.setProperty('--tf-v', v);
                }
                return v;
            }

            // A position is the first card in view, so every move is exactly one review.
            function step() {
                var first = slides()[0];
                return first ? first.getBoundingClientRect().width + GAP : viewport.offsetWidth + GAP;
            }

            function offsetFor(p) {
                var max = Math.max(0, track.scrollWidth - viewport.offsetWidth);
                return Math.min(p * step(), max);
            }

            // Number of positions: the last one shows the final card at the right edge.
            function pageCount() {
                return Math.max(1, slides().length - visible() + 1);
            }

            function buildDots() {
                var p = pageCount();
                dotsWrap.innerHTML = '';
                wrap.classList.toggle('tf-single-page', p <= 1);
                if (p <= 1) return;
                if (p > 12) {
                    var counter = document.createElement('span');
                    counter.className = 'tf-carousel-counter';
                    counter.textContent = '1 / ' + p;
                    dotsWrap.appendChild(counter);
                    return;
                }
                for (var i = 0; i < p; i++) {
                    var dot = document.createElement('span');
                    dot.className = 'tf-dot' + (i === page ? ' tf-dot-active' : '');
                    (function (idx) {
                        dot.addEventListener('click', function () { goTo(idx); });
                    })(i);
                    dotsWrap.appendChild(dot);
                }
            }

            function updateDots() {
                var counter = dotsWrap.querySelector('.tf-carousel-counter');
                if (counter) { counter.textContent = (page + 1) + ' / ' + pageCount(); return; }
                dotsWrap.querySelectorAll('.tf-dot').forEach(function (d, i) {
                    d.classList.toggle('tf-dot-active', i === page);
                });
            }

            function goTo(p) {
                var total = pageCount();
                page = ((p % total) + total) % total;
                track.style.transform = 'translateX(-' + offsetFor(page) + 'px)';
                updateDots();
            }

            // Never more than one timer, and none while someone is reading or interacting.
            function startTimer() {
                stopTimer();
                if (hovering || wrap.contains(document.activeElement) && document.activeElement.matches(':focus-visible')) return;
                if (reduceMotion && reduceMotion.matches) return;
                timer = setInterval(function () { if (!document.hidden) goTo(page + 1); }, 5000);
            }
            function stopTimer()  { clearInterval(timer); }

            visible();
            fitArrows();
            visible();
            buildDots();
            if (btnPrev) btnPrev.addEventListener('click', function () { goTo(page - 1); startTimer(); });
            if (btnNext) btnNext.addEventListener('click', function () { goTo(page + 1); startTimer(); });
            // Mouse only: a tap on a touch screen must not pause the slider for good.
            wrap.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') { hovering = true; stopTimer(); } });
            wrap.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') { hovering = false; startTimer(); } });
            wrap.addEventListener('focusin', function () { if (document.activeElement.matches(':focus-visible')) stopTimer(); });
            wrap.addEventListener('focusout', function () { setTimeout(startTimer, 0); });
            startTimer();

            // ── Mouse / touch drag: follow the pointer, then snap to the next or previous page ──
            var drag = null;
            var DRAG_START = 6;                       // px before a press becomes a drag
            function onDown(e) {
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                if (e.target.closest('a, button, input, textarea, select')) return;
                // Leave the review text's own scrollbar alone.
                var scroller = e.target.closest('.tf-inline-text');
                if (scroller && e.clientX > scroller.getBoundingClientRect().left + scroller.clientWidth) return;
                drag = { x: e.clientX, y: e.clientY, base: offsetFor(page), moved: false, id: e.pointerId };
            }
            function onMove(e) {
                if (!drag || e.pointerId !== drag.id) return;
                var dx = e.clientX - drag.x;
                if (!drag.moved) {
                    if (Math.abs(dx) < DRAG_START) return;
                    if (Math.abs(e.clientY - drag.y) > Math.abs(dx)) { drag = null; return; } // vertical gesture
                    drag.moved = true;
                    stopTimer();
                    track.style.transition = 'none';
                    wrap.classList.add('tf-dragging');
                    if (window.getSelection) window.getSelection().removeAllRanges();
                    try { viewport.setPointerCapture(e.pointerId); } catch (err) {}
                }
                // Rubber-band at the first/last page instead of wrapping around.
                var max = Math.max(0, track.scrollWidth - viewport.offsetWidth);
                var pos = drag.base - dx;
                if (pos < 0) pos = pos / 3;
                else if (pos > max) pos = max + (pos - max) / 3;
                track.style.transform = 'translateX(' + (-pos) + 'px)';
            }
            function onUp(e) {
                if (!drag || e.pointerId !== drag.id) return;
                var d = drag; drag = null;
                if (!d.moved) { startTimer(); return; }
                var dx = e.clientX - d.x;
                wrap.classList.remove('tf-dragging');
                track.style.transition = '';
                var target = page;
                // Move by the number of cards dragged past, at least one for a deliberate swipe.
                if (Math.abs(dx) > Math.min(60, step() * 0.15)) target = page + (dx < 0 ? 1 : -1) * Math.max(1, Math.round(Math.abs(dx) / step()));
                target = Math.max(0, Math.min(pageCount() - 1, target));
                goTo(target);
                startTimer();
                // A drag shouldn't also count as a click on whatever is under the pointer.
                var swallow = function (ev) { ev.stopPropagation(); ev.preventDefault(); };
                viewport.addEventListener('click', swallow, { capture: true, once: true });
                setTimeout(function () { viewport.removeEventListener('click', swallow, true); }, 0);
            }
            viewport.addEventListener('pointerdown', onDown);
            viewport.addEventListener('pointermove', onMove);
            viewport.addEventListener('pointerup', onUp);
            viewport.addEventListener('pointercancel', onUp);
            viewport.addEventListener('dragstart', function (e) { e.preventDefault(); });

            var resizeTO;
            window.addEventListener('resize', function () {
                clearTimeout(resizeTO);
                resizeTO = setTimeout(function () { fitArrows(); page = 0; buildDots(); goTo(0); }, 200);
            });

            // Lets initHideButtons() below rebuild dots/count and re-clamp
            // position after a review is hidden out of this carousel.
            wrap._tfRefresh = function () { page = 0; buildDots(); goTo(0); };

            // Re-flow when the carousel's own width changes (side panels, theme layouts), not just the window.
            if (window.ResizeObserver) {
                var lastW = viewport.offsetWidth;
                new ResizeObserver(function () {
                    if (viewport.offsetWidth === lastW) return;
                    lastW = viewport.offsetWidth;
                    clearTimeout(resizeTO);
                    resizeTO = setTimeout(function () { page = 0; buildDots(); goTo(0); }, 120);
                }).observe(viewport);
            }
        });
    }

    // ── Hide Review (admin only) ──────────────────────────────────────
    function initHideButtons(root) {
        root = root || document;
        if (!window.trustfusionFrontend) return; // nonce not available — not admin

        root.querySelectorAll('.tf-hide-btn').forEach(function (btn) {
            if (btn._tfBound) return;
            btn._tfBound = true;
            btn.addEventListener('click', function () {
                var reviewId = btn.getAttribute('data-review-id');
                var placeId  = btn.getAttribute('data-place-id');
                var card     = btn.closest('.tf-card, .tf-row, .tf-carousel-slide');
                var tfWrap   = btn.closest('.tf-wrap');
                var carouselOuter = btn.closest('.tf-carousel-outer');

                var label = btn.textContent;
                btn.disabled    = true;
                btn.textContent = '…';

                var fd = new FormData();
                fd.append('action',    'trustfusion_toggle_hidden_review');
                fd.append('nonce',     trustfusionFrontend.nonce);
                fd.append('review_id', reviewId);
                fd.append('place_id',  placeId);

                fetch(trustfusionFrontend.ajaxurl, { method: 'POST', body: fd })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (!res.success) {
                            btn.disabled    = false;
                            btn.textContent = label;
                            return;
                        }
                        // Fade card out and remove
                        if (card) {
                            card.style.transition = 'opacity .3s';
                            card.style.opacity    = '0';
                            setTimeout(function () {
                                card.remove();
                                updateHeaderRating(tfWrap, res.data);
                                // Removing a slide changes the page count, so the
                                // carousel's own inline script needs to rebuild its
                                // dots/counter and re-clamp position.
                                if (carouselOuter && carouselOuter._tfRefresh) {
                                    carouselOuter._tfRefresh();
                                }
                            }, 320);
                        } else {
                            updateHeaderRating(tfWrap, res.data);
                        }
                    })
                    .catch(function () {
                        btn.disabled    = false;
                        btn.textContent = label;
                    });
            });
        });
    }

    function updateHeaderRating(tfWrap, data) {
        if (!tfWrap || data.avg_rating === undefined) return;
        var avg    = parseFloat(data.avg_rating) || 0;
        var count  = parseInt(data.count, 10)    || 0;
        var filled = Math.round(avg);
        var stars  = '★'.repeat(filled) + '☆'.repeat(5 - filled);

        // Single-location header
        var starsEl = tfWrap.querySelector('.tf-profile .tf-stars');
        var numEl   = tfWrap.querySelector('.tf-profile .tf-rating-num');
        var totEl   = tfWrap.querySelector('.tf-profile .tf-rating-total');
        if (starsEl) starsEl.textContent = stars;
        if (numEl)   numEl.textContent   = avg.toFixed(1) + '/5';
        if (totEl)   totEl.textContent   = '(' + count + ')';

        // Multi-location aggregate header
        var aggNum = tfWrap.querySelector('.tf-agg-num');
        var aggSub = tfWrap.querySelector('.tf-agg-sub');
        if (aggNum) aggNum.textContent = avg.toFixed(1);
        // Rebuild multi stars
        var multiStars = tfWrap.querySelector('.tf-multi-stars');
        if (multiStars) {
            var spans = '';
            for (var i = 1; i <= 5; i++) {
                spans += '<span class="' + (i <= filled ? 'tf-star-full' : 'tf-star-empty') + '">★</span>';
            }
            spans += '<strong class="tf-agg-num">' + avg.toFixed(1) + '</strong>';
            multiStars.innerHTML = spans;
        }
    }

    function init() {
        initReadMore();
        initCarousels();
        initHideButtons();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
