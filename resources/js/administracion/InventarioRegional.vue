<script setup>
import { computed, onMounted, ref } from 'vue';

const regionales = ref([]);
const regionalId = ref('');
const rows = ref([]);
const summary = ref(null);
const pagination = ref(null);
const search = ref('');
const busy = ref(false);
const error = ref('');
const totals = computed(() => [
    ['Títulos registrados', summary.value?.titulos?.total ?? '—'],
    ['En existencia', summary.value?.titulos?.en_existencia ?? '—'],
    ['Pagados pendientes de entrega', summary.value?.titulos?.pagado_no_entregado ?? '—'],
    ['Saldo de cartera', money(summary.value?.deuda?.total)],
]);
const fields = [
    ['N.º', 'numero'], ['Beneficiario', 'beneficiario.nombre'], ['Expediente', 'expediente'],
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
async function api(path, regional = '') {
    const headers = { Accept: 'application/json' };
    if (regional) headers['X-Regional-Id'] = regional;
    const response = await fetch('/api/v1/administracion/' + path, { credentials: 'same-origin', headers });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || 'No se pudo consultar el inventario.');
    return payload;
}
async function load(page = 1, refreshSummary = false) {
    if (busy.value) return;
    if (refreshSummary) {
        rows.value = [];
        summary.value = null;
        pagination.value = null;
        search.value = '';
    }
    if (!regionalId.value) return;
    error.value = '';
    busy.value = true;
    try {
        const query = new URLSearchParams({ page, per_page: 25 });
        if (search.value.trim()) query.set('buscar', search.value.trim());
        const [result, snapshot] = await Promise.all([
            api('inventario?' + query, regionalId.value),
            refreshSummary ? api('inventario/resumen', regionalId.value) : Promise.resolve(null),
        ]);
        rows.value = result.data;
        pagination.value = result.meta;
        if (snapshot) summary.value = snapshot.data;
    } catch (e) { error.value = e.message; }
    finally { busy.value = false; }
}
onMounted(async () => {
    try {
        regionales.value = (await api('regionales')).data;
        if (regionales.value.length) {
            regionalId.value = String(regionales.value[0].id);
            await load(1, true);
        }
    } catch (e) { error.value = e.message; }
});
</script>

<template>
    <div class="regional-inventory">
        <form class="inventory-toolbar" @submit.prevent="load()">
            <label>Regional<select v-model="regionalId" :disabled="busy" @change="load(1, true)"><option value="">Seleccioná una regional</option><option v-for="regional in regionales" :key="regional.id" :value="String(regional.id)">{{ regional.nombre }}</option></select></label>
            <label>Beneficiario, identidad o expediente<input v-model="search" :disabled="busy || !regionalId" type="search"></label>
            <button type="submit" :disabled="busy || !regionalId">Buscar</button>
        </form>
        <div v-if="regionalId" class="inventory-metrics">
            <div v-for="[label, value] in totals" :key="label"><span>{{ label }}</span><strong>{{ value }}</strong></div>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="busy" role="status">Cargando inventario…</p>
        <section class="inventory-sheet" aria-label="Inventario de títulos de propiedad">
            <h2>Inventario de títulos de propiedad</h2>
            <div class="inventory-grid" tabindex="0" aria-label="Tabla desplazable de títulos">
                <table>
                    <thead>
                        <tr><th colspan="4">Identificación</th><th colspan="3">Ubicación y área</th><th colspan="2">Fechas</th><th colspan="3">Valores</th><th colspan="3">Registro de la Propiedad</th><th colspan="4">Registro INA</th><th colspan="2">Clasificación</th></tr>
                        <tr><th v-for="[label, path] in fields" :key="path" scope="col">{{ label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id"><td v-for="[,path,isMoney] in fields" :key="path" :class="{ amount: isMoney }">{{ cell(row, path, isMoney) }}</td></tr>
                        <tr v-if="!busy && !rows.length"><td :colspan="fields.length">{{ regionalId ? 'No hay títulos para mostrar.' : 'Seleccioná una regional para consultar sus títulos.' }}</td></tr>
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
.inventory-toolbar button{padding:.65rem 1rem;border-radius:.55rem;background:#28634f;color:white;font-weight:650}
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
