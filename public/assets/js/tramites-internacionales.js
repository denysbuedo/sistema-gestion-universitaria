(function ($) {
    'use strict';
    $(function () {
        function plain(value) {
            return $('<div>').html(value || '').text().replace(/\s+/g, ' ').trim();
        }
        var filters = [];
        $($.fn.dataTable.tables()).each(function (tableIndex) {
            var element = this;
            var $table = $(element);
            if ($table.closest('.modal').length) return;
            var api = $table.DataTable();
            var $card = $table.closest('.card');
            if (!$card.length) return;
            var $wrapper = $(api.table().container());
            var $search = $wrapper.find('.dataTables_filter');
            var $length = $wrapper.find('.dataTables_length');
            var $controls = $search.closest('.row');
            var $searchRow = $('<div class="tramites-list-search"></div>');
            $searchRow.append($search, $length).insertAfter($card.children('.card-header').first());
            if (!$controls.find('input, select, button').length) $controls.remove();

            var $filterRow = $('<div class="tramites-list-filters"></div>');
            api.columns().every(function (columnIndex) {
                var title = plain(this.header().textContent).toLocaleLowerCase('es');
                var label = null;
                if (/^(inst\.|institución|institucion|universidad)/.test(title)) label = 'Institución';
                if (title === 'país' || title === 'pais') label = 'País';
                if (!label) return;
                var values = [];
                this.data().each(function (cell) {
                    var value = plain(cell);
                    if (value && values.indexOf(value) === -1) values.push(value);
                });
                values.sort(function (a, b) {return a.localeCompare(b, 'es');});
                if (!values.length) return;
                var id = 'tramites-filter-' + tableIndex + '-' + columnIndex;
                var $field = $('<div class="tramites-list-filter"></div>');
                $('<label></label>').attr('for', id).text(label).appendTo($field);
                var $select = $('<select class="form-control no-select2"></select>').attr('id', id);
                $('<option></option>').val('').text(label === 'País' ? 'Todos los países' : 'Todas las instituciones').appendTo($select);
                values.forEach(function (value) {$('<option></option>').val(value).text(value).appendTo($select);});
                $field.append($select).appendTo($filterRow);
                filters.push({table: element, column: columnIndex, select: $select[0]});
                $select.on('change', function () {api.draw();});
            });
            if ($filterRow.children().length) $filterRow.insertAfter($searchRow);
        });
        $.fn.dataTable.ext.search.push(function (settings, data) {
            return filters.every(function (filter) {
                return filter.table !== settings.nTable || !filter.select.value || plain(data[filter.column]) === filter.select.value;
            });
        });

        // Regreso explícito en formularios y operaciones; mantiene sus destinos originales.
        var parts = window.location.pathname.split('/').filter(Boolean);
        if (parts.length > 2 && parts[1] !== 'portada') {
            var backPath = '/' + parts[0] + '/' + parts[1] + '/';
            var $content = $('.content-wrapper');
            if (!$content.find('a[href="' + backPath + '"] .fa-arrow-left').length) {
                var $back = $('<a class="btn btn-outline-secondary btn-sm tramites-back-link"><i class="fas fa-arrow-left" aria-hidden="true"></i> Volver al listado</a>').attr('href', backPath);
                var $header = $content.find('.card > .card-header').first();
                if ($header.length) {
                    var $actions = $header.children('.tramites-header-actions,.td-header-actions,div.ml-auto').first();
                    if (!$actions.length) $actions = $('<div class="tramites-header-actions ml-auto"></div>').appendTo($header);
                    $back.removeClass('tramites-back-link').appendTo($actions);
                } else {
                    var $title = $content.find('.fs-title').first();
                    if ($title.length) $back.insertBefore($title);
                }
            }
        }
    });
})(jQuery);
