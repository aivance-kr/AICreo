/* 일간 크리스마스 특집호: 메뉴 드롭다운 배치, 옅은 눈, 링크 복사·공유, 에디터 본문 서체. */
(function () {
    'use strict';

    // 메뉴바는 가로 스크롤 영역이라, 하위 메뉴를 fixed 로 띄워야 잘리지 않는다.
    if (window.bootstrap) {
        document.querySelectorAll('.ix-menubar [data-bs-toggle="dropdown"]').forEach(function (toggle) {
            window.bootstrap.Dropdown.getOrCreateInstance(toggle, { popperConfig: { strategy: 'fixed' } });
        });
    }

    // 눈 — 옅은 점만. 움직임 줄이기를 켜면 그리지 않는다.
    (function snow() {
        var canvas = document.querySelector('.ix-snow');
        var reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
        if (!canvas || !canvas.getContext || reduce.matches) {
            return;
        }
        var ctx = canvas.getContext('2d');
        var color = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? '255,255,255' : '96,118,140';
        var flakes = [];
        var width = 0;
        var height = 0;

        function resize() {
            width = canvas.width = window.innerWidth;
            height = canvas.height = window.innerHeight;
            flakes = [];
            var count = Math.min(90, Math.floor(width / 16));
            for (var i = 0; i < count; i++) {
                flakes.push({
                    x: Math.random() * width, y: Math.random() * height, r: Math.random() * 1.8 + 0.7,
                    s: Math.random() * 0.45 + 0.22, sway: Math.random() * Math.PI * 2, a: Math.random() * 0.3 + 0.15,
                });
            }
        }

        function tick() {
            ctx.clearRect(0, 0, width, height);
            if (reduce.matches) {
                return;
            }
            flakes.forEach(function (f) {
                f.y += f.s;
                f.sway += 0.008;
                f.x += Math.sin(f.sway) * 0.25;
                if (f.y > height + 4) {
                    f.y = -4;
                    f.x = Math.random() * width;
                }
                ctx.beginPath();
                ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                ctx.fillStyle = 'rgba(' + color + ',' + f.a + ')';
                ctx.fill();
            });
            window.requestAnimationFrame(tick);
        }

        resize();
        window.addEventListener('resize', resize);
        tick();
    }());

    // 글 상·하단 액션 바의 링크 복사·공유
    function copy(button, url) {
        if (!navigator.clipboard || !window.isSecureContext) {
            window.prompt(button.textContent, url);
            return;
        }
        navigator.clipboard.writeText(url).then(function () {
            var label = button.textContent;
            button.textContent = button.dataset.done;
            window.setTimeout(function () { button.textContent = label; }, 2000);
        }, function () {
            window.prompt(button.textContent, url);
        });
    }

    document.querySelectorAll('[data-noel-copy]').forEach(function (button) {
        button.addEventListener('click', function () { copy(button, button.dataset.noelCopy); });
    });
    document.querySelectorAll('[data-noel-share]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (navigator.share) {
                navigator.share({ title: button.dataset.title, url: button.dataset.noelShare }).catch(function () {});
                return;
            }
            copy(button, button.dataset.noelShare);
        });
    });

    // 에디터 본문 서체·색을 글 읽기와 맞춘다.
    if (window.hugerte) {
        var style = getComputedStyle(document.body);
        var css = "@import url('https://fonts.googleapis.com/css2?family=Noto+Sans+KR:wght@400;700&display=swap');"
            + 'body.post-content{font-family:' + style.fontFamily + ';font-size:17px;line-height:1.95;'
            + 'color:' + style.getPropertyValue('--ix-ink') + ';background:' + style.getPropertyValue('--ix-card') + ';}';
        var apply = function (editor) {
            var inject = function () {
                var tag = editor.getDoc().createElement('style');
                tag.textContent = css;
                editor.getDoc().head.appendChild(tag);
            };
            if (editor.initialized) {
                inject();
            } else {
                editor.on('init', inject);
            }
        };
        window.hugerte.get().forEach(apply);
        window.hugerte.on('AddEditor', function (event) { apply(event.editor); });
    }
}());
