import './bootstrap';
import { createApp } from 'vue';

const element = document.getElementById('inventario');
if (element) {
    import('./inventario/Inventario.vue').then(({ default: Inventario }) =>
        createApp(Inventario, { preview: element.dataset.preview === 'true' }).mount(element));
}

const admin = document.querySelector('[data-administracion]');
if (admin) {
    import('./administracion/Administracion.vue').then(({ default: Administracion }) =>
        createApp(Administracion, { modulo: admin.dataset.administracion, csrf: admin.dataset.csrf }).mount(admin));
}

const regionalInventory = document.querySelector('[data-inventario-regional]');
if (regionalInventory) {
    import('./administracion/InventarioRegional.vue').then(({ default: InventarioRegional }) =>
        createApp(InventarioRegional, { csrf: regionalInventory.dataset.csrf }).mount(regionalInventory));
}
