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

        $rows.each(function () {
            const $row = $(this);
            const $input = $row.find('.translation-input');
            const value = $input.val() || '';
            const shipped = String($row.attr('data-shipped') || '');
            const initialEmpty = String($row.attr('data-initial-empty')) === '1';
            const translated = value.trim() !== '';
            // Empty values fall back to the shipped value, so only a non-empty value can be a change.
            const changed = translated && value !== shipped;
            // Once a row started empty it stays in the untranslated work list while it is being edited.
            // A row that becomes empty later is untranslated too.
            const untranslated = !translated || initialEmpty;

            $row
                .toggleClass('table-warning', changed)
                .attr('data-changed', changed ? '1' : '0');
            $row.find('.translation-missing').toggleClass('d-none', translated);
            $row.find('.translation-shipped').toggleClass('d-none', !changed);

            const haystack = (String($row.attr('data-key')) + ' ' + String($row.attr('data-source')) + ' ' + value).toLowerCase();
            let show = term === '' || haystack.indexOf(term) !== -1;

            if (missingOnly || changedOnly) {
                // Both filters work as alternatives: a row matches when it satisfies either one.
                const matchesFilter = (missingOnly && untranslated) || (changedOnly && changed);
                if (!matchesFilter) show = false;
            }

            $row.toggleClass('d-none', !show);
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
