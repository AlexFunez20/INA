<script setup>
import { computed, onMounted, ref } from 'vue';
import Inventario from '../inventario/Inventario.vue';

const props = defineProps({ csrf: String });
const regionales = ref([]);
const regionalId = ref('');
const rows = ref([]);
const pagination = ref(null);
const vista = ref('regional');
const seccion = ref('inventario');
const hojas = [
    ['inventario', 'Inventario'], ['nuevos', 'Títulos nuevos'], ['movimientos', 'Movimientos'],
    ['tegus', 'Títulos en Tegus'], ['empresas', 'Empresas'], ['aldia', 'Empresas al día'], ['diario', 'Libro diario'],
    ['resumen', 'Resumen mensual'], ['balance', 'Balance'], ['municipios', 'Municipios'],
];
const mostrarHoja = computed(() => vista.value === 'consolidado' || seccion.value === 'inventario');
const columnas = computed(() => vista.value === 'consolidado' ? fields : fields.slice(2));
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
async function api(path, regional = '') {
    const headers = { Accept: 'application/json' };
    if (regional) headers['X-Regional-Id'] = regional;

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
        const consolidado = vista.value === 'consolidado';
        if (!consolidado && !regionalId.value) {
            rows.value = [];
            pagination.value = null;
            return;
        }
        const result = consolidado
            ? await api('consulta/consolidado?' + query)
            : await api('inventario?' + query, regionalId.value);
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
async function seleccionarHoja(hoja) {
    seccion.value = hoja;
    if (hoja === 'inventario') await load();
}
async function mostrarRegional() {
    vista.value = 'regional';
    await seleccionarHoja('inventario');
}
async function descargarRegional() {
    busy.value = true;
    error.value = '';
    try {
        const response = await fetch('/api/v1/administracion/consulta/inventario/excel', {
            credentials: 'same-origin',
            headers: { 'X-Regional-Id': regionalId.value, Accept: 'application/json' },
        });
        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));
            throw new Error(payload.message || 'No se pudo descargar el inventario.');
        }
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = 'INA-inventario-regional.xlsx';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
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
        if (regionales.value.length) {
            regionalId.value = String(regionales.value[0].id);
            await load();
        }
    } catch (e) {
        error.value = e.message;
    }
});
</script>

