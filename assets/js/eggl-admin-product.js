/**
 * EU Guarantee Notice & GARAN Labels — live preview for the product data
 * "EU Guarantee" tab. Reflects field values on the label graphic as the
 * merchant types; no network requests, purely client-side.
 */
(function () {
    'use strict';

    function init() {
        var editor = document.querySelector('[data-eggl-editor]');
        if (!editor) return;

        var preview = editor.querySelector('[data-eggl-preview]');
        var hiddenNote = editor.querySelector('[data-eggl-hidden-note]');

        var svgBrand = editor.querySelector('#eggl-svg-brand');
        var svgModel = editor.querySelector('#eggl-svg-model');
        var svgYears = editor.querySelector('#eggl-svg-years');

        // The server always renders the design's own placeholders here, so
        // whatever is in the DOM right now IS the placeholder to restore.
        var defaults = {
            brand: svgBrand ? svgBrand.innerHTML : '',
            model: svgModel ? svgModel.innerHTML : '',
            years: svgYears ? svgYears.innerHTML : ''
        };

        function field(name) {
            return editor.querySelector('[data-eggl-input="' + name + '"]');
        }

        function setSvgText(el, defaultHtml, value) {
            if (!el) return;
            if (value) {
                el.textContent = value;
            } else {
                el.innerHTML = defaultHtml;
            }
        }

        function updateCount(name) {
            var input = field(name);
            var counter = editor.querySelector('[data-eggl-count="' + name + '"]');
            if (!input || !counter) return;
            var max = input.getAttribute('maxlength') || 40;
            counter.textContent = input.value.length + '/' + max;
        }

        function updatePreview() {
            var brandInput = field('brand');
            var modelInput = field('model');
            var yearsInput = field('years');
            var showGaran = field('show_garan');

            setSvgText(svgBrand, defaults.brand, brandInput ? brandInput.value.trim() : '');
            setSvgText(svgModel, defaults.model, modelInput ? modelInput.value.trim() : '');

            var years = yearsInput ? parseInt(yearsInput.value, 10) : 0;
            setSvgText(svgYears, defaults.years, years > 0 ? String(years) : '');

            updateCount('brand');
            updateCount('model');

            var isOff = !!(showGaran && !showGaran.checked);
            if (preview) preview.classList.toggle('is-off', isOff);
            if (hiddenNote) hiddenNote.hidden = !isOff;
        }

        editor.addEventListener('input', updatePreview);
        editor.addEventListener('change', updatePreview);
        updatePreview();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
