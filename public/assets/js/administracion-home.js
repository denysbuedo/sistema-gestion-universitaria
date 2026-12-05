(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var activity = document.getElementById('admin-activity-chart'), roles = document.getElementById('admin-roles-chart');
        if (!activity || !roles) return;
        if (!window.Highcharts) {
            [activity, roles].forEach(function (el) { el.textContent = 'No fue posible cargar la gráfica.'; });
            return;
        }
        var base = {chart:{backgroundColor:'transparent',style:{fontFamily:'inherit'}}, title:{text:null}, credits:{enabled:false}, legend:{enabled:false}, accessibility:{enabled:false}, exporting:{enabled:false}, yAxis:{title:{text:null},allowDecimals:false,min:0,gridLineColor:'#e8edf3'}, plotOptions:{series:{animation:false,color:'#134679',dataLabels:{enabled:true,style:{fontWeight:'400',textOutline:'none',color:'#334155'}}}}, tooltip:{headerFormat:'',pointFormat:'<b>{point.y}</b>'}};
        Highcharts.chart(activity, Highcharts.merge(base, {chart:{type:'line'},xAxis:{categories:JSON.parse(activity.dataset.labels),lineColor:'#dbe3ec',tickLength:0},series:[{name:'Eventos',data:JSON.parse(activity.dataset.values).map(Number)}]}));
        var distribution = JSON.parse(roles.dataset.roles).sort(function (a,b) { return Number(b.value)-Number(a.value); }).slice(0,10);
        if (!distribution.length) { roles.classList.add('admin-empty'); roles.textContent='No hay usuarios con roles asignados.'; return; }
        Highcharts.chart(roles, Highcharts.merge(base, {chart:{type:'bar'},xAxis:{categories:distribution.map(function (r) {return r.label;}),lineWidth:0,tickLength:0,labels:{style:{color:'#475569',fontSize:'12px'}}},series:[{name:'Usuarios',data:distribution.map(function (r) {return Number(r.value);})}]}));
    });
})();
