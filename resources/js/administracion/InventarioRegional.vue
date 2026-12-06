<script setup>
import { computed, onMounted, ref } from 'vue';
import Inventario from '../inventario/Inventario.vue';

const regionales = ref([]);
const regionalId = ref('');
const rows = ref([]);
const pagination = ref(null);
const vista = ref('regional');
const desde = ref('');
const hasta = ref('');
const enlaceExcel = computed(() => {
    const query = new URLSearchParams({ consolidado: '1' });
    if (desde.value) query.set('desde', desde.value);
    if (hasta.value) query.set('hasta', hasta.value);
    return '/api/v1/administracion/consulta/inventario/excel?' + query;
});
const regionalSeleccionada = computed(() => regionales.value.find(regional => String(regional.id) === regionalId.value));
const busy = ref(false);
const error = ref('');
const fields = [
    ['Regional', 'regional_nombre'], ['Fecha de alta', 'fecha_alta'], ['N.º', 'numero'], ['Beneficiario', 'beneficiario.nombre'], ['Expediente', 'expediente'],
    ['Identidad', 'beneficiario.identidad'], ['Municipio', 'municipio.nombre'], ['Ubicación', 'aldea'],
    ['Área (ha)', 'area_has'], ['Incoado', 'fecha_incoado'], ['Emisión', 'fecha_emision'],
    ['Valor tierra', 'valor_tierra', true], ['Gastos administrativos', 'gastos_admon', true], ['Total', 'total', true],
    ['Número', 'registro_propiedad.numero'], ['Tomo', 'registro_propiedad.tomo'], ['Fecha', 'registro_propiedad.fecha'],
    ['Número', 'registro_ina.numero'], ['Lista', 'registro_ina.lista'], ['Rollo', 'registro_ina.rollo'], ['Fecha', 'registro_ina.fecha'],
    ['Tipo de título', 'tipo_titulo.nombre'], ['Observaciones', 'observaciones'],
];

