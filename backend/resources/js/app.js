import './bootstrap';
import Alpine from 'alpinejs';
import Sortable from 'sortablejs';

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

// Manajemen Menu: susun menu web (grup bersarang) & mobile dengan drag & drop.
Alpine.data('menuBuilder', () => ({
    newGroups: 0,
    init() {
        const common = { handle: '.drag-handle', animation: 180, ghostClass: 'sortable-ghost', chosenClass: 'sortable-chosen', dragClass: 'sortable-drag' };
        const top = this.$refs.webTop;
        // Tingkat atas menerima grup & menu; daftar di dalam grup hanya menerima menu (grup tidak bisa bersarang).
        Sortable.create(top, { ...common, group: { name: 'web', pull: true, put: true } });
        top.querySelectorAll('[data-group-list]').forEach((list) => this.bindGroupList(list, common));
        Sortable.create(this.$refs.mobile, { ...common, group: 'mobile' });
        this.common = common;
    },
    bindGroupList(list, common = this.common) {
        Sortable.create(list, {
            ...common,
            group: { name: 'web', pull: true, put: (to, from, el) => el.dataset.type === 'menu' },
            onAdd: () => this.refreshEmpty(),
            onRemove: () => this.refreshEmpty(),
        });
    },
    refreshEmpty() {
        this.$refs.webTop.querySelectorAll('[data-group-list]').forEach((list) => {
            list.closest('[data-type="group"]').querySelector('[data-empty]').classList.toggle('hidden', list.children.length > 0);
        });
    },
    addGroup() {
        const node = this.$refs.groupTemplate.content.firstElementChild.cloneNode(true);
        node.dataset.key = `new-${++this.newGroups}`;
        this.$refs.webTop.appendChild(node);
        this.bindGroupList(node.querySelector('[data-group-list]'));
        node.querySelector('input').focus();
        node.scrollIntoView({ behavior: 'smooth', block: 'center' });
    },
    removeGroup(button) {
        const group = button.closest('[data-type="group"]');
        // Isi grup dikeluarkan ke tingkat atas tepat setelah grup, bukan ikut terhapus.
        [...group.querySelector('[data-group-list]').children].reverse().forEach((item) => group.after(item));
        group.remove();
    },
    serialize() {
        const web = [...this.$refs.webTop.children].map((el) => el.dataset.type === 'menu'
            ? { type: 'menu', id: Number(el.dataset.id) }
            : {
                type: 'group',
                key: el.dataset.key,
                label: el.querySelector('[data-group-label]').value,
                icon: el.querySelector('[data-group-icon]').value,
                items: [...el.querySelector('[data-group-list]').children].map((item) => Number(item.dataset.id)),
            });
        const mobile = [...this.$refs.mobile.children].map((el) => Number(el.dataset.id));
        this.$refs.layout.value = JSON.stringify({ web, mobile });
    },
}));

window.Alpine = Alpine;
Alpine.start();
