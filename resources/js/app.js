import './bootstrap';
import Chart from 'chart.js/auto';

function charts() {
    document.querySelectorAll('[data-business-chart]').forEach(canvas => {
        if (Chart.getChart(canvas)) return;
        const rows = JSON.parse(canvas.dataset.values);
        const empty = rows.every(row => Number(row.revenue) === 0 && Number(row.profit) === 0);
        const tokens = getComputedStyle(document.body);
        const color = name => tokens.getPropertyValue(name).trim();
        Chart.defaults.font.family = tokens.fontFamily;
        Chart.defaults.font.size = 12;
        Chart.defaults.font.weight = '400';
        new Chart(canvas, {
            type: 'line',
            data: {labels: rows.map(r=>r.label), datasets: [
                {label:'Penjualan', data:rows.map(r=>Number(r.revenue)),borderColor:color('--color-primary'),pointRadius:0,pointHoverRadius:4,borderWidth:2},
                {label:'Keuntungan',data:rows.map(r=>Number(r.profit)),borderColor:color('--color-muted'),pointRadius:0,pointHoverRadius:4,borderWidth:2,borderDash:[5,5]},
            ]},
            options: {
                animation:false,responsive:true,maintainAspectRatio:false,
                color:color('--color-muted'),
                interaction:{mode:'index',intersect:false},
                plugins:{
                    legend:{position:'bottom',labels:{usePointStyle:true,pointStyle:'line',boxWidth:20,padding:16,font:{family:tokens.fontFamily,size:12,weight:'400'}}},
                    tooltip:{titleFont:{family:tokens.fontFamily},bodyFont:{family:tokens.fontFamily},callbacks:{label:c=>c.dataset.label+': Rp '+c.parsed.y.toLocaleString('id-ID')}},
                },
                scales:{
                    y:{beginAtZero:true,border:{display:false},ticks:{display:!empty,maxTicksLimit:5,precision:0,callback:v=>Math.abs(v)>=1000000?(v/1000000)+' jt':Math.abs(v)>=1000?(v/1000)+' rb':v},grid:{color:color('--color-border'),drawTicks:false}},
                    x:{border:{display:false},ticks:{maxRotation:0,autoSkip:true,maxTicksLimit:7},grid:{display:false}},
                },
            },
        });
    });
}
function destroyCharts() {
    document.querySelectorAll('[data-business-chart]').forEach(canvas => Chart.getChart(canvas)?.destroy());
}

document.addEventListener('DOMContentLoaded', charts);
document.addEventListener('livewire:navigated', charts);
document.addEventListener('livewire:navigating', destroyCharts);
if (document.readyState !== 'loading') charts();

if (import.meta.hot) {
    import.meta.hot.accept();
    const refresh = async ({ scope }) => {
        const livewire = window.Livewire;
        if (!livewire) return;
        const components = [...document.querySelectorAll('[wire\\:id]')];
        if (scope === 'page' || !components.length) {
            livewire.navigate(window.location.href);
            return;
        }
        await Promise.all(components.map(element => livewire.find(element.getAttribute('wire:id'))?.$refresh()));
    };
    import.meta.hot.on('warehouse:refresh', refresh);
    import.meta.hot.dispose(() => {
        import.meta.hot.off('warehouse:refresh', refresh);
        document.removeEventListener('DOMContentLoaded', charts);
        document.removeEventListener('livewire:navigated', charts);
        document.removeEventListener('livewire:navigating', destroyCharts);
        destroyCharts();
    });
}

if (import.meta.env.PROD && 'serviceWorker' in navigator && window.isSecureContext) {
    const manifest=document.querySelector('link[rel="manifest"]');
    if(manifest) navigator.serviceWorker.register(new URL('service-worker.js',manifest.href)).catch(()=>{});
}
