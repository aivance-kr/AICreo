/* 서가 테마: 메뉴 드롭다운(Esc·터치), 본문 목차를 우측 레일로 이동, 에디터 본문 서체. */
(function () {
    'use strict';

    var items = Array.prototype.slice.call(document.querySelectorAll('.sg-nav__item'));
    var touch = window.matchMedia('(max-width: 760px), (hover: none)');

    function close(item) {
        item.classList.remove('is-open');
        item.querySelector('.sg-nav__parent').setAttribute('aria-expanded', 'false');
    }

    items.forEach(function (item) {
        var parent = item.querySelector('.sg-nav__parent');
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
                item.querySelector('.sg-drop').style.top = item.closest('.sg-nav').getBoundingClientRect().bottom + 'px';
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
            item.querySelector('.sg-drop').style.top = '';
        });
    });

    document.addEventListener('click', function (event) {
        items.forEach(function (item) {
            if (!item.contains(event.target)) {
                close(item);
            }
        });
    });

    // post-toc.js 가 본문 앞에 만든 목차를 레일로 옮긴다.
    var slot = document.querySelector('.sg-toc');
    var toc = document.querySelector('.post-toc');
    if (slot && toc) {
        toc.querySelector('details').open = true;
        toc.querySelector('summary').textContent = slot.dataset.title;
        slot.appendChild(toc);
    }

    // 에디터 본문 서체·색을 글 읽기와 맞춘다.
    if (window.tinymce) {
        var style = getComputedStyle(document.body);
        var css = "@import url('https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css');"
            + 'body.post-content{font-family:' + style.fontFamily + ';font-size:17.5px;line-height:1.95;'
            + 'color:' + style.getPropertyValue('--sg-ink') + ';background:' + style.getPropertyValue('--sg-card') + ';}';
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
        window.tinymce.get().forEach(inject);
        window.tinymce.on('AddEditor', function (event) { inject(event.editor); });
    }
}());
