import {
    Chart,
    BarController,
    BarElement,
    LineController,
    LineElement,
    PointElement,
    DoughnutController,
    ArcElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

Chart.register(
    BarController, BarElement,
    LineController, LineElement, PointElement,
    DoughnutController, ArcElement,
    CategoryScale, LinearScale,
    Tooltip, Legend, Filler,
);

/**
 * Dashboard charts, built with Chart.js instead of hand-rolled SVG so period
 * toggles (7d/30d, 6m/12m) can re-fetch and animate into new data instead of
 * a full page reload. Registered instances are tracked and destroyed before
 * each Turbo navigation swaps out <main> — Chart.js keeps a <canvas> alive
 * via a ResizeObserver even after its container is removed, which leaks one
 * observer + one hidden canvas per dashboard visit if never torn down.
 */
const instances = new Map();

function themeColor(name) {
    return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || undefined;
}

function destroyAll() {
    instances.forEach((chart) => chart.destroy());
    instances.clear();
}

function baseOptions(extra = {}) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 700, easing: 'easeOutCubic' },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: themeColor('--text'),
                titleColor: themeColor('--surface'),
                bodyColor: themeColor('--surface'),
                padding: 8,
                cornerRadius: 8,
                displayColors: false,
            },
        },
        ...extra,
    };
}

function financeChart(canvas, data) {
    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.series.map((r) => r.label),
            datasets: [
                { label: canvas.dataset.labelIncome, data: data.series.map((r) => r.income), backgroundColor: themeColor('--success'), borderRadius: 4, maxBarThickness: 28 },
                { label: canvas.dataset.labelExpense, data: data.series.map((r) => r.expense), backgroundColor: themeColor('--warning'), borderRadius: 4, maxBarThickness: 28 },
            ],
        },
        options: baseOptions({
            plugins: {
                legend: { display: true, position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, pointStyle: 'circle', color: themeColor('--muted'), font: { size: 11 } } },
                tooltip: { backgroundColor: themeColor('--text'), titleColor: themeColor('--surface'), bodyColor: themeColor('--surface'), padding: 8, cornerRadius: 8 },
            },
            scales: {
                x: { grid: { display: false }, ticks: { color: themeColor('--muted'), font: { size: 10 } } },
                y: { beginAtZero: true, grid: { color: themeColor('--border') }, ticks: { color: themeColor('--muted'), font: { size: 10 } } },
            },
        }),
    });
}

function lineTrendChart(canvas, rows, valueKey, label, color) {
    return new Chart(canvas, {
        type: 'line',
        data: {
            labels: rows.map((r) => r.label),
            datasets: [{
                label,
                data: rows.map((r) => r[valueKey]),
                borderColor: themeColor(color),
                backgroundColor: themeColor(color) + '22',
                fill: true,
                tension: 0.35,
                pointRadius: 3,
                pointHoverRadius: 5,
                pointBackgroundColor: themeColor(color),
            }],
        },
        options: baseOptions({
            scales: {
                x: { grid: { display: false }, ticks: { color: themeColor('--muted'), font: { size: 10 } } },
                y: { beginAtZero: true, grid: { color: themeColor('--border') }, ticks: { color: themeColor('--muted'), font: { size: 10 } } },
            },
        }),
    });
}

function donutChart(canvas, segments) {
    return new Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: segments.map((s) => s.label),
            datasets: [{
                data: segments.map((s) => s.value),
                backgroundColor: segments.map((s) => themeColor(s.color)),
                borderColor: themeColor('--surface'),
                borderWidth: 2,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            animation: { duration: 700, easing: 'easeOutCubic' },
            plugins: {
                legend: { display: true, position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, pointStyle: 'circle', color: themeColor('--muted'), font: { size: 11 } } },
                tooltip: { backgroundColor: themeColor('--text'), titleColor: themeColor('--surface'), bodyColor: themeColor('--surface'), padding: 8, cornerRadius: 8 },
            },
        },
    });
}

/** Grade-wise result counts, one bar per grade, tinted from green (best) to red (worst). */
function gradeBarChart(canvas, labels, counts) {
    const n = Math.max(1, labels.length - 1);
    const colors = labels.map((_, i) => {
        // Interpolate success -> warning -> danger across the grade list so
        // the best grade reads green and the worst reads red without a
        // hardcoded per-label color map (grade names/count are admin-configurable).
        const t = n === 0 ? 0 : i / n;
        return t < 0.5 ? mix(themeColor('--success'), themeColor('--warning'), t * 2) : mix(themeColor('--warning'), themeColor('--danger'), (t - 0.5) * 2);
    });

    return new Chart(canvas, {
        type: 'bar',
        data: { labels, datasets: [{ data: counts, backgroundColor: colors, borderRadius: 4, maxBarThickness: 34 }] },
        options: baseOptions({
            scales: {
                x: { grid: { display: false }, ticks: { color: themeColor('--muted'), font: { size: 10.5 } } },
                y: { beginAtZero: true, grid: { color: themeColor('--border') }, ticks: { color: themeColor('--muted'), font: { size: 10 }, precision: 0 } },
            },
        }),
    });
}

function mix(hexA, hexB, t) {
    const a = toRgb(hexA);
    const b = toRgb(hexB);
    if (!a || !b) return hexA;
    const r = Math.round(a[0] + (b[0] - a[0]) * t);
    const g = Math.round(a[1] + (b[1] - a[1]) * t);
    const bl = Math.round(a[2] + (b[2] - a[2]) * t);
    return `rgb(${r}, ${g}, ${bl})`;
}

