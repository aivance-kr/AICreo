/* 벨벳 테마: 메뉴 드롭다운(호버·포커스·클릭·Esc), 에디터 본문 서체. */
(function () {
    'use strict';

    var dds = Array.prototype.slice.call(document.querySelectorAll('.vl-dd'));

    function place(dd) {
        var r = dd.querySelector('button').getBoundingClientRect();
        var panel = dd.querySelector('.vl-dd-panel');
        panel.style.top = (r.bottom + 2) + 'px';
        panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - 196)) + 'px';
    }
    function expand(dd, open) { dd.querySelector('button').setAttribute('aria-expanded', open ? 'true' : 'false'); }
    function closeAll(except) {
        dds.forEach(function (dd) {
            if (dd !== except) { dd.classList.remove('vl-open'); expand(dd, false); }
        });
    }

    dds.forEach(function (dd) {
        var btn = dd.querySelector('button');
        dd.addEventListener('mouseenter', function () { dd.classList.remove('vl-closed'); place(dd); expand(dd, true); });
        dd.addEventListener('mouseleave', function () { dd.classList.remove('vl-open', 'vl-closed'); expand(dd, false); });
        dd.addEventListener('focusin', function () { dd.classList.remove('vl-closed'); place(dd); expand(dd, true); });
        dd.addEventListener('focusout', function (e) {
            if (!dd.contains(e.relatedTarget)) { dd.classList.remove('vl-open', 'vl-closed'); expand(dd, false); }
        });
        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = !dd.classList.contains('vl-open');
            closeAll(dd);
            dd.classList.remove('vl-closed');
            dd.classList.toggle('vl-open', willOpen);
            if (willOpen) { place(dd); }
            expand(dd, willOpen);
        });
    });
    document.addEventListener('click', function () { closeAll(); });
    window.addEventListener('resize', function () { closeAll(); });
    var menu = document.querySelector('.vl-menu');
    if (menu) {
        menu.addEventListener('scroll', function () {
            dds.forEach(function (dd) { if (dd.classList.contains('vl-open')) { place(dd); } });
        });
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            dds.forEach(function (dd) { dd.classList.remove('vl-open'); dd.classList.add('vl-closed'); expand(dd, false); });
        }
    });

    // 에디터 본문 서체·색을 글 읽기와 맞춘다.
    if (window.hugerte) {
        var style = getComputedStyle(document.body);
        var css = "@import url('https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css');"
            + 'body.post-content{font-family:' + style.fontFamily + ';font-size:17.5px;line-height:1.95;'
            + 'color:' + style.getPropertyValue('--vl-ink') + ';background:' + style.getPropertyValue('--vl-card') + ';}';
        var inject = function (editor) {
            var run = function () {
                var tag = editor.getDoc().createElement('style');
                tag.textContent = css;
                editor.getDoc().head.appendChild(tag);
            };
            if (editor.initialized) {
                run();
            } else {
                editor.on('init', run);
            }
        };
        window.hugerte.get().forEach(inject);
        window.hugerte.on('AddEditor', function (event) { inject(event.editor); });
    }
}());
