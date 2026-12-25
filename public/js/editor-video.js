/* 글쓰기 에디터의 동영상 버튼: mp4 를 올리고, 앞부분 한 장면을 대표 이미지로 만들어 플레이어를 본문에 넣는다. */
(function () {
    'use strict';

    var POSTER_MAX_WIDTH = 1400;
    var POSTER_TIMEOUT_MS = 10000;

    // 브라우저가 재생하지 못하는 코덱이면 대표 이미지 없이 진행하도록 null 을 돌려준다
    function capturePoster(file) {
        return new Promise(function (resolve) {
            var url = URL.createObjectURL(file);
            var video = document.createElement('video');
            var done = false;

            function finish(blob) {
                if (done) {
                    return;
                }
                done = true;
                window.clearTimeout(timer);
                video.removeAttribute('src');
                video.load();
                URL.revokeObjectURL(url);
                resolve(blob);
            }

            var timer = window.setTimeout(function () { finish(null); }, POSTER_TIMEOUT_MS);

            video.muted = true;
            video.playsInline = true;
            video.preload = 'auto';
            video.addEventListener('error', function () { finish(null); });
            // 첫 프레임은 검은 화면인 영상이 많아 1초 지점(짧으면 중간)을 쓴다
            video.addEventListener('loadeddata', function () {
                video.currentTime = isFinite(video.duration) ? Math.min(1, video.duration / 2) : 0.1;
            }, { once: true });
            video.addEventListener('seeked', function () {
                if (!video.videoWidth) {
                    finish(null);
                    return;
                }
                var scale = Math.min(1, POSTER_MAX_WIDTH / video.videoWidth);
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                try {
                    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                    canvas.toBlob(finish, 'image/jpeg', 0.85);
                } catch (e) {
                    finish(null);
                }
            }, { once: true });
            video.src = url;
        });
    }

    function uploadPoster(blob) {
        var body = new FormData();
        body.append('file', blob, 'poster.jpg');

        return fetch('/board/image-upload', { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (data) { return data.location || null; })
            .catch(function () { return null; });
    }

    // 본문에는 사이트 안 경로만 넣는다 (서버 정화가 http 절대 주소를 지운다)
    function localPath(location) {
        return new URL(location, window.location.href).pathname;
    }

    function pickFile() {
        return new Promise(function (resolve) {
            var input = document.createElement('input');
            input.type = 'file';
            input.accept = 'video/mp4,.mp4';
            input.addEventListener('change', function () { resolve(input.files[0] || null); });
            input.click();
        });
    }

    /**
     * options: maxSize(바이트), upload(file) → Promise<주소>, messages{button, onlyMp4, tooLarge}
     * 반환값의 isBusy() 로 업로드 중 글 저장을 막는다.
     */
    window.EditorVideo = function (editor, options) {
        var busy = false;

        async function insert(file) {
            if (!/\.mp4$/i.test(file.name)) {
                throw new Error(options.messages.onlyMp4);
            }
            if (file.size > options.maxSize) {
                throw new Error(options.messages.tooLarge);
            }

            var src = await options.upload(file);
            var blob = await capturePoster(file);
            var poster = blob ? await uploadPoster(blob) : null;
            var attrs = 'controls preload="metadata" playsinline';
            if (poster) {
                attrs += ' poster="' + editor.dom.encode(localPath(poster)) + '"';
            }
            // 뒤에 빈 문단을 둬 플레이어 아래에 이어 쓸 수 있게 한다
            editor.insertContent('<p><video ' + attrs + ' src="' + editor.dom.encode(localPath(src)) + '"></video></p><p>&nbsp;</p>');
        }

        editor.ui.registry.addButton('videoupload', {
            icon: 'embed',
            tooltip: options.messages.button,
            onAction: async function () {
                if (busy) {
                    return;
                }
                var file = await pickFile();
                if (!file) {
                    return;
                }
                busy = true;
                editor.setProgressState(true);
                try {
                    await insert(file);
                } catch (error) {
                    editor.notificationManager.open({ text: error.message, type: 'error' });
                } finally {
                    editor.setProgressState(false);
                    busy = false;
                }
            },
        });

        return { isBusy: function () { return busy; } };
    };
})();
