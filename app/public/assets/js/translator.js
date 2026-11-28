/* Translator: filter the key table and warn about unsaved changes. */
(function ($) {
    'use strict';

    const $form = $('#translatorForm');
    if (!$form.length) return;

    const $filter = $('#translationFilter');
    const $onlyMissing = $('#onlyUntranslated');
    const $onlyChanged = $('#onlyChanged');
    const $count = $('#translationCount');
    const $rows = $('#translationTable tbody tr');
    let saved = false;
    const initial = $form.serialize();

    function update() {
        const term = ($filter.val() || '').toLowerCase().trim();
        const missingOnly = $onlyMissing.is(':checked');
        const changedOnly = $onlyChanged.is(':checked');
        let visible = 0;
        let translated = 0;

        $rows.each(function () {
            const $row = $(this);
            const value = ($row.find('.translation-input').val() || '').trim();
            const translatedRow = value !== '';
            if (translatedRow) translated++;

            const haystack = (String($row.data('key')) + ' ' + String($row.data('source')) + ' ' + value).toLowerCase();
            let show = term === '' || haystack.indexOf(term) !== -1;
            if (missingOnly && translatedRow) show = false;
            if (changedOnly && String($row.data('changed')) !== '1') show = false;

            $row.toggleClass('d-none', !show);
            $row.find('.translation-missing').toggleClass('d-none', translatedRow);
            if (show) visible++;
        });

        if ($count.length) $count.text(visible + ' / ' + $rows.length);
    }

    $filter.on('input', update);
    $onlyMissing.on('change', update);
    $onlyChanged.on('change', update);
    $rows.find('.translation-input').on('input change', update);

    $form.on('submit', function () { saved = true; });

    window.addEventListener('beforeunload', function (e) {
        if (!saved && $form.serialize() !== initial) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    update();
})(jQuery);
