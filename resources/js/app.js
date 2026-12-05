import './bootstrap';
import { createApp } from 'vue';

const admin = document.querySelector('[data-administracion]');
if (admin) {
    import('./administracion/Administracion.vue').then(({ default: Administracion }) =>
        createApp(Administracion, { modulo: admin.dataset.administracion, csrf: admin.dataset.csrf }).mount(admin));
}

const regionalInventory = document.querySelector('[data-inventario-regional]');
if (regionalInventory) {
    import('./administracion/InventarioRegional.vue').then(({ default: InventarioRegional }) =>
        createApp(InventarioRegional).mount(regionalInventory));
}
