/* 차차의 낮잠 테마: 낮/밤 전환, 메뉴 드롭다운(Esc·터치), 우측 레일 목차(h2·h3·현재 위치), 에디터 본문 서체. */
(function () {
    'use strict';

    var items = Array.prototype.slice.call(document.querySelectorAll('.cc-nav__item'));
    var touch = window.matchMedia('(max-width: 760px), (hover: none)');

    function close(item) {
        item.classList.remove('is-open');
        item.querySelector('.cc-nav__parent').setAttribute('aria-expanded', 'false');
    }

    items.forEach(function (item) {
        var parent = item.querySelector('.cc-nav__parent');
        var reset = function () { item.classList.remove('is-closed'); };

        // 터치·좁은 화면: 첫 탭은 패널을 열고, 다시 누르면 이동한다.
        parent.addEventListener('click', function (event) {
            var opened = item.classList.contains('is-open');
            if (!touch.matches || (opened && parent.getAttribute('href') !== '#')) {
                return;
            }
            event.preventDefault();
            items.forEach(close);
            if (!opened) {
                item.classList.add('is-open');
                // 가로 스크롤 영역에 잘리지 않게 패널은 fixed — 메뉴바 아래에 놓는다.
                item.querySelector('.cc-drop').style.top = item.closest('.cc-menubar').getBoundingClientRect().bottom + 'px';
                parent.setAttribute('aria-expanded', 'true');
            }
        });
        item.addEventListener('mouseenter', function () { if (!touch.matches) { parent.setAttribute('aria-expanded', 'true'); } });
        item.addEventListener('mouseleave', function () { reset(); if (!touch.matches) { parent.setAttribute('aria-expanded', 'false'); } });
        item.addEventListener('focusin', function () { if (!touch.matches) { parent.setAttribute('aria-expanded', 'true'); } });
        item.addEventListener('focusout', function (event) {
            if (!item.contains(event.relatedTarget)) {
                reset();
                close(item);
            }
        });
        item.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                parent.focus();
                item.classList.add('is-closed');
                close(item);
            }
        });
    });

    window.addEventListener('scroll', function () { items.forEach(close); }, { passive: true });
    // 좁은 화면이 아니면 fixed 용으로 넣은 위치를 지운다.
    touch.addEventListener('change', function () {
        items.forEach(function (item) {
            close(item);
            item.querySelector('.cc-drop').style.top = '';
        });
    });

    document.addEventListener('click', function (event) {
        items.forEach(function (item) {
            if (!item.contains(event.target)) {
                close(item);
            }
        });
    });

    // 낮/밤 전환 — 기본은 낮, 고른 값은 기기에 기억한다.
    var toggle = document.getElementById('cc-theme-toggle');
    if (toggle) {
        var paint = function () {
            var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
            toggle.querySelector('.cc-theme-toggle__label').textContent = toggle.getAttribute(dark ? 'data-label-light' : 'data-label-dark');
        };
        paint();
        toggle.addEventListener('click', function () {
            var dark = document.documentElement.getAttribute('data-bs-theme') !== 'dark';
            document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
            try { localStorage.setItem('cc-theme', dark ? 'dark' : 'light'); } catch (e) { /* 저장 불가 환경은 이번 화면에만 적용 */ }
            paint();
        });
    }

    // 우측 레일 목차: 본문 h2·h3 로 만든다. 제목이 없으면 블록을 숨긴 채 둔다.
    var tocBox = document.getElementById('cc-toc');
    var heads = tocBox ? Array.prototype.slice.call(document.querySelectorAll('.cc-prose h2, .cc-prose h3')) : [];
    if (tocBox && heads.length) {
        var list = tocBox.querySelector('.cc-toc-list');
        var links = heads.map(function (h, i) {
            if (!h.id) { h.id = 'cc-h-' + (i + 1); }
            var li = document.createElement('li');
            if (h.tagName === 'H3') { li.className = 'cc-lv3'; }
            var a = document.createElement('a');
            a.href = '#' + h.id;
            a.textContent = h.textContent.trim();
            li.appendChild(a);
            list.appendChild(li);
            return a;
        });
        tocBox.hidden = false;
        // 좁은 화면은 접어 두고 눌러서 펼친다.
        if (window.matchMedia('(max-width: 1020px)').matches) { tocBox.open = false; }
        var spy = function () {
            var cur = 0;
            heads.forEach(function (h, i) { if (h.getBoundingClientRect().top < 120) { cur = i; } });
            links.forEach(function (a, i) {
                a.classList.toggle('active', i === cur);
                if (i === cur) { a.setAttribute('aria-current', 'location'); } else { a.removeAttribute('aria-current'); }
            });
        };
        spy();
        window.addEventListener('scroll', spy, { passive: true });
    }

    // 에디터 본문 서체·색을 글 읽기와 맞춘다.
    if (window.hugerte) {
        var style = getComputedStyle(document.body);
        var css = "@import url('https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css');"
            + 'body.post-content{font-family:' + style.fontFamily + ';font-size:17.5px;line-height:1.92;'
            + 'color:' + style.getPropertyValue('--cc-ink') + ';background:' + style.getPropertyValue('--cc-surface') + ';}';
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
