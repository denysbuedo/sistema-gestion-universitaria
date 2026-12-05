/* One chart theme, independent of each process's data, filters and chart type. */
(function (window) {
    'use strict';
    var font = '"Segoe UI", Arial, sans-serif';
    var palette = ['#134679', '#467bad', '#7c9fbe', '#a9bfd2', '#365c7d', '#628a9e', '#c7d5df', '#8398aa'];
    var ink = '#21364b', muted = '#647586';
    window.SguDashboardTheme = Object.freeze({font: font, palette: Object.freeze(palette.slice())});
    if (window.Highcharts) {
        var H = window.Highcharts;
        H.wrap(H.Chart.prototype, 'init', function (proceed, source, callback) {
            var options = H.merge({}, source);
            options.colors = palette.slice();
            options.series = (source.series || []).map(function (series) { return H.merge({}, series); });
            options.chart = H.merge(options.chart || {}, {backgroundColor: 'transparent', style: {fontFamily: font}, shadow: false});
            options.title = H.merge(options.title || {}, {style: {fontFamily: font, fontSize: '16px', fontWeight: '500', color: ink}});
            options.subtitle = H.merge(options.subtitle || {}, {style: {fontFamily: font, fontSize: '12px', color: muted}});
            options.legend = H.merge(options.legend || {}, {itemStyle: {fontFamily: font, fontSize: '12px', fontWeight: '400', color: muted}});
            options.tooltip = H.merge(options.tooltip || {}, {shadow: false, borderColor: '#dfe6ed', style: {fontFamily: font, fontSize: '13px'}});
            ['xAxis', 'yAxis'].forEach(function (name) {
                if (!options[name]) return;
                var array = Array.isArray(options[name]);
                var axes = (array ? options[name] : [options[name]]).map(function (axis) {
                    return H.merge(axis, {labels: {style: {fontFamily: font, fontSize: '12px', color: muted}}, title: {style: {fontFamily: font, fontSize: '12px', color: muted}}, gridLineColor: '#edf1f5'});
                });
                options[name] = array ? axes : axes[0];
            });
            options.plotOptions = H.merge(options.plotOptions || {}, {series: {shadow: false, dataLabels: {style: {fontFamily: font, fontSize: '12px', fontWeight: '400', textOutline: 'none'}}}});
            // Per-type settings take precedence over series defaults in Highcharts.
            Object.keys(options.plotOptions).forEach(function (type) {
                var plot = options.plotOptions[type];
                if (!plot || typeof plot !== 'object') return;
                plot.colors = palette.slice();
                if (plot.color) plot.color = palette[0];
                if (plot.dataLabels && !Array.isArray(plot.dataLabels)) plot.dataLabels = H.merge(plot.dataLabels, {style: {fontFamily: font, fontSize: '12px', fontWeight: '400', textOutline: 'none'}});
            });
            (options.series || []).forEach(function (series, i) {
                series.color = palette[i % palette.length];
                if (series.colors) series.colors = palette.slice();
                if (series.data) series.data = series.data.map(function (point, j) {
                    if (point && typeof point === 'object' && !Array.isArray(point) && point.color) return H.merge(point, {color: palette[j % palette.length]});
                    return point;
                });
            });
            return proceed.call(this, options, callback);
        });
    }
    if (window.Chart) {
        window.Chart.register({id: 'sguInstitutionalTheme', beforeInit: function (chart) {
            var options = chart.config.options;
            options.font = Object.assign({}, options.font, {family: font, size: 12, weight: '400'});
            options.color = muted;
            options.plugins = options.plugins || {};
            ['legend', 'title', 'tooltip'].forEach(function (name) {
                if (options.plugins[name] === false) return;
                var plugin = options.plugins[name] = options.plugins[name] || {};
                if (name === 'legend') {
                    plugin.labels = Object.assign({}, plugin.labels, {color: muted, font: {family: font, size: 12, weight: '400'}});
                } else if (name === 'title') {
                    plugin.font = {family: font, size: 16, weight: '500'}; plugin.color = ink;
                } else {
                    plugin.titleFont = {family: font, size: 13, weight: '500'};
                    plugin.bodyFont = {family: font, size: 13, weight: '400'};
                }
            });
            Object.keys(options.scales || {}).forEach(function (key) {
                var axis = options.scales[key];
                axis.ticks = Object.assign({}, axis.ticks, {color: muted, font: {family: font, size: 12, weight: '400'}});
                axis.title = Object.assign({}, axis.title, {color: muted, font: {family: font, size: 12, weight: '400'}});
            });
            chart.data.datasets.forEach(function (dataset, index) {
                var circular = ['pie', 'doughnut', 'polarArea'].indexOf(dataset.type || chart.config.type) !== -1;
                dataset.backgroundColor = circular ? chart.data.labels.map(function (_, i) { return palette[i % palette.length]; }) : palette[index % palette.length];
                dataset.borderColor = circular ? '#ffffff' : palette[index % palette.length];
                if ((dataset.type || chart.config.type) === 'line') dataset.backgroundColor = 'rgba(19,70,121,.10)';
                dataset.hoverBackgroundColor = dataset.backgroundColor;
            });
        }});
    }
})(window);