<template>
    <div class="regional-inventory">
        <div class="workbook-toolbar">
            <nav class="inventory-switch" aria-label="Alcance del inventario">
                <button type="button" :aria-pressed="vista === 'regional'" :disabled="busy" @click="mostrarRegional">Por regional</button>
                <button type="button" :aria-pressed="vista === 'consolidado'" :disabled="busy" @click="mostrarConsolidado">Consolidado</button>
            </nav>
            <label v-if="vista === 'regional'">Regional
                <select v-model="regionalId" :disabled="busy" @change="seleccionarHoja(seccion)"><option value="">Seleccioná una regional</option><option v-for="regional in regionales" :key="regional.id" :value="String(regional.id)">{{ regional.nombre }}</option></select>
            </label>
            <button v-if="vista === 'regional'" type="button" class="inventory-import" :disabled="busy || !regionalId" @click="seleccionarHoja('importar')">Importar Excel</button>
            <button v-if="vista === 'regional'" class="inventory-download" :disabled="busy || !regionalId" @click="descargarRegional">Descargar Excel</button>
            <a v-else class="inventory-download" :href="enlaceExcel">Descargar Excel consolidado</a>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <section v-if="mostrarHoja" class="inventory-sheet" aria-label="Hoja de inventario">
            <div v-if="vista === 'consolidado'" class="inventory-toolbar">
                <a class="inventory-download" href="/admin/operaciones-regionales">Comparar regionales</a>
            </div>
            <form v-if="vista === 'consolidado'" class="inventory-toolbar" @submit.prevent="load()">
                <label>Alta desde<input v-model="desde" type="date" :max="hasta || undefined"></label>
                <label>Alta hasta<input v-model="hasta" type="date" :min="desde || undefined"></label>
                <button type="submit" :disabled="busy">Consultar</button>
            </form>
            <p v-if="busy" role="status">Cargando inventario…</p>
            <div class="inventory-grid" tabindex="0" aria-label="Tabla desplazable de títulos">
                <table>
                    <thead>
                        <tr class="sheet-groups">
                            <th v-if="vista === 'consolidado'" colspan="2" scope="colgroup">Regional y fecha</th>
                            <th colspan="4" scope="colgroup">Identificación</th>
                            <th colspan="3" scope="colgroup">Ubicación y área</th>
                            <th colspan="2" scope="colgroup">Fechas del título</th>
                            <th colspan="3" scope="colgroup">Valores</th>
                            <th colspan="3" scope="colgroup">Registro de la Propiedad</th>
                            <th colspan="4" scope="colgroup">Registro INA</th>
                            <th colspan="2" scope="colgroup">Clasificación</th>
                        </tr>
                        <tr><th v-for="[label, path] in columnas" :key="path" scope="col">{{ label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id"><td v-for="[,path,isMoney] in columnas" :key="path" :class="{ amount: isMoney }">{{ cell(row, path, isMoney) }}</td></tr>
                        <tr v-if="!busy && !rows.length"><td :colspan="columnas.length">No hay títulos para mostrar.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="pagination && pagination.last_page > 1" class="inventory-pagination">
                <button type="button" :disabled="busy || pagination.current_page <= 1" @click="load(pagination.current_page - 1)">Anterior</button>
                <span>Página {{ pagination.current_page }} de {{ pagination.last_page }}</span>
                <button type="button" :disabled="busy || pagination.current_page >= pagination.last_page" @click="load(pagination.current_page + 1)">Siguiente</button>
            </div>
        </section>
        <Inventario v-else-if="regionalSeleccionada" :consulta-csrf="props.csrf" @volver-inventario="seleccionarHoja('inventario')" :key="regionalId + ':' + seccion" :consulta-regional="regionalSeleccionada" :consulta-seccion="seccion" />
        <nav v-if="vista === 'regional'" class="sheet-tabs" aria-label="Hojas del inventario">
            <button v-for="[key, label] in hojas" :key="key" type="button" :aria-current="seccion === key ? 'page' : undefined" :disabled="busy" @click="seleccionarHoja(key)">{{ label }}</button>
        </nav>
    </div>
</template>

<style scoped>
.regional-inventory {
    --sheet: #fff;
    --sheet-header: #e6efe9;
    --sheet-band: #f4f8f5;
    --sheet-border: #cfded4;
    --sheet-text: #20392f;
    --sheet-accent: #28634f;
    --sheet-link: #245d49;
    --sheet-blue: #d7ebf1;
    --sheet-gold: #f9e8d5;
    --sheet-gold-soft: #fcf7e9;
    --sheet-total: #dcebe2;
    display: grid;
    gap: .65rem;
    min-width: 0;
    color: var(--sheet-text);
}
:global(.dark .regional-inventory) {
    --sheet: #19241f;
    --sheet-header: #283c32;
    --sheet-band: #1e2d26;
    --sheet-border: #3b5146;
    --sheet-text: #e5efe9;
    --sheet-accent: #397d65;
    --sheet-link: #a5e3c2;
    --sheet-blue: #24404a;
    --sheet-gold: #493a25;
    --sheet-gold-soft: #322c20;
    --sheet-total: #2c473c;
}
.workbook-toolbar, .inventory-toolbar, .inventory-switch, .inventory-pagination {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: .6rem;
}
.workbook-toolbar, .inventory-sheet, .sheet-tabs {
    border: 1px solid var(--sheet-border);
    border-radius: .5rem;
    background: var(--sheet);
}
.workbook-toolbar { padding: .8rem; align-items: center; }
.workbook-toolbar > label { display: flex; align-items: center; }
.inventory-switch { padding: .2rem; gap: .15rem; background: var(--sheet-band); border-radius: .4rem; }
.inventory-switch button, .inventory-download, .inventory-toolbar button, .inventory-pagination button {
    padding: .45rem .7rem;
    border-radius: .35rem;
    font-size: .82rem;
    font-weight: 650;
}
.inventory-switch [aria-pressed="true"], .inventory-download, .inventory-toolbar button {
    background: var(--sheet-accent);
    color: white;
}
.inventory-download { margin-inline-start: auto; }
.inventory-import { margin-inline-start: auto; padding: .45rem .7rem; border: 1px solid var(--sheet-border); border-radius: .35rem; color: var(--sheet-link); font-size: .82rem; font-weight: 650; }
.inventory-import + .inventory-download { margin-inline-start: 0; }
label { display: grid; gap: .35rem; font-size: .82rem; font-weight: 650; }
input, select, .inventory-pagination button {
    padding: .4rem .6rem;
    border: 1px solid var(--sheet-border);
    border-radius: .35rem;
    background: var(--sheet);
    color: inherit;
}
button:disabled { opacity: .55; }
.inventory-sheet { min-width: 0; overflow: hidden; }
.inventory-sheet > p, .inventory-sheet > form, .inventory-pagination { padding: .6rem .8rem; }
.inventory-grid { overflow: auto; max-height: 64vh; min-height: 16rem; }
table { width: max-content; min-width: 100%; border-collapse: separate; border-spacing: 0; font-size: .82rem; text-align: left; }
td, th { padding: .38rem .58rem; border-inline-end: 1px solid var(--sheet-border); border-bottom: 1px solid var(--sheet-border); }
thead { position: sticky; top: 0; z-index: 1; }
th { white-space: nowrap; background: var(--sheet-header); }
.sheet-groups th { text-align: center; font-weight: 700; background: #285943; color: #fff; }
.sheet-groups th:nth-last-child(3) { background: #6e552b; }
tbody tr:nth-child(even) { background: var(--sheet-band); }
tbody tr:hover { background: var(--sheet-header); }
.amount { text-align: right; font-variant-numeric: tabular-nums; }
.inventory-pagination { align-items: center; font-size: .82rem; }
.sheet-tabs { display: flex; overflow-x: auto; padding: .28rem .35rem 0; gap: .2rem; }
.sheet-tabs button { flex: 0 0 auto; white-space: nowrap; font-size: .8rem; padding: .5rem .7rem; border-bottom: 3px solid transparent; }
.sheet-tabs button[aria-current="page"] { background: var(--sheet-header); border-bottom-color: #bd964c; border-radius: .35rem .35rem 0 0; font-weight: 700; }
:deep(.consulta-ina) {
    --surface: var(--sheet);
    --line: var(--sheet-border);
    --ink: var(--sheet-text);
    --muted: var(--sheet-text);
    --soft: var(--sheet-header);
    --table-stripe: var(--sheet-band);
    --table-hover: var(--sheet-header);
    --table-blue: var(--sheet-blue);
    --table-gold: var(--sheet-gold);
    --table-gold-soft: var(--sheet-gold-soft);
    --table-total: var(--sheet-total);
    --table-detail-text: var(--sheet-text);
    color-scheme: inherit;
}
:deep(.consulta-ina .filters), :deep(.consulta-ina .expediente-section dd) { background: var(--sheet-band); color: var(--sheet-text); }
:deep(.consulta-ina input), :deep(.consulta-ina select) { background: var(--sheet); color: var(--sheet-text); border-color: var(--sheet-border); }
:deep(.consulta-ina .table-wrap th), :deep(.consulta-ina .content header p),
:deep(.consulta-ina .content h1), :deep(.consulta-ina .movement-summary), :deep(.consulta-ina .pending-order),
:deep(.consulta-ina .expediente-section dt), :deep(.consulta-ina .card small) { color: var(--sheet-text); }

:deep(.consulta-ina .content .table-wrap td),
:deep(.consulta-ina .content .filters) { border-color: var(--sheet-border); }
:deep(.consulta-ina .content .link) { color: var(--sheet-link); }
:deep(.consulta-ina .content .pager button) {
    background: var(--sheet);
    color: var(--sheet-link);
    border-color: var(--sheet-border);
}
:deep(.consulta-ina .content .pager button:disabled) {
    background: var(--sheet-band);
    color: var(--sheet-text);
    opacity: .62;
}
</style>
