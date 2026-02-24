(function () {
    if (typeof window.PCRCE_DATA === 'undefined' || !window.PCRCE_DATA.enabled) {
        return;
    }

    function isEditable(target) {
        if (!target || !(target instanceof Element)) {
            return false;
        }

        return Boolean(
            target.closest('input, textarea, [contenteditable="true"], [contenteditable=""]')
        );
    }

    function preventIfNotEditable(event) {
        if (isEditable(event.target)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
    }

    document.addEventListener('contextmenu', preventIfNotEditable, true);
    document.addEventListener('copy', preventIfNotEditable, true);
    document.addEventListener('cut', preventIfNotEditable, true);
    document.addEventListener('selectstart', preventIfNotEditable, true);

    document.addEventListener(
        'dragstart',
        function (event) {
            var target = event.target;
            if (target && target.closest && target.closest('img')) {
                event.preventDefault();
                event.stopPropagation();
            }
        },
        true
    );

    document.addEventListener(
        'keydown',
        function (event) {
            if (isEditable(event.target)) {
                return;
            }

            var key = String(event.key || '').toLowerCase();
            var isControlCombo = event.ctrlKey || event.metaKey;

            if (isControlCombo && ['c', 'x', 's', 'u', 'p', 'a'].indexOf(key) !== -1) {
                event.preventDefault();
                event.stopPropagation();
            }

            if (key === 'f12') {
                event.preventDefault();
                event.stopPropagation();
            }
        },
        true
    );
})();
