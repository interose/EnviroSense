import { Controller } from '@hotwired/stimulus';
import Highcharts from 'highcharts';
import { currentChartConfig, lastDaysChartConfig, baseDataLabelStyle } from '../_chartConfig.js';

const legend = {
    enabled: true,
    itemStyle: { color: '#666666', fontSize: '0.65rem', fontWeight: 'normal' },
    itemHoverStyle: { color: '#ffffff' },
    margin: 4,
    padding: 4,
};

export default class extends Controller {
    static targets = ['chartCurrent', 'chartLastDays', 'chartLastMonths', 'chartLastYears', 'loadingOverlay'];

    static values = {
        currentUrl: String,
        colors: Object,
        lastDays: { type: Array, default: [] },
        lastMonths: { type: Array, default: [] },
        lastYears: { type: Array, default: [] },
    };

    connect() {
        this.charts = [];
        this.loadCurrent();
        this.renderSupply(this.chartLastDaysTarget, this.lastDaysValue, 1);
        this.renderSupply(this.chartLastMonthsTarget, this.lastMonthsValue, 0);
        this.renderSupply(this.chartLastYearsTarget, this.lastYearsValue, 0);
    }

    disconnect() {
        this.charts.forEach(chart => chart.destroy());
        this.charts = [];
    }

    async loadCurrent() {
        try {
            const response = await fetch(this.currentUrlValue);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            const { series } = await response.json();
            this.renderCurrent(series);
        } catch (error) {
            console.error('Chart API error:', error);
        } finally {
            this.loadingOverlayTarget.classList.add('d-none');
        }
    }

    /**
     * Solar and house power as areas on the left axis, the battery charge level as a line on the right axis.
     */
    renderCurrent(series) {
        const config = structuredClone(currentChartConfig);
        const points = key => series.map(item => [item.timestamp * 1000, Number(item[key])]);

        config.legend = legend;
        config.yAxis = [
            { ...config.yAxis, min: 0 },
            { ...config.yAxis, min: 0, max: 100, opposite: true, gridLineWidth: 0, labels: { ...config.yAxis.labels, format: '{value} %' } },
        ];
        config.tooltip = {
            enabled: true,
            shared: true,
            xDateFormat: '%H:%M',
            valueDecimals: 0,
        };
        config.series = [
            { type: 'area', name: 'Solar', data: points('solar_power'), color: this.colorsValue.solar, fillOpacity: 0.4, tooltip: { valueSuffix: ' W' } },
            { type: 'line', name: 'House', data: points('home_load'), color: this.colorsValue.home, lineWidth: 1, tooltip: { valueSuffix: ' W' } },
            { type: 'line', name: 'Battery', data: points('battery_soc'), color: this.colorsValue.battery, dashStyle: 'Dash', yAxis: 1, tooltip: { valueSuffix: ' %' } },
        ];

        this.charts.push(Highcharts.chart(this.chartCurrentTarget, config));
    }

    /**
     * Where the energy of the house came from: solar, battery or grid, stacked, with the total on top.
     */
    renderSupply(target, rows, decimals) {
        const config = structuredClone(lastDaysChartConfig);
        const points = key => rows.map(row => ({ name: String(row.name), y: Number(row[key]) }));

        config.legend = legend;
        config.plotOptions = { column: { stacking: 'normal', borderWidth: 0 } };
        config.yAxis.stackLabels = {
            enabled: true,
            formatter: function () {
                return Highcharts.numberFormat(this.total, decimals, ',', '.');
            },
            style: baseDataLabelStyle,
        };
        config.series = [
            { name: 'Grid', data: points('from_grid'), color: this.colorsValue.grid },
            { name: 'Battery', data: points('from_battery'), color: this.colorsValue.battery },
            { name: 'Solar', data: points('from_solar'), color: this.colorsValue.solar },
        ];

        this.charts.push(Highcharts.chart(target, config));
    }
}
