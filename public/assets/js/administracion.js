(function ($) {
    'use strict';
    if (!document.body.classList.contains('module-administracion')) return;

    // El propietario original permite cerrar el menú con el mismo botón o al desplazar.
    $(document).on('show.bs.dropdown.adminWorkspace', 'table .dropdown', function () {
        var $owner = $(this), $menu = $owner.children('.dropdown-menu').first();
        if (!$menu.length) return;
        $owner.data('sgu-detached-menu', $menu);
        $menu.data('sgu-dropdown-owner', $owner).appendTo(document.body);
    });

    $(function () {
        $('.content .card>.card-header>.ml-auto').addClass('admin-header-actions');
        $('table .dropdown [data-toggle="dropdown"]').each(function () {
            $(this).addClass('admin-options-button').attr('aria-label', 'Opciones del registro').append(document.createTextNode(' Opciones'));
        });
        var parts = location.pathname.split('/').filter(Boolean);
        var isEvaluation = document.body.classList.contains('module-evaluacion');
        var root = '/' + parts[0] + '/';
        if (parts.length > 2) {
            var back = root + parts[1] + '/';
            if (!isEvaluation && (parts[1] === 'configuracion' || parts[1] === 'notificaciones')) back = root + parts[1] + '/listar';
            if (!isEvaluation && parts[1] === 'cambio_clave') back = root + 'usuario/';
            var $header = $('.content .card>.card-header').first();
            if ($header.length && !$header.find('a.admin-back').length) {
                var $actions = $header.children('.admin-header-actions').first();
                if (!$actions.length) $actions = $('<div class="admin-header-actions ml-auto"></div>').appendTo($header);
                $('<a class="btn btn-sm btn-outline-secondary admin-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> Volver al listado</a>').attr('href', back).appendTo($actions);
            }
        }
        $('.dataTable').each(function () {
            if (!$.fn.dataTable.isDataTable(this)) return;
            var api = $(this).DataTable(), $filters = $('<div class="admin-list-filters" aria-label="Filtrar listado"></div>');
            api.columns().every(function (index) {
                var column = this, name = $(column.header()).text().trim();
                var names = ['Estado', 'Estado Global', 'Módulo', 'Leído'];
                if (isEvaluation) names = names.concat(['Organismo', 'Institución', 'Universidad', 'Prog. pregrado', 'Prog. posgrado', 'Programa de pregrado', 'Programa de posgrado', 'Estado de la solicitud', 'Convocatoria', 'Año', 'Categoría de acreditación', 'Eval. actual', 'Rol', 'Evaluación actual', 'Años de vigencia']);
                if (!names.includes(name)) return;
                var id = api.table().node().id + '-filter-' + index;
                var $field = $('<div></div>'), $select = $('<select class="form-control no-select2"><option value="">Todos</option></select>').attr('id', id);
                $('<label></label>').attr('for', id).text(name === 'Estado Global' ? 'Estado' : name).appendTo($field);
                var values = new Set();
                column.data().each(function (value) { var text = $('<div></div>').html(value).text().trim(); if (text) values.add(text); });
                Array.from(values).sort(function (a,b) { return a.localeCompare(b, 'es'); }).forEach(function (text) { $select.append(new Option(text, text)); });
                $select.on('change', function () { column.search(this.value ? '^\\s*' + $.fn.dataTable.util.escapeRegex(this.value) + '\\s*$' : '', true, false).draw(); });
                $field.append($select).appendTo($filters);
            });
            if ($filters.children().length) {
                var $wrapper = $(api.table().container()), $scroll = $wrapper.children('.dataTables_scroll');
                if ($scroll.length) $filters.insertBefore($scroll); else $filters.insertBefore(api.table().node());
            }
        });
    });
})(jQuery);
