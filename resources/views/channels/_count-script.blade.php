{{-- JavaScript は文字数の表示の補助だけ（Q-22）。確認はサーバー側で行う。数え方は Array.from（コードポイント。SD-20） --}}
<script>
    (function () {
        ['name', 'description'].forEach(function (id) {
            var input = document.getElementById(id);
            var count = document.getElementById(id + '-count');
            if (!input || !count) { return; }
            var limit = Number(count.dataset.limit);
            input.addEventListener('input', function () {
                var n = Array.from(input.value.replace(/\r\n|\r/g, '\n')).length;
                count.textContent = n + ' / ' + limit;
                count.classList.toggle('is-over', n > limit);
            });
        });
    })();
</script>
