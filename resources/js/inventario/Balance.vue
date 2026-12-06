<script setup>
import { computed } from 'vue';

const props = defineProps({ rows: Array, regional: String });
const keys = ['cantidad', 'hectareas', 'tierra', 'gastos'];
const empty = () => Object.fromEntries(keys.map(key => [key, 0]));
const add = (target, source) => keys.forEach(key => { target[key] += Number(source[key] ?? 0); });
const build = tramo => {
    const municipios = new Map();
    const gratuitos = empty();
    const otros = empty();
    for (const row of props.rows.filter(item => item.tramo === tramo)) {
        if (!municipios.has(row.municipio)) municipios.set(row.municipio, { municipio: row.municipio, gratuitos: empty(), otros: empty() });
        add(municipios.get(row.municipio)[row.categoria], row);
        add(row.categoria === 'gratuitos' ? gratuitos : otros, row);
    }
    return { municipios: [...municipios.values()], total: { municipio: 'Total', gratuitos, otros } };
};
const tables = computed(() => [
    { title: 'Gratuitos y títulos de hasta 5 hectáreas', group: 'Hasta 5 ha', ...build('hasta_cinco') },
    { title: 'Títulos mayores de 5 hectáreas', group: 'Mayores de 5 ha', ...build('mayores') },
]);
const columns = computed(() => [
    ['municipio', 'Municipio', row => row.municipio],
    ['cantidad', 'N.º títulos', row => row.gratuitos.cantidad + row.otros.cantidad],
    ['gratuitos', 'N.º títulos', row => row.gratuitos.cantidad],
    ['area-gratis', 'Has.', row => area.format(row.gratuitos.hectareas)],
    ['gastos-gratis', 'Gastos', row => money.format(row.gratuitos.gastos)],
    ['otros', 'N.º títulos', row => row.otros.cantidad],
    ['area-otros', 'Has.', row => area.format(row.otros.hectareas)],
    ['tierra', 'Valor tierra', row => money.format(row.otros.tierra)],
    ['gastos', 'Gastos', row => money.format(row.otros.gastos)],
    ['total', 'Total', row => money.format(row.otros.tierra + row.otros.gastos)],
]);
const money = new Intl.NumberFormat('es-HN', { style: 'currency', currency: 'HNL' });
const area = new Intl.NumberFormat('es-HN', { maximumFractionDigits: 6 });
const general = computed(() => {
    const result = empty();
    for (const table of tables.value) {
        add(result, table.total.gratuitos);
        add(result, table.total.otros);
    }
    return result;
});
</script>

<template>
    <div class="balance">
        <p v-if="regional">{{ regional }}</p>
        <section v-for="table in tables" :key="table.group" class="card">
            <h2>{{ table.title }}</h2>
            <div class="table-wrap" tabindex="0" :aria-label="table.title">
                <table>
                    <thead>
                        <tr><th colspan="2" scope="colgroup">Inventario</th><th class="free" colspan="3" scope="colgroup">Gratuitos</th><th class="other" colspan="5" scope="colgroup">{{ table.group }} · Otros títulos</th></tr>
                        <tr><th v-for="[key, label] in columns" :key="key" scope="col">{{ label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in table.municipios" :key="row.municipio"><td v-for="[key, , value] in columns" :key="key">{{ value(row) }}</td></tr>
                        <tr v-if="!table.municipios.length"><td colspan="10">Sin títulos en esta clasificación.</td></tr>
                    </tbody>
                    <tfoot><tr><td v-for="[key, , value] in columns" :key="key">{{ value(table.total) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        <section class="card">
            <h2>Total general</h2>
            <dl><div><dt>Títulos</dt><dd>{{ general.cantidad }}</dd></div><div><dt>Área (ha)</dt><dd>{{ area.format(general.hectareas) }}</dd></div><div><dt>Valor tierra</dt><dd>{{ money.format(general.tierra) }}</dd></div><div><dt>Gastos</dt><dd>{{ money.format(general.gastos) }}</dd></div><div><dt>Total</dt><dd>{{ money.format(general.tierra + general.gastos) }}</dd></div></dl>
        </section>
    </div>
</template>

<style scoped>
.balance { display: grid; gap: 1rem; }
.balance table { white-space: nowrap; font-variant-numeric: tabular-nums; }
.balance td:not(:first-child) { text-align: right; }
.free { background: var(--table-blue, #dceaf7); }
.other { background: var(--table-gold, #f9e9d6); }
tfoot { background: var(--table-total, #e8f1eb); font-weight: 750; }
</style>