function money(value) {
    return value == null ? '—' : new Intl.NumberFormat('es-HN', { style: 'currency', currency: 'HNL' }).format(Number(value));
}
function cell(row, path, isMoney) {
    const value = path.split('.').reduce((item, key) => item?.[key], row);
    return isMoney ? money(value) : (value || value === 0 ? value : '—');
}
async function api(path) {
    const headers = { Accept: 'application/json' };

    const response = await fetch('/api/v1/administracion/' + path, { credentials: 'same-origin', headers });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || 'No se pudo consultar el inventario.');
    return payload;
}
async function load(page = 1) {
    if (busy.value) return;
    error.value = '';
    busy.value = true;
    try {
        const query = new URLSearchParams({ page, per_page: 25 });
        if (desde.value) query.set('desde', desde.value);
        if (hasta.value) query.set('hasta', hasta.value);
        const result = await api('consulta/consolidado?' + query);
        rows.value = result.data;
        pagination.value = result.meta;
    } catch (e) {
        rows.value = [];
        pagination.value = null;
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
async function mostrarConsolidado() {
    vista.value = 'consolidado';
    await load();
}
onMounted(async () => {
    try {
        regionales.value = (await api('regionales')).data;
        if (regionales.value.length) regionalId.value = String(regionales.value[0].id);
    } catch (e) {
        error.value = e.message;
    }
});
</script>

<template>
    <div class="regional-inventory">
        <nav class="inventory-toolbar" aria-label="Alcance del inventario">
            <button type="button" :aria-pressed="vista === 'regional'" :disabled="busy" @click="vista = 'regional'">Por regional</button>
            <button type="button" :aria-pressed="vista === 'consolidado'" :disabled="busy" @click="mostrarConsolidado">Consolidado</button>
        </nav>
        <p v-if="error" role="alert">{{ error }}</p>
        <template v-if="vista === 'regional'">
            <div class="inventory-toolbar">
                <label>Regional
                    <select v-model="regionalId"><option value="">Seleccioná una regional</option><option v-for="regional in regionales" :key="regional.id" :value="String(regional.id)">{{ regional.nombre }}</option></select>
                </label>
            </div>
            <Inventario v-if="regionalSeleccionada" :key="regionalId" :consulta-regional="regionalSeleccionada" />
        </template>
        <section v-else class="inventory-sheet" aria-label="Inventario consolidado">
            <h2>Inventario consolidado</h2>
            <form class="inventory-toolbar" @submit.prevent="load()">
                <label>Alta desde<input v-model="desde" type="date" :max="hasta || undefined"></label>
                <label>Alta hasta<input v-model="hasta" type="date" :min="desde || undefined"></label>
                <button type="submit" :disabled="busy">Consultar</button>
                <a class="inventory-download" :href="enlaceExcel">Descargar Excel consolidado</a>
            </form>
            <p v-if="busy" role="status">Cargando inventario…</p>
            <div class="inventory-grid" tabindex="0" aria-label="Tabla desplazable de títulos">
                <table>
                    <thead>
                        <tr><th v-for="[label, path] in fields" :key="path" scope="col">{{ label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id"><td v-for="[,path,isMoney] in fields" :key="path" :class="{ amount: isMoney }">{{ cell(row, path, isMoney) }}</td></tr>
                        <tr v-if="!busy && !rows.length"><td :colspan="fields.length">No hay títulos para mostrar.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="pagination && pagination.last_page > 1" class="inventory-pagination">
                <button type="button" :disabled="busy || pagination.current_page <= 1" @click="load(pagination.current_page - 1)">Anterior</button>
                <span>Página {{ pagination.current_page }} de {{ pagination.last_page }}</span>
                <button type="button" :disabled="busy || pagination.current_page >= pagination.last_page" @click="load(pagination.current_page + 1)">Siguiente</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.regional-inventory{display:grid;gap:1rem}.inventory-toolbar{display:flex;flex-wrap:wrap;align-items:end;gap:1rem}
.inventory-toolbar label{display:grid;gap:.35rem;font-size:.875rem;font-weight:650;min-width:min(100%,14rem)}
.inventory-toolbar input,.inventory-toolbar select,.inventory-pagination button{padding:.6rem .8rem;border:1px solid #7b978b;border-radius:.55rem;background:Canvas;color:CanvasText}
.inventory-toolbar button,.inventory-download{padding:.65rem 1rem;border-radius:.55rem;background:#28634f;color:white;font-weight:650}
button:disabled{opacity:.55}.inventory-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(11rem,1fr));gap:.75rem}
.inventory-metrics div,.inventory-sheet{padding:1rem;border:1px solid color-mix(in srgb,currentColor 20%,transparent);border-radius:.8rem}
.inventory-metrics div{border-top:3px solid #548873}.inventory-metrics span,.inventory-metrics strong{display:block}
.inventory-metrics strong{font-size:1.45rem;margin-top:.25rem}.inventory-sheet{min-width:0}
.inventory-sheet h2{font-size:1.1rem;font-weight:750;margin-bottom:.8rem}.inventory-grid{overflow:auto;max-height:65vh;border:1px solid #7b978b;border-radius:.4rem}
table{width:max-content;min-width:100%;border-collapse:separate;border-spacing:0;font-size:.875rem;text-align:left}
td,th{padding:.52rem .72rem;border-inline-end:1px solid #7b978b52;border-bottom:1px solid #7b978b52}
th{white-space:nowrap}thead tr:first-child th{background:#214f3e;color:white}thead tr:nth-child(2) th{background:#dcebe2;color:#233f35}
tbody tr:nth-child(even){background:#7b978b14}tbody tr:hover{background:#7b978b26}.amount{text-align:right;font-variant-numeric:tabular-nums}
.inventory-pagination{display:flex;gap:.65rem;align-items:center;margin-top:1rem}
</style>
