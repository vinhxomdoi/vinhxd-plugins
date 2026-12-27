/* XD Extra → Nút Liên Hệ: khung xem trước */
(function () {
    'use strict';
    var form = document.querySelector('.xdc-grid'), pv = document.getElementById('xdc-pv'), bar = document.getElementById('xdc-pv-bar');
    if (!form || !pv) return;
    var all = function (root, sel) { return [].slice.call(root.querySelectorAll(sel)); };
    var FX = ['ring', 'wave', 'beat', 'glow', 'shine'];
    var texts = {};
    all(pv, '.xd-cta-i,.xdc-pv-c > div').forEach(function (el) { // chữ mặc định khi ô để trống
        var k = el.dataset.k || (el.className.match(/xd-cta-i--(\w+)/) || [])[1], t = el.querySelector('.xd-cta-tx,.xd-body');
        if (t && !texts[k]) texts[k] = t.textContent;
    });

    function ui() {
        var o = {};
        all(form, '[data-ui]').forEach(function (e) { if (e.type !== 'radio' || e.checked) o[e.dataset.ui] = e.value; });
        return o;
    }
    function setFx(el, fx) {
        FX.forEach(function (f) { el.classList.toggle('xd-fx-' + f, f === fx); });
    }
    function draw() {
        var u = ui();
        all(form, '[data-only]').forEach(function (e) { e.hidden = e.dataset.only !== u.layout; });
        all(form, '[data-not]').forEach(function (e) { e.hidden = e.dataset.not === u.layout; });
        all(pv, '.xdc-pv-l').forEach(function (l) { l.hidden = l.dataset.l !== u.layout; });

        var ch = {};
        all(form, 'section[data-k]').forEach(function (s) {
            var t = s.querySelector('[data-text]');
            ch[s.dataset.k] = { on: s.querySelector('[data-enable]').checked, c: s.querySelector('[data-color]').value, t: t.value || (s.dataset.k === 'phone' ? texts.phoneNum : t.placeholder) };
        });

        all(pv, '.xd-cta,.xdc-pv-c > div').forEach(function (w) {
            ['s', 'm', 'l'].forEach(function (z) { w.classList.toggle('xd-sz-' + z, z === u.size); });
            w.classList.toggle('xd-tone-light', u.tone === 'light');
            w.classList.toggle('xd-tone-solid', u.tone !== 'light');
            if (w.classList.contains('xd-cta')) w.classList.toggle('is-right', u.side === 'right');
        });
        all(pv, '.xdc-pv-l').concat(bar ? [bar] : []).forEach(function (l) {
            var n = 0, first = null;
            all(l, '.xd-cta-i,.xdc-pv-c > div').forEach(function (el) {
                var k = el.dataset.k || el.className.match(/xd-cta-i--(\w+)/)[1], c = ch[k], a = el.dataset.k ? el.firstElementChild : el;
                el.hidden = !c.on;
                a.style.setProperty('--xd-c', c.c);
                var t = el.querySelector('.xd-cta-tx,.xd-body');
                if (t && l !== bar) t.textContent = c.t;
                if (!c.on) return;
                first = first || c.c;
                setFx(a, l === bar || l.dataset.l === 'fab' || (u.fx_on === 'first' && n) ? '' : u.fx);
                n++;
            });
            var fab = l.querySelector('.xd-cta-fab');
            if (fab) { fab.open = true; fab.style.setProperty('--xd-c', first || '#e31b23'); setFx(fab.querySelector('summary'), u.fx); }
        });
    }
    var num = pv.querySelector('.xd-phone .xd-body,.xd-cta-i--phone .xd-cta-tx');
    var phoneBox = form.querySelector('section[data-k="phone"] [data-text]');
    var call = pv.querySelector('a[href^="tel:"]');
    texts.phoneNum = phoneBox.value ? (call ? call.getAttribute('aria-label').replace(/^Gọi /, '') : '0909 123 456') : (num ? num.textContent : '');
    form.addEventListener('input', draw);
    form.addEventListener('change', draw);
    draw();
})();
