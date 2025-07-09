/**
 * 文件路径: public/assets/js/admin_dashboard.js (新建)
 * 描述: 管理员仪表盘图表初始化脚本。
 */
document.addEventListener('DOMContentLoaded', function () {
    // 1. 渲染挂号人次趋势图
    const regChartCanvas = document.getElementById('registrationTrendChart');
    if (regChartCanvas) {
        try {
            // 从 canvas 的 data-* 属性中获取PHP传递的JSON数据
            const weeklyData = JSON.parse(regChartCanvas.dataset.weeklyData || '{}');
            
            // 获取颜色变量，适配深色/浅色模式
            const style = getComputedStyle(document.body);
            const primaryColor = style.getPropertyValue('--link-color').trim();
            const gridColor = style.getPropertyValue('--border-color-light').trim();
            const textColor = style.getPropertyValue('--text-color-secondary').trim();
            
            // 图表通用配置
            const chartOptions = {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, ticks: { color: textColor }, grid: { color: gridColor } },
                    x: { ticks: { color: textColor }, grid: { color: gridColor } }
                },
                plugins: { legend: { labels: { color: textColor } } }
            };

            new Chart(regChartCanvas, {
                type: 'line',
                data: {
                    labels: weeklyData.labels,
                    datasets: [{
                        label: '近7日挂号人次',
                        data: weeklyData.registrationData,
                        borderColor: primaryColor,
                        backgroundColor: primaryColor + '33', // 20% 透明度
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: chartOptions
            });
        } catch (e) {
            console.error("渲染挂号趋势图失败:", e);
        }
    }

    // 2. 渲染收入趋势图
    const revChartCanvas = document.getElementById('revenueTrendChart');
    if (revChartCanvas) {
         try {
            const weeklyData = JSON.parse(revChartCanvas.dataset.weeklyData || '{}');
            
            const style = getComputedStyle(document.body);
            const gridColor = style.getPropertyValue('--border-color-light').trim();
            const textColor = style.getPropertyValue('--text-color-secondary').trim();
            
            const chartOptions = {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, ticks: { color: textColor }, grid: { color: gridColor } },
                    x: { ticks: { color: textColor }, grid: { color: gridColor } }
                },
                plugins: { legend: { labels: { color: textColor } } }
            };

            new Chart(revChartCanvas, {
                type: 'line',
                data: {
                    labels: weeklyData.labels,
                    datasets: [{
                        label: '近7日总收入 (元)',
                        data: weeklyData.revenueData,
                        borderColor: '#28a745', // 绿色
                        backgroundColor: '#28a74533',
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: chartOptions
            });
        } catch (e) {
            console.error("渲染收入趋势图失败:", e);
        }
    }
});
