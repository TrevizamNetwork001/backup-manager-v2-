(() => {
    const panel = document.getElementById('mega-backup');
    if (!panel?.dataset.megaProgressUrl) return;

    let loading = false;
    const setText = (selector, value) => {
        const target = panel.querySelector(selector);
        if (target) target.textContent = value;
    };
    const formatNumber = value => new Intl.NumberFormat('pt-BR').format(Number(value) || 0);
    const formatSize = value => {
        const bytes = Number(value) || 0;
        const unit = bytes >= 1073741824 ? 'GB' : 'MB';
        const divisor = unit === 'GB' ? 1073741824 : 1048576;
        return `${new Intl.NumberFormat('pt-BR', {maximumFractionDigits: 1, minimumFractionDigits: 1}).format(bytes / divisor)} ${unit}`;
    };

    const refresh = async () => {
        if (loading || !panel.open || document.hidden) return;
        loading = true;
        try {
            const response = await fetch(panel.dataset.megaProgressUrl, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'Accept': 'application/json'},
            });
            if (!response.ok) throw new Error('progress_unavailable');
            const {progress, quota} = await response.json();
            if (!progress) throw new Error('progress_unavailable');
            const percent = Math.max(0, Math.min(100, Number(progress.percent) || 0));
            const progressBar = panel.querySelector('[data-mega-progress]');
            if (progressBar) progressBar.value = percent;
            setText('[data-mega-percent]', `${new Intl.NumberFormat('pt-BR', {maximumFractionDigits: 1}).format(percent)}%`);
            setText('[data-mega-verified]', formatNumber(progress.device_verified));
            setText('[data-mega-total]', formatNumber(progress.device_total));
            setText('[data-mega-pending]', formatNumber(progress.device_pending));
            setText('[data-mega-failed]', formatNumber(progress.device_failed));
            setText('[data-mega-system]', formatNumber(progress.system_verified));
            if (quota && Number(quota.total_bytes) > 0) {
                setText('[data-mega-used]', formatSize(quota.used_bytes));
                setText('[data-mega-free]', formatSize(quota.free_bytes));
                setText('[data-mega-total-space]', `Capacidade total: ${formatSize(quota.total_bytes)}`);
            }
            setText('[data-mega-updated]', `Atualizado às ${new Date().toLocaleTimeString('pt-BR', {hour: '2-digit', minute: '2-digit'})}. A lista de resultados é atualizada ao recarregar a página.`);
        } catch {
            setText('[data-mega-updated]', 'Não foi possível atualizar agora. A página continua disponível.');
        } finally {
            loading = false;
        }
    };

    panel.addEventListener('toggle', refresh);
    document.addEventListener('visibilitychange', refresh);
    refresh();
    window.setInterval(refresh, 15000);
})();
