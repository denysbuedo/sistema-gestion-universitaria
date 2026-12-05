(function ($) {
    'use strict';
    $(function () {
        var section=location.pathname.split('/')[2];
        var icons={solicitud:'clipboard-list',plan_anual_evaluacion:'calendar-check',informe_autoevaluacion:'file-alt',plan_trabajo:'tasks',aplazamiento:'calendar-times',comision:'users',convocatoria:'bullhorn',rol_comision:'user-tag',estado_solicitud:'list-alt',estado_aplazamiento:'calendar-times'};
        $('.content .card-title').each(function () {
            if (!$(this).find('i').length) $('<i class="fas label-icon" aria-hidden="true"></i>').addClass('fa-'+(icons[section]||'award')).prependTo(this);
        });
        $('.content input[type="file"]').each(function () {
            var input=this,$status=$('<div class="eval-selected-file" role="status" aria-live="polite"></div>').insertAfter(input);
            $(input).on('change',function () { var file=input.files&&input.files[0];$status.text(file?'Seleccionado: '+file.name+' · '+(file.size/1048576).toFixed(2)+' MB':'Ningún archivo seleccionado.'); });
        });
        $('.content img.img-circle').each(function () {
            var img=this; function fallback(){if(!img.src.endsWith('/assets/images/usuario.png'))img.src='/assets/images/usuario.png';}
            $(img).on('error',fallback);if(img.complete&&!img.naturalWidth)fallback();
        });
    });
})(jQuery);
