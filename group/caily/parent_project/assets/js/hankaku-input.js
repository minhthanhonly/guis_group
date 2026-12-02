/**
 * 半角入力制限: <input data-hankaku> は半角英数記号のみ受け付ける。
 * 全角英数記号は半角へ変換し、それ以外（かな・漢字など）は除去する。
 * document の capture フェーズで処理するため、Vue の v-model より先に値が整形される。
 */
(function () {
    if (window.__hankakuInputInstalled) return;
    window.__hankakuInputInstalled = true;

    function toHankaku(value) {
        return String(value)
            .replace(/[！-～]/g, function (ch) {
                return String.fromCharCode(ch.charCodeAt(0) - 0xFEE0);
            })
            .replace(/　/g, ' ')
            .replace(/[‐-―−ーｰ]/g, '-')
            .replace(/[^\x20-\x7E]/g, '');
    }
    window.toHankaku = toHankaku;

    function normalize(el) {
        if (!el || !el.hasAttribute || !el.hasAttribute('data-hankaku')) return;
        var before = el.value;
        var after = toHankaku(before);
        if (after === before) return;
        var caret = null;
        try { caret = el.selectionStart; } catch (e) { /* type=email has no selection API */ }
        el.value = after;
        if (caret !== null) {
            var pos = Math.max(0, caret - (before.length - after.length));
            try { el.setSelectionRange(pos, pos); } catch (e) { /* ignore */ }
        }
    }

    document.addEventListener('input', function (e) {
        if (e.isComposing) return;
        normalize(e.target);
    }, true);

    document.addEventListener('compositionend', function (e) {
        normalize(e.target);
    }, true);

    document.addEventListener('blur', function (e) {
        var el = e.target;
        if (!el || !el.hasAttribute || !el.hasAttribute('data-hankaku')) return;
        var before = el.value;
        normalize(el);
        if (el.value !== before) el.dispatchEvent(new Event('input', { bubbles: true }));
    }, true);
})();
