<script setup>
import { computed } from 'vue';

const props = defineProps({ grupos: { type: Array, default: () => [] }, anio: Number, mes: Number, meses: Array, regional: String, referenciaExcel: { type: Array, default: () => [] } });
const periodo = computed(() => props.mes
    ? `${props.meses[props.mes - 1]} de ${props.anio}`
    : `Del 1 de enero al 31 de diciembre de ${props.anio}`);
const fechaSaldoInicial = computed(() => new Intl.DateTimeFormat('es-HN', {
    dateStyle: 'long', timeZone: 'UTC',
}).format(new Date(Date.UTC(props.anio, Math.max(0, props.mes - 1), 0))));
const zero = () => ({ cantidad: 0, hectareas: 0, tierra: 0, gastos: 0 });
const amount = row => row.tierra + row.gastos;
function sumar(target, row) {
    for (const key of Object.keys(target)) target[key] += ['tierra', 'gastos'].includes(key) ? Math.round(Number(row[key] || 0) * 100) : Number(row[key] || 0);
}
const tablas = computed(() => [['persona', 'Títulos individuales'], ['empresa_campesina', 'Empresas campesinas']].map(([tipo, titulo]) => {
    const periodos = Array.from({ length: 13 }, () => ({ entrada: zero(), entrega: zero() }));
    for (const row of props.grupos) if (row.beneficiario === tipo) sumar(periodos[Number(row.mes)][row.tipo], row);
    const apertura = periodos[0];
    let cantidad = apertura.entrada.cantidad - apertura.entrega.cantidad;
    let valor = amount(apertura.entrada) - amount(apertura.entrega);
    const inicial = { cantidad, valor };
    const total = { entrada: zero(), entrega: zero() };
    const filas = periodos.slice(1).map((p, i) => {
        for (const tipo of ['entrada', 'entrega']) for (const key of Object.keys(p[tipo])) total[tipo][key] += p[tipo][key];
        cantidad += p.entrada.cantidad - p.entrega.cantidad;
        valor += amount(p.entrada) - amount(p.entrega);
        return { ...p, mes: props.meses[i], cantidad, valor };
    });
    if (props.mes) {
        const seleccionada = filas[props.mes - 1];
        const anterior = filas[props.mes - 2] ?? inicial;
        return { titulo, inicial: anterior, filas: [seleccionada], total: seleccionada };
    }
    return { titulo, inicial, filas, total: { ...total, mes: 'Totales', cantidad, valor } };
}));
const cotejo = computed(() => props.referenciaExcel
    .filter(fila => !props.mes || fila.mes === props.mes)
    .map(fila => {
        const tabla = tablas.value[fila.beneficiario === 'empresa_campesina' ? 1 : 0];
        const calculado = fila.mes === 0 ? tabla.inicial : tabla.filas[props.mes ? 0 : fila.mes - 1];
        return { ...fila, titulo: tabla.titulo, diferencia: fila.valor == null || !calculado
            ? null : calculado.valor - Math.round(fila.valor * 100) };
    }));
const area = new Intl.NumberFormat('es-HN', { maximumFractionDigits: 6 });
const moneda = new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dinero = cents => moneda.format(cents / 100);
const values = p => [p.cantidad, area.format(p.hectareas), dinero(p.tierra), dinero(p.gastos), dinero(amount(p))];
</script>

<template>
    <div class="resumen-mensual">
        <header>
            <div>
                <p>Instituto Nacional Agrario · {{ regional }}</p>
                <h2>Títulos recibidos y entregados</h2>
                <p class="periodo">{{ periodo }} · Valores en lempiras</p>
            </div>
        </header>
        <section v-for="tabla in tablas" :key="tabla.titulo" class="card">
            <h2>{{ tabla.titulo }}</h2>
            <div class="table-wrap" tabindex="0" :aria-label="tabla.titulo">
                <table>
                    <thead>
                        <tr><th rowspan="2" scope="col">Mes</th><th colspan="5" scope="colgroup">Recibidos</th><th colspan="5" scope="colgroup">Entregados</th><th colspan="2" scope="colgroup">Saldos</th></tr>
                        <tr><th v-for="(label, i) in ['Cant.','Has.','Tierra','Gastos adm.','Valor','Cant.','Has.','Tierra','Gastos adm.','Valor','Cant.','Valor']" :key="i" scope="col">{{ label }}</th></tr>
                    </thead>
                    <tbody>
                        <tr><th scope="row" colspan="11">Saldo inicial al {{ fechaSaldoInicial }}</th><td>{{ tabla.inicial.cantidad }}</td><td>{{ dinero(tabla.inicial.valor) }}</td></tr>
                        <tr v-for="fila in tabla.filas" :key="fila.mes"><th scope="row">{{ fila.mes }}</th><td v-for="(value, i) in [...values(fila.entrada), ...values(fila.entrega), fila.cantidad, dinero(fila.valor)]" :key="i">{{ value }}</td></tr>
                    </tbody>
                    <tfoot v-if="!mes"><tr><th scope="row">Totales</th><td v-for="(value, i) in [...values(tabla.total.entrada), ...values(tabla.total.entrega), tabla.total.cantidad, dinero(tabla.total.valor)]" :key="i">{{ value }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        <details v-if="cotejo.length" class="card">
            <summary>Comparar con el resumen del Excel original</summary>
            <div class="table-wrap" tabindex="0" aria-label="Comparación de saldos">
                <table>
                    <thead><tr><th>Tipo</th><th>Periodo Excel</th><th>Recibidos Excel</th><th>Entregados Excel</th><th>Saldo Excel</th><th>Diferencia con el sistema</th></tr></thead>
                    <tbody>
                        <tr v-for="fila in cotejo" :key="fila.beneficiario + '-' + fila.mes">
                            <td>{{ fila.titulo }}</td><td>{{ fila.etiqueta }}</td><td>{{ fila.recibidos ?? '—' }}</td>
                            <td>{{ fila.entregados ?? '—' }}</td><td>{{ fila.valor == null ? '—' : moneda.format(fila.valor) }}</td>
                            <td>{{ fila.diferencia == null || fila.mes === 0 ? '—' : dinero(fila.diferencia) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
        <p>El saldo acumula recibidos menos entregados según los movimientos registrados.</p>
    </div>
</template>

<style scoped>
.resumen-mensual { display: grid; gap: 16px; }
.periodo::first-letter { text-transform: uppercase; }
table { white-space: nowrap; font-variant-numeric: tabular-nums; }
td { text-align: right; }
thead tr:first-child th { text-align: center; background: var(--table-blue, #d7ebf1); }
thead tr:first-child th:nth-child(3) { background: var(--table-gold, #f9e8d5); }
tbody th { text-transform: capitalize; }
tfoot td, tfoot th { background: var(--table-total, #c7e2e8); font-weight: 750; }
</style>
