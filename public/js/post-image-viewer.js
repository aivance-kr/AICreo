/*
 * 게시글 본문 이미지 원본 보기 레이어.
 * 에디터로 올린 본문 이미지는 가로 700px 사본(uploads/.../display/파일)이 들어가 있다. 누르면 display/(옛 thumbs/)를 뺀 원본을 레이어로 띄운다.
 * 링크로 감싼 이미지는 링크 동작을 그대로 둔다. Esc·배경·닫기 버튼으로 닫는다.
 */
(function () {
    'use strict';

    var script = document.currentScript;
    var images = Array.prototype.filter.call(
        document.querySelectorAll('.board-post-content img'),
        function (img) { return !img.closest('a'); }
    );
    if (!images.length) {
        return;
    }

    // /uploads/.../display/파일·/uploads/.../thumbs/파일 → /uploads/.../파일 (사본이 아니면 그대로)
    var originalOf = function (src) {
        try {
            var url = new URL(src, window.location.href);
            if (url.origin === window.location.origin && /^\/uploads\/.+\/(?:display|thumbs)\/[^/]+$/.test(url.pathname)) {
                url.pathname = url.pathname.replace(/\/(?:display|thumbs)\/([^/]+)$/, '/$1');
            }
            return url.href;
        } catch (e) {
            return src;
        }
    };

    var layer = document.createElement('div');
    layer.className = 'post-image-viewer';
    layer.setAttribute('role', 'dialog');
    layer.setAttribute('aria-modal', 'true');
    layer.hidden = true;

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'post-image-viewer__close';
    closeBtn.setAttribute('aria-label', (script && script.dataset.closeLabel) || 'Close');
    closeBtn.textContent = '×';

    var full = document.createElement('img');
    full.className = 'post-image-viewer__img';
    full.alt = '';

    layer.appendChild(closeBtn);
    layer.appendChild(full);
    document.body.appendChild(layer);

    var lastFocus = null;

    var close = function () {
        layer.hidden = true;
        full.removeAttribute('src');
        document.documentElement.classList.remove('post-image-viewer-open');
        if (lastFocus) {
            lastFocus.focus();
        }
    };

    var open = function (img) {
        lastFocus = img;
        full.onerror = function () {
            // 원본을 못 읽으면 본문에 보이던 이미지로 대신한다
            full.onerror = null;
            full.src = img.currentSrc || img.src;
        };
        full.src = originalOf(img.currentSrc || img.src);
        full.alt = img.alt || '';
        layer.hidden = false;
        document.documentElement.classList.add('post-image-viewer-open');
        closeBtn.focus();
    };

    images.forEach(function (img) {
        img.classList.add('post-image-viewer__trigger');
        img.setAttribute('tabindex', '0');
        img.setAttribute('role', 'button');
        img.addEventListener('click', function () { open(img); });
        img.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                open(img);
            }
        });
    });

    // 이미지 자체를 누르면 닫히지 않게 하고, 배경·닫기 버튼을 누르면 닫는다
    layer.addEventListener('click', function (e) {
        if (e.target !== full) {
            close();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (!layer.hidden && (e.key === 'Escape' || e.key === 'Tab')) {
            e.preventDefault();
            if (e.key === 'Escape') {
                close();
            }
        }
    });
}());
