import './bootstrap';
import { createApp } from 'vue';

const element = document.getElementById('inventario');
if (element) {
    import('./inventario/Inventario.vue').then(({ default: Inventario }) =>
        createApp(Inventario, { preview: element.dataset.preview === 'true' }).mount(element));
}
