import './bootstrap';
import Alpine from 'alpinejs';

// Angka yang menghitung naik saat halaman dimuat (dilewati bila pengguna memilih kurangi gerakan).
Alpine.data('countUp', (target, duration = 700) => ({
    n: 0,
    init() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || target === 0) {
            this.n = target;
            return;
        }
        const start = performance.now();
        const tick = (now) => {
            const t = Math.min(1, (now - start) / duration);
            this.n = Math.round(target * (1 - Math.pow(1 - t, 3)));
            if (t < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    },
}));

window.Alpine = Alpine;
Alpine.start();
