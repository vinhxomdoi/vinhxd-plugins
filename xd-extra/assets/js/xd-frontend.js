/* XD Extra – frontend (không cần jQuery) */
(function () {
    'use strict';

    // Nút lên đầu trang: cuộn passive + requestAnimationFrame + tự né widget chat góc dưới phải
    var btn = document.getElementById('xd-back-to-top');
    if (btn) {
        var avoidChat = function () {
            if (!btn.classList.contains('xd-totop-right')) return;
            var vh = window.innerHeight || document.documentElement.clientHeight || 0;
            var vw = window.innerWidth || document.documentElement.clientWidth || 0;
            if (!vh || !vw) return;
            var selectors = [
                '#vxcb-launcher', '#vxcb-btn', '.vxcb-fab', '.vxcb-launcher', '.vxcb-btn',
                '.vxcb-bubble', '.vxcb-greet', '.vxcb-tip',
                '#tawk-bubble-container', '.fb_dialog', '.crisp-client a[role="button"]'
            ];
            var maxBottom = 0;
            var nodes = document.querySelectorAll(selectors.join(','));
            for (var i = 0; i < nodes.length; i++) {
                var el = nodes[i];
                if (!el || el === btn) continue;
                var cs = window.getComputedStyle(el);
                if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) continue;
                var r = el.getBoundingClientRect();
                if (r.width < 20 || r.height < 20 || r.height > 260) continue;
                // Chỉ xét các nút/bong bóng nằm ở góc dưới bên phải
                if (r.right >= vw - 140 && r.bottom <= vh + 20 && r.top >= vh - 300) {
                    var topFromBottom = Math.ceil(vh - r.top);
                    if (topFromBottom > maxBottom) maxBottom = topFromBottom;
                }
            }
            if (maxBottom > 0) {
                var curB = parseInt(window.getComputedStyle(btn).bottom, 10) || 50;
                var safeB = Math.max(curB, maxBottom + 16);
                if (safeB <= 260) {
                    btn.style.setProperty('--xd-b', safeB + 'px');
                    btn.style.setProperty('--xd-bm', safeB + 'px');
                }
            }
        };

        var ticking = false;
        var update = function () {
            btn.classList.toggle('show', window.pageYOffset > 300);
            ticking = false;
        };
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; window.requestAnimationFrame(update); }
        }, { passive: true });
        window.addEventListener('resize', avoidChat, { passive: true });
        window.addEventListener('load', function () {
            avoidChat();
            setTimeout(avoidChat, 1200);
        });
        avoidChat();
        update();
    }

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;

        if (t.closest('#xd-back-to-top')) {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
            return;
        }

        // [xd_uu_dai]: mở JetPopup
        var jp = t.closest('[data-xd-jetpopup]');
        if (jp) {
            var pid = parseInt(jp.getAttribute('data-xd-jetpopup'), 10);
            if (window.JetPopupFrontend && window.JetPopupFrontend.popupManager) {
                window.JetPopupFrontend.popupManager.openPopup(pid);
            } else if (window.jQuery) {
                window.jQuery(document).trigger('jet-popup/open-popup', { id: pid });
            }
            return;
        }

        // [xd_uu_dai]: popup form nội bộ
        var op = t.closest('[data-xd-open]');
        if (op) {
            var box = document.getElementById(op.getAttribute('data-xd-open'));
            if (box) box.style.display = 'flex';
            return;
        }
        if (t.closest('.xd-uudai-close') || t.classList.contains('xd-uudai-overlay')) {
            var ov = t.closest('.xd-uudai-overlay');
            if (ov) ov.style.display = 'none';
        }

        // [xd_lien_he]: tải Google Maps khi khách bấm
        var mb = t.closest('[data-xd-map]');
        if (mb) {
            var wrap = mb.closest('.xd-lh-map');
            if (wrap && !wrap.querySelector('iframe')) {
                var f = document.createElement('iframe');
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