function toRgb(color) {
    if (!color) return null;
    const probe = document.createElement('div');
    probe.style.color = color;
    document.body.appendChild(probe);
    const computed = getComputedStyle(probe).color;
    probe.remove();
    const m = computed.match(/\d+/g);
    return m ? m.slice(0, 3).map(Number) : null;
}

function hbarChart(canvas, rows) {
    return new Chart(canvas, {
        type: 'bar',
        data: {
            labels: rows.map((r) => r.label),
            datasets: [{ data: rows.map((r) => r.total), backgroundColor: themeColor('--primary'), borderRadius: 4, maxBarThickness: 18 }],
        },
        options: baseOptions({
            indexAxis: 'y',
            scales: {
                x: { beginAtZero: true, grid: { color: themeColor('--border') }, ticks: { color: themeColor('--muted'), font: { size: 10 } } },
                y: { grid: { display: false }, ticks: { color: themeColor('--text'), font: { size: 10.5 } } },
            },
        }),
    });
}

async function fetchWidget(widget, params) {
    const url = new URL(window.EasySchool.dashboardWidgetUrl, window.location.origin);
    url.searchParams.set('widget', widget);
    Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    return res.ok ? res.json() : null;
}

/**
 * Binds the click handler fresh each time by cloning each button (drops any
 * listener from a previous initDashboardCharts() run). Needed because the
 * period-toggle buttons are ordinary page content, not something we recreate
 * on every navigation — only the <canvas>'s Chart instance gets torn down
 * and rebuilt, so without this a second dashboard visit would stack a second
 * listener onto the same button and double-fire the fetch.
 */
function wirePeriodToggle(root, onChange) {
    root.querySelectorAll('[data-period]').forEach((btn) => {
        const fresh = btn.cloneNode(true);
        btn.replaceWith(fresh);
    });
    root.querySelectorAll('[data-period]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            root.querySelectorAll('[data-period]').forEach((b) => b.classList.toggle('active', b === btn));
            await onChange(btn.dataset.period);
        });
    });
}

function initDashboardCharts() {
    const root = document.getElementById('dashboardCharts');
    if (!root) return;
    destroyAll();

    const financeCanvas = document.getElementById('financeChart');
    if (financeCanvas) {
        const initial = JSON.parse(financeCanvas.dataset.series);
        instances.set('finance', financeChart(financeCanvas, initial));
        wirePeriodToggle(document.getElementById('financePeriod'), async (months) => {
            const data = await fetchWidget('finance', { months });
            if (!data) return;
            const chart = instances.get('finance');
            chart.data.labels = data.series.map((r) => r.label);
            chart.data.datasets[0].data = data.series.map((r) => r.income);
            chart.data.datasets[1].data = data.series.map((r) => r.expense);
            chart.update();
        });
    }

    const trendCanvas = document.getElementById('attendanceTrendChart');
    if (trendCanvas) {
        const initial = JSON.parse(trendCanvas.dataset.rows);
        instances.set('attendanceTrend', lineTrendChart(trendCanvas, initial, 'rate', trendCanvas.dataset.label, '--primary'));
        wirePeriodToggle(document.getElementById('attendanceTrendPeriod'), async (days) => {
            const data = await fetchWidget('attendance-trend', { days });
            if (!data) return;
            const chart = instances.get('attendanceTrend');
            chart.data.labels = data.map((r) => r.label);
            chart.data.datasets[0].data = data.map((r) => r.rate);
            chart.update();
        });
    }

    const feeCanvas = document.getElementById('feeTrendChart');
    if (feeCanvas) {
        const initial = JSON.parse(feeCanvas.dataset.rows);
        instances.set('feeTrend', lineTrendChart(feeCanvas, initial, 'amount', feeCanvas.dataset.label, '--success'));
        wirePeriodToggle(document.getElementById('feeTrendPeriod'), async (days) => {
            const data = await fetchWidget('fee-trend', { days });
            if (!data) return;
            const chart = instances.get('feeTrend');
            chart.data.labels = data.map((r) => r.label);
            chart.data.datasets[0].data = data.map((r) => r.amount);
            chart.update();
        });
    }

    const donutCanvas = document.getElementById('attendanceDonutChart');
    if (donutCanvas) {
        instances.set('attendanceDonut', donutChart(donutCanvas, JSON.parse(donutCanvas.dataset.segments)));
    }

    const staffDonutCanvas = document.getElementById('staffAttendanceDonutChart');
    if (staffDonutCanvas) {
        instances.set('staffAttendanceDonut', donutChart(staffDonutCanvas, JSON.parse(staffDonutCanvas.dataset.segments)));
    }

    const classesCanvas = document.getElementById('studentsByClassChart');
    if (classesCanvas) {
        instances.set('studentsByClass', hbarChart(classesCanvas, JSON.parse(classesCanvas.dataset.rows)));
    }

    const examCanvas = document.getElementById('examResultsChart');
    if (examCanvas) {
        const labels = JSON.parse(examCanvas.dataset.labels);
        const counts = JSON.parse(examCanvas.dataset.counts);
        instances.set('examResults', gradeBarChart(examCanvas, labels, counts));
    }

    const feeDueCanvas = document.getElementById('feeDueDonutChart');
    if (feeDueCanvas) {
        instances.set('feeDueDonut', donutChart(feeDueCanvas, JSON.parse(feeDueCanvas.dataset.segments)));
    }
}

document.addEventListener('turbo:load', initDashboardCharts);
document.addEventListener('turbo:before-render', destroyAll);
initDashboardCharts();
