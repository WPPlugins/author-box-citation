(function () {
    'use strict';
    var root = document.getElementById('ck-abc-start');
    if (!root) return;
    var status = root.querySelector('[data-copy-status]');
    root.querySelectorAll('input[name="ck-abc-start-mode"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            root.querySelectorAll('[data-mode]').forEach(function (panel) {
                panel.hidden = panel.dataset.mode !== radio.value;
            });
            status.textContent = '';
        });
    });
    root.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var input = button.parentNode.querySelector('input');
            function fallback() {
                input.focus(); input.select();
                var copied = false;
                try { copied = document.execCommand('copy'); } catch (error) { /* Manual copy remains available. */ }
                status.textContent = copied ? status.dataset.success : status.dataset.failure;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(input.value).then(function () {
                    status.textContent = status.dataset.success;
                }, fallback);
            } else { fallback(); }
        });
    });
})();
