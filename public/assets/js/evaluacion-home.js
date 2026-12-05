(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded',function () {
        var types={institucion:'Instituciones',programa_pregrado:'Programas de pregrado',programa_posgrado:'Programas de posgrado'};
        function render(el) {
            if(el.dataset.chartRendered)return;
            el.dataset.chartRendered='1';
            var rows=JSON.parse(el.dataset.values);
            if(!rows.length){el.classList.add('admin-empty');el.textContent=el.dataset.empty||'No hay solicitudes para mostrar.';return;}
            if(!window.Highcharts){el.textContent='No fue posible cargar la gráfica.';return;}
            Highcharts.chart(el,{
                chart:{type:'bar',backgroundColor:'transparent',style:{fontFamily:'inherit'}},title:{text:null},credits:{enabled:false},legend:{enabled:false},accessibility:{enabled:false},exporting:{enabled:false},
                xAxis:{categories:rows.map(function(r){return types[r.label]||r.label||'Sin estado';}),lineWidth:0,tickLength:0,labels:{style:{fontSize:'12px',color:'#475569'}}},
                yAxis:{title:{text:null},min:0,allowDecimals:false,gridLineColor:'#e8edf3'},
                tooltip:{headerFormat:'',pointFormat:'{point.category}: <b>{point.y}</b>'},
                plotOptions:{series:{color:'#134679',animation:false,dataLabels:{enabled:true,style:{textOutline:'none',fontWeight:'400',color:'#334155'}}}},
                series:[{name:'Registros',data:rows.map(function(r){return {y:Number(r.value),color:r.categoryId===null?'#cbd5e1':'#134679'};})}]
            });
        }
        document.querySelectorAll('[data-eval-chart]').forEach(function(el){if(!el.closest('details'))render(el);});
        var panel=document.getElementById('eval-process-panel');
        if(panel)panel.addEventListener('toggle',function(){
            if(!panel.open)return;
            panel.querySelectorAll('[data-eval-chart]').forEach(render);
            if(window.Highcharts)Highcharts.charts.filter(Boolean).forEach(function(c){if(panel.contains(c.renderTo))c.reflow();});
        });
    });
})();
