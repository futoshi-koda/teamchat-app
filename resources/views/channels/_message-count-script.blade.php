{{-- JavaScript は文字数の表示の補助だけ（Q-22）。確認はサーバー側で行う。数え方は Array.from（コードポイント。SD-20）。投稿欄と編集中の欄の両方に使う --}}
<script>
    (function () {
        document.querySelectorAll('textarea[data-count]').forEach(function (textarea) {
            var count = document.getElementById(textarea.dataset.count);
            if (!count) { return; }
            var limit = Number(textarea.dataset.limit);
            var update = function () {
                var n = Array.from(textarea.value.replace(/\r\n|\r/g, '\n')).length;
                count.textContent = n.toLocaleString('en-US') + ' / ' + limit.toLocaleString('en-US') + ' 文字';
                count.classList.toggle('is-over', n > limit);
            };
            textarea.addEventListener('input', update);
        });
    })();
</script>
