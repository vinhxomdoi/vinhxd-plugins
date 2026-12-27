/* XD Extra – frontend (không cần jQuery) */
(function () {
    'use strict';
    var W = window, D = document, body = D.body;
    var totop = D.getElementById('xd-back-to-top');

    /* ------------------------------------------------------------
     * 1. Né chatbot, thanh đáy, cookie bar... cho mọi nút nổi của XD Extra
     *    Đo vị trí thật rồi đẩy lên bằng --xd-up (translate, không gây giật layout).
     *    Chỉ đo khi có thay đổi (widget mới, đổi class, đổi cỡ), không đo lúc cuộn.
     *    Widget lạ: thêm thuộc tính data-xd-avoid vào phần tử cần né.
     * ---------------------------------------------------------- */
    var floats = [].slice.call(D.querySelectorAll('.xd-fixed:not(.xd-cta--side),#xd-back-to-top'));
    if (floats.length) {
        var KNOWN = [
            '.vxcb-launch', '.vxcb-teaser', '.vxcb.is-open .vxcb-panel',            // Vĩnh XD Chatbot
            '.xd-cta-bar', '.xdw-mbar', '.xdh-mbar', '.vor-mbar', '.vxo-mbar', '.vxt-bar', // thanh đáy XD Extra / VinhXD Ô tô
            '.fb_dialog', '.fb_dialog iframe', '.zalo-chat-widget', '.widget-visible iframe', '#tawk-bubble-container',
            '.crisp-client a[role="button"]', '#chat-widget-container', '.grecaptcha-badge', '[data-xd-avoid]'
        ].join(',');
        var WATCH = '.vxcb,.vxo-mbar,.vxt-bar,.fb_dialog,.zalo-chat-widget,.widget-visible,.crisp-client,[data-xd-avoid]';
        var OWN = '.xd-fixed,#xd-back-to-top,script,style,link,template,noscript,#wpadminbar';
        var seen = [], timer = 0, frame = 0;

        var obstacles = function (vh) {
            var out = [], list = [].slice.call(D.querySelectorAll(KNOWN)), known = list.length;
            // Widget lạ thường gắn thẳng vào <body> với position: fixed.
            [].forEach.call(body.children, function (el) {
                if (!el.matches(OWN) && list.indexOf(el) < 0) list.push(el);
            });
            list.forEach(function (el, i) {
                var cs = W.getComputedStyle(el);
                if (cs.display === 'none' || cs.visibility === 'hidden') return;
                if (i >= known && (cs.position !== 'fixed' || cs.opacity === '0' || cs.pointerEvents === 'none')) return;
                var r = el.getBoundingClientRect();
                if (r.width < 16 || r.height < 16 || r.top >= vh - 2 || r.bottom <= 0) return;
                if (i >= known && r.height > vh * 0.45) return; // lớp phủ toàn màn hình
                out.push({ l: r.left, r: r.right, b: vh - r.bottom, t: vh - r.top, g: 14 });
            });
            return out;
        };

        var place = function () {
            frame = 0;
            var vh = W.innerHeight, obs = obstacles(vh);
            floats.map(function (el) {
                if (!el.offsetWidth) return null;
                var cs = W.getComputedStyle(el);
                return { el: el, l: parseFloat(cs.left) || 0, w: el.offsetWidth, h: el.offsetHeight, base: parseFloat(cs.bottom) || 0 };
            }).filter(Boolean).sort(function (a, b) { return a.base - b.base; }).forEach(function (f) {
                var b = f.base, moved = true, guard = 0;
                while (moved && guard++ < 12) {
                    moved = false;
                    obs.forEach(function (o) {
                        if (f.l < o.r + 6 && f.l + f.w > o.l - 6 && b < o.t + o.g && b + f.h > o.b - o.g) { b = o.t + o.g; moved = true; }
                    });
                }
                var up = Math.round(b - f.base), away = up > vh * 0.4;
                if (away) up = 0;
                if (f.el.xdUp !== up) { f.el.xdUp = up; f.el.style.setProperty('--xd-up', up + 'px'); }
                f.el.classList.toggle('xd-away', away);
                if (!away) obs.push({ l: f.l, r: f.l + f.w, b: b, t: b + f.h, g: 6 });
            });
        };
        var run = function () { if (!frame) frame = W.requestAnimationFrame(place); };
        var later = function () { run(); clearTimeout(timer); timer = setTimeout(run, 350); }; // đo lại sau khi hiệu ứng trượt xong

        var attrs = W.MutationObserver && new MutationObserver(later);
        var sizes = W.ResizeObserver && new ResizeObserver(later);
        var watch = function () {
            [].forEach.call(D.querySelectorAll(WATCH), function (el) {
                if (seen.indexOf(el) > -1) return;
                seen.push(el);
                if (attrs) attrs.observe(el, { attributes: true, subtree: el.classList.contains('vxcb'), attributeFilter: ['class', 'style', 'hidden'] });
                if (sizes) sizes.observe(el);
            });
        };
        if (W.MutationObserver) {
            new MutationObserver(function () { watch(); later(); setTimeout(later, 1500); }).observe(body, { childList: true });
        }
        W.addEventListener('resize', later, { passive: true });
        W.addEventListener('load', function () { watch(); later(); setTimeout(later, 3000); });
        watch();
        run();
    }

    /* ------------------------------------------------------------
     * 2. Nút lên đầu trang
     * ---------------------------------------------------------- */
    if (totop) {
        var ring = totop.classList.contains('xd-totop--ring'), ticking = false;
        var update = function () {
            ticking = false;
            var y = W.pageYOffset;
            totop.classList.toggle('show', y > 300);
            if (ring) totop.style.setProperty('--xd-p', Math.min(100, Math.round(y / Math.max(1, D.documentElement.scrollHeight - W.innerHeight) * 100)));
        };
        W.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; W.requestAnimationFrame(update); }
        }, { passive: true });
        update();
    }

    /* ------------------------------------------------------------
     * 3. Bấm nút
     * ---------------------------------------------------------- */
    var closeUuDai = function () {
        [].forEach.call(D.querySelectorAll('.xd-uudai-overlay'), function (o) { o.style.display = 'none'; });
    };
    D.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        closeUuDai();
        var f = D.querySelector('.xd-cta-fab[open]');
        if (f) { f.open = false; f.querySelector('summary').focus(); }
    });
    D.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;

        // Cụm "Gom vào 1 nút": bấm ra ngoài hoặc chọn 1 kênh thì đóng lại
        var fab = D.querySelector('.xd-cta-fab[open]');
        if (fab && !t.closest('.xd-cta-fab > summary')) fab.open = false;

        if (t.closest('#xd-back-to-top')) {
            var reduce = W.matchMedia && W.matchMedia('(prefers-reduced-motion: reduce)').matches;
            W.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
            return;
        }

        // [xd_uu_dai]: mở JetPopup
        var jp = t.closest('[data-xd-jetpopup]');
        if (jp) {
            var pid = parseInt(jp.getAttribute('data-xd-jetpopup'), 10);
            if (W.JetPopupFrontend && W.JetPopupFrontend.popupManager) {
                W.JetPopupFrontend.popupManager.openPopup(pid);
            } else if (W.jQuery) {
                W.jQuery(D).trigger('jet-popup/open-popup', { id: pid });
            }
            return;
        }

        // [xd_uu_dai]: popup form nội bộ
        var op = t.closest('[data-xd-open]');
        if (op) {
            var box = D.getElementById(op.getAttribute('data-xd-open'));
            if (box) {
                box.style.display = 'flex';
                var x = box.querySelector('.xd-uudai-close');
                if (x) x.focus();
            }
            return;
        }
        if (t.closest('.xd-uudai-close') || t.classList.contains('xd-uudai-overlay')) closeUuDai();

        // [xd_lien_he]: tải Google Maps khi khách bấm
        var mb = t.closest('[data-xd-map]');
        if (mb) {
            var wrap = mb.closest('.xd-lh-map');
            if (wrap && !wrap.querySelector('iframe')) {
                var f = D.createElement('iframe');
                f.src = mb.getAttribute('data-xd-map');
                f.title = 'Bản đồ';
                f.loading = 'lazy';
                f.referrerPolicy = 'no-referrer-when-downgrade';
                f.setAttribute('allowfullscreen', '');
                wrap.appendChild(f);
                wrap.classList.add('is-loaded');
            }
        }
    });
})();
