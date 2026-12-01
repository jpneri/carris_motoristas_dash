/**
 * Utilitários mobile para jogos Carris (scroll, zoom, resize).
 */
(function () {
    'use strict';

    var MIN_SIZE = 48;
    var resizeTimer = null;

    function lockScroll() {
        window.scrollTo(0, 0);
    }

    function installScrollLock() {
        document.addEventListener('touchmove', function (e) {
            var el = document.querySelector('.jogos-wrap--tetris, .jogos-wrap--cobra');
            if (!el) return;
            if (el.contains(e.target)) {
                e.preventDefault();
            }
        }, { passive: false });

        if (window.visualViewport) {
            window.visualViewport.addEventListener('scroll', lockScroll);
            window.visualViewport.addEventListener('resize', function () {
                if (window.visualViewport.scale !== 1) {
                    lockScroll();
                }
            });
        }

        window.addEventListener('scroll', lockScroll, { passive: true });
    }

    function installDoubleTapGuard() {
        var wrap = document.querySelector('.jogos-wrap--tetris, .jogos-wrap--cobra');
        if (!wrap) return;

        var lastEnd = 0;

        wrap.addEventListener('touchend', function (e) {
            var now = Date.now();
            if (now - lastEnd < 300) {
                e.preventDefault();
            }
            lastEnd = now;
        }, { passive: false });
    }

    /**
     * @param {HTMLAnchorElement} el
     * @param {string} [href]
     */
    function bindGameLink(el, href) {
        if (!el) return;

        var target = href || el.getAttribute('href');
        if (!target) return;

        var touchUsed = false;

        el.addEventListener('touchstart', function () {
            touchUsed = true;
        }, { passive: true });

        el.addEventListener('touchend', function (e) {
            e.preventDefault();
            window.location.href = target;
            setTimeout(function () {
                touchUsed = false;
            }, 450);
        }, { passive: false });

        el.addEventListener('click', function (e) {
            if (touchUsed) {
                e.preventDefault();
            }
        });
    }

    function debounced(fn, ms) {
        return function () {
            var args = arguments;
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                fn.apply(null, args);
            }, ms || 100);
        };
    }

    /**
     * @param {HTMLElement} el
     * @param {function} fn
     */
    function bindGameButton(el, fn) {
        if (!el || typeof fn !== 'function') return;

        var lastFire = 0;
        var touchUsed = false;

        function run() {
            var now = Date.now();
            if (now - lastFire < 80) return;
            lastFire = now;
            fn();
        }

        el.addEventListener('touchstart', function () {
            touchUsed = true;
        }, { passive: true });

        el.addEventListener('touchend', function (e) {
            e.preventDefault();
            run();
            setTimeout(function () {
                touchUsed = false;
            }, 450);
        }, { passive: false });

        el.addEventListener('click', function (e) {
            if (touchUsed) {
                e.preventDefault();
                return;
            }
            run();
        });
    }

    function installViewportRefresh(callback) {
        var run = debounced(callback, 120);
        window.addEventListener('resize', run);
        window.addEventListener('orientationchange', function () {
            lockScroll();
            run();
        });
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', run);
        }
        lockScroll();
    }

    window.JogosMobile = {
        MIN_CANVAS_SIZE: MIN_SIZE,
        lockScroll: lockScroll,
        installScrollLock: installScrollLock,
        installDoubleTapGuard: installDoubleTapGuard,
        debounced: debounced,
        bindGameButton: bindGameButton,
        bindGameLink: bindGameLink,
        installViewportRefresh: installViewportRefresh,
        isValidCanvasSize: function (w, h) {
            return w >= MIN_SIZE && h >= MIN_SIZE;
        }
    };

    if (document.documentElement.classList.contains('jogos-game-active')) {
        installScrollLock();
        installDoubleTapGuard();
        lockScroll();

        var backLink = document.querySelector('.tetris-back, .cobra-back');
        if (backLink && window.JogosMobile.bindGameLink) {
            bindGameLink(backLink);
        }
    }
})();
