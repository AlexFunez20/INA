<script setup>
import camposEacp from '../../campos-eacp.json';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import Balance from './Balance.vue';
import ResumenMensual from './ResumenMensual.vue';
import './inventario.css';

const props = defineProps({ preview: Boolean, consultaRegional: Object, consultaSeccion: String });
const demo = [
    { id: 148, expediente: 'INA-2026-0148', beneficiario: { nombre: 'María López' }, municipio: { nombre: 'Arizona' }, estado: 'en_existencia' },
    { id: 147, expediente: 'INA-2026-0147', beneficiario: { nombre: 'Carlos Montoya' }, municipio: { nombre: 'Tela' }, estado: 'en_ip' },
    { id: 146, expediente: 'INA-2026-0146', beneficiario: { nombre: 'Cooperativa El Pital' }, municipio: { nombre: 'La Ceiba' }, estado: 'pagado_no_entregado' },
];
const navigation = [
    ['panel', 'Panel'],
    ['nuevos', 'Títulos nuevos'],
    ['movimientos', 'Movimientos'],
    ['tegus', 'Títulos en Tegus'],
    ['empresas', 'Empresas'],
    ['aldia', 'Empresas al día'],
    ['diario', 'Libro diario'],
    ['resumen', 'Resumen mensual'],
    ['balance', 'Balance'],
    ['municipios', 'Municipios'],
];
const sections = {
    panel: 'Panel de inventario', nuevos: 'Títulos nuevos', expediente: 'Expediente', empresas: 'Empresas',
    diario: 'Libro diario', aldia: 'Empresas al día con los pagos', tegus: 'Títulos en Tegus',
    movimientos: 'Movimientos de inventario', municipios: 'Municipios', registrar: 'Registrar título',
    importar: 'Importar inventario', balance: 'Balance', resumen: 'Resumen mensual',
};
const sectionPaths = {
    panel: '/panel', nuevos: '/titulos-nuevos', movimientos: '/movimientos',
    tegus: '/titulos-en-tegus', empresas: '/empresas', aldia: '/empresas-al-dia',
    diario: '/libro-diario', resumen: '/resumen-mensual', balance: '/balance',
    municipios: '/municipios', registrar: '/titulos/registrar', importar: '/inventario/importar',
};
const routeBase = props.preview ? '/vista-previa' : '';
function updateLocation(path) {
    if (props.consultaRegional) return;
    const destination = routeBase + path;
    if (window.location.pathname !== destination) window.history.pushState(null, '', destination);
}
let pendingHistory = false;
let returnAfterLogin = sectionPaths.panel;
function showLogin() {
    const { pathname, search, hash } = window.location;
    if (pathname === '/login') return;
    returnAfterLogin = pathname === '/' ? sectionPaths.panel : pathname + search + hash;
    window.history.replaceState(null, '', '/login');
}
function restoreLocation() {
    if (!session.value) {
        showLogin();
        return;
    }
    if (session.value.debe_cambiar_password) return;
    if (busy.value) {
        pendingHistory = true;
        return;
    }
    pendingHistory = false;
    if (!props.preview && window.location.pathname === '/login') {
        window.history.replaceState(null, '', returnAfterLogin);
        returnAfterLogin = sectionPaths.panel;
    }
    const path = window.location.pathname.slice(routeBase.length).replace(/\/$/, '') || '/';
    const expediente = path.match(/^\/expedientes\/([1-9]\d*)$/);
    if (expediente) return openRecord({ id: Number(expediente[1]) }, false);
    const view = Object.keys(sectionPaths).find(key => sectionPaths[key] === path) ?? 'panel';
    return choose(view, false);
}
const money = value => value == null ? '—' : 'L ' + Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const amountBeforeOrder = title => ['en_existencia', 'en_ip'].includes(title.estado) && Number(title.total) > 0 ? title.total : null;
const status = value => ({ en_existencia: 'En existencia', en_ip: 'En IP', pagado_no_entregado: 'Pagado no entregado', entregado: 'Entregado', anulado: 'Anulado' })[value] || value;
const page = ref('panel');
const session = ref(props.consultaRegional ? { regional_id: props.consultaRegional.id, regional_nombre: props.consultaRegional.nombre } : props.preview ? { nombre: 'Operadora de ejemplo', regional_nombre: 'Litoral Atlántico' } : null);
const initials = computed(() => (session.value?.nombre || '').trim().split(/\s+/).filter(Boolean)
    .slice(0, 2).map(word => Array.from(word)[0]).join('').toUpperCase());
const regionalLabel = computed(() => session.value?.regional_nombre
    || (session.value?.rol === 'administrador_general' ? 'Administración general' : 'Sin regional asignada'));
const sessionKey = 'ina.token';
const token = ref('');
const restoringSession = ref(!props.preview && !props.consultaRegional);
let expirationTimer;
let lastRenewal = 0;
let renewing = false;
const activityEvents = ['pointerdown', 'keydown', 'input', 'scroll'];
const error = ref('');
const busy = ref(false);
const filters = reactive({ buscar: '', beneficiario: '', municipio_id: '', expediente: '', estado: '' });
const login = reactive({ email: '', password: '' });
const passwordVisible = ref(false);
const cambioPassword = reactive({ password_actual: '', password: '', password_confirmation: '' });
const importFile = ref(null);
const registroEmpresa = ref(false);
const registroTegus = ref(false);
const envioNuevo = reactive({ fecha: '', referencia: '', responsable: '' });
const datosEmpresa = reactive({});
const importReview = ref(null);
const importMessage = ref('');
const canImport = computed(() => Boolean(session.value?.regional_id && !props.consultaRegional));
const titleForm = reactive({
    expediente: '', beneficiario_id: '', municipio_id: '', tipo_titulo_id: '',
    aldea: '', area_has: '', fecha_incoado: '', fecha_emision: '',
    valor_tierra: '', gastos_admon: '',
    reg_prop_numero: '', reg_prop_tomo: '', reg_prop_fecha: '',
    ina_numero: '', ina_lista: '', ina_rollo: '', ina_fecha: '',
});
const totalTitulo = computed(() => {
    if (titleForm.valor_tierra === '' || titleForm.gastos_admon === '') return '—';
    const centavos = Math.round(Number(titleForm.valor_tierra) * 100) + Math.round(Number(titleForm.gastos_admon) * 100);
    return money(centavos / 100);
});
const beneficiarySearch = ref('');
const beneficiaryMode = ref('nuevo');
const newBeneficiary = reactive({ nombre: '', tipo: 'persona', identidad: '', rtn: '', telefono: '', direccion: '' });
function resetBeneficiary() {
    beneficiaryMode.value = 'nuevo';
    beneficiarySearch.value = '';
    beneficiaryOptions.value = [];
    beneficiarySearched.value = false;
    Object.keys(newBeneficiary).forEach(key => { newBeneficiary[key] = key === 'tipo' ? 'persona' : ''; });
}
const beneficiaryOptions = ref([]);
const beneficiarySearched = ref(false);
const titleTypeLabels = new Map([
    ['mayor de 5 has', 'Mayores a 5 ha'],
    ['menor de 5 has', 'Menores a 5 ha'],
    ['gratuito', 'Gratuitos'],
]);
const titleTypes = ref(props.preview
    ? Array.from(titleTypeLabels, ([id, nombre]) => ({ id, nombre }))
    : []);
const municipios = ref(props.preview ? demo.map(item => ({ id: item.municipio.nombre, nombre: item.municipio.nombre })) : []);
const rows = ref(props.preview ? demo : []);
const metrics = ref(props.preview ? { movimientos: { entradas: 12 }, titulos: { en_existencia: 24, en_ip: 7, entregado: 8, pagado_no_entregado: 4 }, deuda: { total: 128400 } } : {});
const record = ref(null);
const period = new Intl.DateTimeFormat('es-HN', { month: 'long', year: 'numeric', timeZone: 'America/Tegucigalpa' }).format(new Date());
const [year, month] = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', timeZone: 'America/Tegucigalpa' }).format(new Date()).split('-');
const periodStart = year + '-' + month + '-01';
const periodEnd = year + '-' + month + '-' + new Date(Date.UTC(Number(year), Number(month), 0)).getUTCDate();
const newMetrics = ref(props.preview ? { registrados: 12, confirmadas: 10, pendientes: 2 } : {});
const newMunicipality = ref('');
const receipt = ref(null);
const diary = reactive({ desde: '', hasta: '', buscar: '' });
const dayTotals = ref(null);
const resumenReferenciaExcel = ref([]);
const vistaIp = ref('envios');
const vistasIp = {
    envios: { label: 'Envío al IP', campos: [['municipio', 'Municipio'], ['referencia', 'Referencia'],
        ['responsable', 'Responsable'], ['fecha_envio', 'Fecha de envío'], ['dias_en_ip', 'Días en el IP']] },
    titulo: { label: 'Datos del título', campos: [['numero', 'N.º'], ['identidad', 'Identidad'], ['municipio', 'Municipio'],
        ['aldea', 'Aldea'], ['ubicacion_fisica', 'Ubicación física'], ['area_has', 'Área (ha)'],
        ['fecha_incoado', 'Incoación'], ['fecha_emision', 'Emisión'], ['tipo_excel', 'Tipo en Excel'],
        ['tipo', 'Tipo de beneficiario'], ['observaciones', 'Observaciones']] },
    valores: { label: 'Valores y mora', campos: [['tierra', 'Valor tierra'], ['gastos', 'Gastos adm.'],
        ['total', 'Total'], ['corte_excel', 'Corte Excel'], ['dias_mora', 'Días'], ['anios_mora', 'Años'],
        ['cuota', 'Valor cuota'], ['mora', 'Mora'], ['saldo', 'Saldo en mora']] },
    registros: { label: 'Registros', campos: [['reg_prop_numero', 'N.º propiedad'], ['reg_prop_tomo', 'Tomo'],
        ['reg_prop_fecha', 'Fecha propiedad'], ['ina_numero', 'N.º INA'], ['ina_lista', 'Lista INA'],
        ['ina_rollo', 'Rollo INA'], ['ina_fecha', 'Fecha INA']] },
};
const columns = computed(() => ({
    empresas: [['beneficiario','Beneficiario'], ['expediente','Expediente'], ['municipio','Municipio'], ['aldea','Aldea'],
        ['original','Valor original'], ['cuotas','Cuotas'], ['area','Área (ha)'], ['emision','Fecha del título'],
        ['tierra','Valor tierra'], ['gastos','Gastos adm.'], ['saldo','Saldo actual'], ['pagado','Valor pagado'],
        ['corte','Al'], ['dias','Días'], ['anios','Años'], ['cuota','Valor cuota'], ['mora','Mora']],
    aldia: [['nombre','Empresa'], ['expediente','Expediente'], ['rtn','RTN'], ['telefono','Teléfono'],
        ['ordenes','Órdenes'], ['pagos_excel','Historial'], ['saldo','Saldo registrado']],
    diario: [['numero_recibo','Recibo'], ['fecha','Fecha'], ['beneficiario','Beneficiario'], ['expediente','Expediente'], ['banco','Banco'], ['total','Total'], ['estado_cobro','Estado']],
    tegus: [['expediente', 'Expediente'], ['beneficiario', 'Beneficiario'], ...vistasIp[vistaIp.value].campos],
    movimientos: [['fecha','Fecha'], ['expediente','Expediente'], ['tipo','Movimiento'], ['lugar','Procedencia o destino'], ['responsable','Responsable']],
})[page.value] || []);
const actionPanel = ref('');
const supplemental = ref([]);
const operation = reactive({});
const credit = computed(() => operation.forma_pago === 'credito');
const detailsAction = computed(() => ({movimientos: 'Movimientos del expediente', ip: 'Envíos al IP', abono: 'Registrar abono', orden: 'Crear orden de ingreso', municipio: 'Nuevo municipio', entrega: 'Confirmar entrega del título', cartera: 'Editar expediente de empresa'})[actionPanel.value]);
const order = ref(null);
const payments = ref([]);
const paymentConcepts = [
    ['valor_tierra', 'Valor de la tierra'],
    ['gastos_admon', 'Gastos administrativos'],
    ['otros_ingresos', 'Otros ingresos'],
];
const pager = ref(null);
const matches = computed(() => {
    if (!props.preview || !['panel', 'nuevos'].includes(page.value)) return rows.value;
    return rows.value.filter(item => item.expediente.toLowerCase().includes(filters.expediente.toLowerCase())
        && item.beneficiario.nombre.toLowerCase().includes(filters.beneficiario.toLowerCase())
        && (!filters.municipio_id || item.municipio.nombre === filters.municipio_id)
        && (!filters.estado || item.estado === filters.estado));
});
const titleView = computed(() => ['panel', 'nuevos'].includes(page.value));
const camposExpedienteEmpresa = [
    ['Datos del título', [
        ['expediente', 'Expediente', 'text', null, null, 50],
        ['municipio_id', 'Municipio', 'municipio'], ['tipo_titulo_id', 'Tipo de título', 'tipo'],
        ['aldea', 'Aldea', 'text', null, null, 150], ['area_has', 'Área (ha)', 'number', 0, 'any'],
        ['fecha_incoado', 'Fecha de incoación', 'date'], ['fecha_emision', 'Fecha del título', 'date'],
        ['ubicacion_fisica', 'Ubicación física', 'text', null, null, 150], ['observaciones', 'Observaciones', 'text'],
    ]],
    ['Valores del título', [
        ['valor_tierra', 'Valor de la tierra (L)', 'number', 0, 0.01],
        ['gastos_admon', 'Gastos administrativos (L)', 'number', 0, 0.01],
    ]],
    ['Registro de la Propiedad', [
        ['reg_prop_numero', 'Número', 'text', null, null, 50], ['reg_prop_tomo', 'Tomo', 'text', null, null, 50],
        ['reg_prop_fecha', 'Fecha', 'date'],
    ]],
    ['Registro INA', [
        ['ina_numero', 'Número', 'text', null, null, 50], ['ina_lista', 'Lista', 'text', null, null, 50],
        ['ina_rollo', 'Rollo', 'text', null, null, 50], ['ina_fecha', 'Fecha de registro', 'date'],
    ]],
];

function valoresExpedienteEmpresa(titulo) {
    const valores = {
        ...titulo,
        municipio_id: titulo.municipio?.id,
        tipo_titulo_id: titulo.tipo_titulo?.id,
    };
    for (const [prefijo, registro] of [['reg_prop', titulo.registro_propiedad], ['ina', titulo.registro_ina]]) {
        for (const [campo, valor] of Object.entries(registro ?? {})) valores[prefijo + '_' + campo] = valor;
    }
    return Object.fromEntries(camposExpedienteEmpresa.flatMap(([, campos]) =>
        campos.map(([campo]) => [campo, valores[campo] ?? ''])));
}

function valoresCarteraEmpresa(titulo) {
    return Object.fromEntries(Object.keys(camposEacp).map(campo => [campo, titulo.cartera_empresa_excel?.[campo] ?? '']));
}

const detailFields = computed(() => record.value ? [
    ['1. Identificación', [['N.º del título', record.value.numero ?? 'Sin registrar'], ['Beneficiario', record.value.beneficiario?.nombre], ['Expediente', record.value.expediente], ['Identidad', record.value.beneficiario?.identidad]]],
    ['2. Ubicación y área', [['Municipio', record.value.municipio?.nombre], ['Ubicación / aldea', record.value.aldea], ['Área (ha)', record.value.area_has]]],
    ['3. Fechas del título', [['Fecha de incoación', record.value.fecha_incoado], ['Fecha de emisión', record.value.fecha_emision]]],
    ['4. Valores', [['Valor tierra', money(record.value.valor_tierra)], ['Gastos administrativos', money(record.value.gastos_admon)], ['Total', money(record.value.total)]]],
    ['5. Cálculo de la mora', [['Fecha de corte', record.value.mora?.fecha_corte], ['Días', record.value.mora?.dias], ['Años', record.value.mora?.anios], ['Valor de cuota', money(order.value?.valor_cuota)], ['Mora', money(record.value.mora?.mora)]]],
    ['6. Registro de la Propiedad', [['Número', record.value.registro_propiedad?.numero], ['Tomo', record.value.registro_propiedad?.tomo], ['Fecha', record.value.registro_propiedad?.fecha]]],
    ['7. Registro INA', [['Número', record.value.registro_ina?.numero], ['Lista', record.value.registro_ina?.lista], ['Rollo', record.value.registro_ina?.rollo], ['Fecha', record.value.registro_ina?.fecha]]],
    ['8. Tipo y observaciones', [['Tipo', record.value.tipo_titulo?.nombre], ['Ubicación física', record.value.ubicacion_fisica], ['Observaciones', record.value.observaciones]]],
    ...(record.value.beneficiario?.tipo === 'empresa_campesina' ? [['9. Cartera de la empresa campesina',
        Object.entries(camposEacp).map(([campo, [etiqueta, tipo]]) => {
            const valor = record.value.cartera_empresa_excel?.[campo];
            return [etiqueta, tipo === 'monto' && valor != null ? money(valor) : valor];
        }),
    ]] : []),
] : []);

async function api(path, options = {}) {
    const headers = { Accept: 'application/json', ...options.headers };
    if (token.value) headers.Authorization = 'Bearer ' + token.value;
    if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
    const consulta = props.consultaRegional;
    if (consulta) headers['X-Regional-Id'] = String(consulta.id);
    const base = consulta ? '/api/v1/administracion/consulta/' : '/api/v1/';
    const response = await fetch(base + path, { ...options, headers, credentials: consulta ? 'same-origin' : 'omit' });
    if (!response.ok) {
        const problem = await response.json().catch(() => ({}));
        const message = Object.values(problem.errors || {}).flat().join(' ') || problem.message || 'No se pudo completar la solicitud.';
        if (response.status === 401 && token.value) {
            clearSession();
            throw new Error('La sesión venció. Iniciá sesión de nuevo.');
        }
        throw new Error(message);
    }
    return options.blob ? response.blob() : response.json();
}

function clearSession() {
    clearTimeout(expirationTimer);
    token.value = '';
    sessionStorage.removeItem(sessionKey);
    session.value = null;
    Object.keys(cambioPassword).forEach(key => { cambioPassword[key] = ''; });
    login.password = '';
    showLogin();
}

function expireSession() {
    if (!token.value) return;
    clearSession();
    error.value = 'La sesión venció. Iniciá sesión de nuevo.';
}

function scheduleExpiration(expiresAt) {
    clearTimeout(expirationTimer);
    lastRenewal = Date.now();
    expirationTimer = setTimeout(expireSession, Math.max(0, Date.parse(expiresAt) - lastRenewal));
}

async function renewOnActivity() {
    const currentToken = token.value;
    if (!currentToken || renewing || Date.now() - lastRenewal < 60_000) return;
    renewing = true;
    lastRenewal = Date.now();
    try {
        const { data } = await api('auth/renovar', { method: 'POST' });
        if (token.value === currentToken) scheduleExpiration(data.expira_en);
    } catch (problem) {
        if (!token.value) error.value = problem.message;
    } finally {
        renewing = false;
    }
}

function renewOnRestore(event) {
    if (event.persisted) renewOnActivity();
}

async function signOut() {
    await run(async () => {
        try {
            await api('auth/logout', { method: 'POST' });
        } finally {
            clearSession();
            page.value = 'panel';
            returnAfterLogin = sectionPaths.panel;
            login.password = '';
        }
    });
}

async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try { await action(); }
    catch (problem) { error.value = problem.message; }
    finally { busy.value = false; }
}
async function authenticate() {
    await run(async () => {
        const { data } = await api('auth/login', { method: 'POST', body: JSON.stringify(login) });
        token.value = data.token;
        sessionStorage.setItem(sessionKey, data.token);
        session.value = data.usuario;
        login.password = '';
        scheduleExpiration(data.expira_en);
    });
    await restoreLocation();
}
async function cambiarPasswordInicial() {
    await run(async () => {
        await api('auth/password', { method: 'PUT', body: JSON.stringify(cambioPassword) });
        session.value.debe_cambiar_password = false;
        Object.keys(cambioPassword).forEach(key => { cambioPassword[key] = ''; });
    });
    if (session.value && !session.value.debe_cambiar_password) await restoreLocation();
}

const resumenAnio = ref(Number(new Intl.DateTimeFormat('en', { year: 'numeric', timeZone: 'America/Tegucigalpa' }).format(new Date())));
const resumenMostrado = ref(resumenAnio.value);
const resumenMes = ref(0);
const resumenMesMostrado = ref(0);
const mesesResumen = Array.from({ length: 12 }, (_, indice) =>
    new Intl.DateTimeFormat('es-HN', { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2020, indice, 1))),
);

async function load(number = 1) {
    if (page.value === 'resumen') {
        rows.value = [];
        resumenMostrado.value = resumenAnio.value;
        resumenMesMostrado.value = resumenMes.value;
        if (props.preview) {
            rows.value = [
                { beneficiario: 'persona', tipo: 'entrada', mes: '01', cantidad: 2, hectareas: 5.5, tierra: 20000, gastos: 400 },
                { beneficiario: 'persona', tipo: 'entrega', mes: '02', cantidad: 1, hectareas: 2, tierra: 7500, gastos: 200 },
                { beneficiario: 'empresa_campesina', tipo: 'entrada', mes: '03', cantidad: 1, hectareas: 12, tierra: 35000, gastos: 700 },
            ];
        } else {
            const { data } = await api('inventario/resumen-mensual?anio=' + resumenAnio.value, session.value.regional_id
                ? { headers: { 'X-Regional-Id': String(session.value.regional_id) } } : {});
            rows.value = data.grupos;
            resumenReferenciaExcel.value = data.referencia_excel ?? [];
            resumenMostrado.value = data.anio;
        }
        return;
    }
    if (props.preview) {
        if (page.value === 'empresas') {
            rows.value = [{ id: 146, beneficiario: 'Cooperativa El Pital', expediente: 'INA-2026-0146', municipio: 'La Ceiba', aldea: 'El Pital', original: 12000, cuotas: 4, area: 2.5, tierra: 11000, gastos: 1000, saldo: 9000, pagado: 3000, cuota: 3000, mora: 0 }];
            return;
        }
        if (page.value === 'balance') {
            rows.value = [
                { municipio: 'Arizona', tramo: 'hasta_cinco', categoria: 'gratuitos', cantidad: 1, hectareas: 0.81, tierra: 0, gastos: 350 },
                { municipio: 'La Ceiba', tramo: 'hasta_cinco', categoria: 'otros', cantidad: 2, hectareas: 4.5, tierra: 12000, gastos: 900 },
                { municipio: 'Tela', tramo: 'mayores', categoria: 'otros', cantidad: 1, hectareas: 12.35, tierra: 38000, gastos: 2250 },
            ];
            return;
        }
        rows.value = page.value === 'municipios' ? municipios.value : ['panel', 'nuevos', 'tegus'].includes(page.value) ? demo : [];
        return;
    }
    const query = new URLSearchParams({ page: number });
    if (page.value === 'nuevos') {
        query.set('ingreso_desde', periodStart);
        query.set('ingreso_hasta', periodEnd);
    }
    Object.entries(page.value === 'panel' ? filters : {}).filter(([, value]) => value).forEach(([key, value]) => query.set(key, value));
    if (page.value === 'diario') Object.entries(diary).filter(([, value]) => value).forEach(([key, value]) => query.set(key, value));
    const path = {
        panel: 'titulos?' + query, nuevos: 'titulos?' + query, empresas: 'cartera-empresas?page=' + number,
        diario: 'libro-diario?' + query, movimientos: 'inventario/movimientos?page=' + number,
        municipios: 'municipios', tegus: 'ip/titulos?page=' + number, aldia: 'empresas-al-dia?page=' + number, balance: 'balance',
    }[page.value];
    if (!path) return;
    const regionalId = page.value === 'balance' ? session.value?.regional_id : null;
    const result = await api(path, regionalId ? { headers: { 'X-Regional-Id': String(regionalId) } } : {});
    rows.value = Array.isArray(result.data) ? result.data : [];
    pager.value = result.meta || null;
    if (page.value === 'diario') dayTotals.value = result.totales || null;
    if (page.value === 'nuevos') newMetrics.value = result.ingresos || {};
    if (page.value === 'panel') {
        const [catalog, summary] = await Promise.all([api('municipios'), api('panel')]);
        municipios.value = catalog.data;
        metrics.value = summary.data;
    }
}
async function choose(view, updateUrl = true) {
    if (busy.value) return;
    if (updateUrl) updateLocation(sectionPaths[view]);
    page.value = view;
    if (view !== 'tegus') tramiteIp.value = null;
    if (view !== 'registrar') {
        registroEmpresa.value = false;
        registroTegus.value = false;
        Object.keys(datosEmpresa).forEach(campo => delete datosEmpresa[campo]);
    }
    receipt.value = null;
    actionPanel.value = '';
    rows.value = [];
    pager.value = null;
    if (view === 'importar') {
        importFile.value = null;
        importReview.value = null;
        importMessage.value = '';
        error.value = '';
        return;
    }
    if (view === 'registrar') {
        if (!props.preview) await run(async () => {
            const [catalog, types] = await Promise.all([api('municipios'), api('tipos-titulo')]);
            municipios.value = catalog.data;
            titleTypes.value = Array.from(titleTypeLabels, ([name, label]) => {
                const type = types.data.find(option => option.nombre.trim().toLowerCase() === name);
                return type && { id: type.id, nombre: label };
            }).filter(Boolean);
        });
        return;
    }
    await run(load);
}

function selectImportFile(event) {
    importFile.value = event.target.files[0] || null;
    importReview.value = null;
    importMessage.value = '';
    error.value = '';
}

function importRequest(step, body) {
    return api('importaciones/inventario/' + step, {
        method: 'POST',
        headers: { 'X-Regional-Id': String(session.value.regional_id) },
        body,
    });
}

async function reviewImport() {
    if (!importFile.value || previewDisabled()) return;
    await run(async () => {
        importReview.value = null;
        importMessage.value = '';
        const body = new FormData();
        body.append('archivo', importFile.value);
        body.append('modo_prueba', '1');
        const result = await importRequest('previsualizar', body);
        importReview.value = result.data;
        importMessage.value = result.message;
    });
}

function previewDisabled() {
    return props.preview || !canImport.value;
}

async function confirmImport() {
    const token = importReview.value?.token;
    if (!token || previewDisabled()) return;
    await run(async () => {
        const result = await importRequest('confirmar', JSON.stringify({ token }));
        importReview.value = null;
        importMessage.value = result.message;
    });
}
async function searchBeneficiaries() {
    await run(async () => {
        const term = beneficiarySearch.value.trim();
        titleForm.beneficiario_id = '';
        beneficiaryOptions.value = [];
        beneficiarySearched.value = false;
        if (!term) return;

        const results = props.preview
            ? demo.filter(item => item.beneficiario.nombre.toLowerCase().includes(term.toLowerCase()))
                .map(item => ({ id: item.id, nombre: item.beneficiario.nombre }))
            : (await api('beneficiarios?buscar=' + encodeURIComponent(term))).data;

        if (beneficiarySearch.value.trim() !== term) return;
        beneficiaryOptions.value = results;
        beneficiarySearched.value = true;
        if (beneficiaryOptions.value.length === 1) titleForm.beneficiario_id = beneficiaryOptions.value[0].id;
    });
}
const tramiteIp = ref(null);
const opcionesIp = ref([]);
const formularioIp = reactive({ expediente: '', titulo: '', fecha: '', referencia: '', responsable: '', ubicacion: '', observaciones: '' });
const avisoIp = ref('');
function abrirTramiteIp(tipo, titulo = null) {
    avisoIp.value = '';
    opcionesIp.value = [];
    Object.assign(formularioIp, { expediente: '', titulo: titulo?.titulo_id ?? '', fecha: '', referencia: '',
        responsable: session.value?.nombre ?? '', ubicacion: '', observaciones: '' });
    tramiteIp.value = { tipo, titulo };
}
async function buscarIp() {
    await run(async () => {
        const filtros = new URLSearchParams({ expediente: formularioIp.expediente.trim() });
        const { data } = await api('titulos?' + filtros);
        opcionesIp.value = data.filter(titulo => ['en_existencia', 'pagado_no_entregado'].includes(titulo.estado));
        formularioIp.titulo = opcionesIp.value.length === 1 ? opcionesIp.value[0].id : '';
        avisoIp.value = opcionesIp.value.length ? '' : 'No se encontraron expedientes disponibles para enviar.';
    });
}
async function guardarTramiteIp() {
    await run(async () => {
        const envio = tramiteIp.value.tipo === 'envio';
        const { fecha, referencia, responsable, ubicacion, observaciones, titulo } = formularioIp;
        const datos = { fecha, observaciones, titulos: [Number(titulo)], ...(envio ? { referencia, responsable } : { ubicacion }) };
        const { message } = await api(envio ? 'ip/envios' : 'ip/retornos', { method: 'POST', body: JSON.stringify(datos) });
        tramiteIp.value = null;
        avisoIp.value = message;
        await load();
    });
}

async function registrarTituloEnTegus() {
    Object.keys(titleForm).forEach(key => { titleForm[key] = ''; });
    resetBeneficiary();
    Object.assign(envioNuevo, { fecha: '', referencia: '', responsable: session.value?.nombre ?? '' });
    registroTegus.value = true;
    await choose('registrar');
}

async function registerCompany() {
    resetBeneficiary();
    titleForm.beneficiario_id = '';
    newBeneficiary.tipo = 'empresa_campesina';
    registroEmpresa.value = true;
    await choose('registrar');
}

async function saveTitle() {
    if (props.preview) return;
    let saved = false;
    const destino = registroTegus.value ? 'tegus' : 'panel';
    await run(async () => {
        if (!titleForm.expediente.trim() || !titleForm.aldea.trim()) {
            throw new Error('Ingresá el expediente y la aldea.');
        }
        if (titleForm.fecha_incoado && titleForm.fecha_emision && titleForm.fecha_emision < titleForm.fecha_incoado) {
            throw new Error('La fecha de emisión debe ser igual o posterior a la fecha de incoación.');
        }
        if (beneficiaryMode.value === 'nuevo') {
            const body = Object.fromEntries(Object.entries(newBeneficiary).filter(([, value]) => value !== ''));
            const { data } = await api('beneficiarios', { method: 'POST', body: JSON.stringify(body) });
            beneficiaryOptions.value = [data];
            titleForm.beneficiario_id = data.id;
            beneficiaryMode.value = 'existente';
        }
        const payload = Object.fromEntries(Object.entries(titleForm).filter(([, value]) => value !== ''));
        if (registroEmpresa.value || newBeneficiary.tipo === 'empresa_campesina') {
            const cartera = Object.fromEntries(Object.entries(datosEmpresa).filter(([, valor]) => valor !== '' && valor != null));
            if (Object.keys(cartera).length) payload.cartera_empresa_excel = cartera;
        }
        if (registroTegus.value) payload.envio_ip = { ...envioNuevo };
        await api('titulos', { method: 'POST', body: JSON.stringify(payload) });
        Object.keys(titleForm).forEach(key => { titleForm[key] = ''; });
        resetBeneficiary();
        registroEmpresa.value = false;
        Object.keys(datosEmpresa).forEach(campo => delete datosEmpresa[campo]);
        saved = true;
    });
    if (saved) await choose(destino);
}
async function openRecord(item, updateUrl = true) {
    await run(async () => {
        const entering = page.value !== 'expediente';
        if (updateUrl) updateLocation('/expedientes/' + item.id);
        page.value = 'expediente';
        actionPanel.value = '';
        order.value = null;
        payments.value = [];
        if (entering) {
            record.value = null;
            await nextTick();
            document.getElementById('inventario-titulo')?.focus({ preventScroll: true });
            document.getElementById('inventario-titulo')?.scrollIntoView({ block: 'nearest' });
        }
        if (props.preview) {
            record.value = { ...(demo.find(title => title.id === item.id) ?? item), total: item.id === 148 ? 1200 : null };
            order.value = item.id === 148 ? { id: 182, numero: 'OI-00182', saldo: 800 } : null;
        }
        else {
            const { data } = await api('titulos/' + item.id);
            record.value = data;
            const response = await api('ordenes-ingreso?titulo_id=' + item.id);
            order.value = response.data.find(value => value.estado !== 'anulada' && (value.titulo?.id === item.id || value.titulo_id === item.id)) || null;
            if (order.value) {
                const [abonos, mora] = await Promise.all([
                    api('ordenes-ingreso/' + order.value.id + '/abonos'),
                    api('mora?orden_id=' + order.value.id),
                ]);
                payments.value = abonos.data.abonos;
                if (mora.data.filas.length) record.value.mora = { ...mora.data.filas[0], fecha_corte: mora.data.fecha_corte };
            } else payments.value = [];
        }
    });
}
async function openCompanyRecord(item) {
    await openRecord(item);
    if (record.value?.id === item.id && !props.consultaRegional && !props.preview
        && record.value.beneficiario?.tipo === 'empresa_campesina'
        && !['entregado', 'anulado'].includes(record.value.estado)) {
        await showAction('cartera');
    }
}

async function showAction(action) {
    actionPanel.value = action;
    supplemental.value = [];
    Object.keys(operation).forEach(key => { delete operation[key]; });
    if (action === 'entrega') {
        operation.fecha = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Tegucigalpa' }).format(new Date());
        operation.destino = record.value.beneficiario?.nombre ?? '';
    }
    if (action === 'cartera') {
        Object.assign(operation, valoresExpedienteEmpresa(record.value));
        operation.cartera_empresa_excel = valoresCarteraEmpresa(record.value);
        if (!municipios.value.length || !titleTypes.value.length) {
            await run(async () => {
                const [catalogo, tipos] = await Promise.all([api('municipios'), api('tipos-titulo')]);
                municipios.value = catalogo.data;
                titleTypes.value = tipos.data;
            });
        }
    }
    if (action === 'orden') {
        operation.forma_pago = 'contado';
        operation.fecha = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Tegucigalpa' }).format(new Date());
        operation.valor_tierra = record.value.valor_tierra ?? '';
        operation.gastos_admon = record.value.gastos_admon ?? '';
        operation.otros_ingresos = 0;
    }
    if (action === 'abono') {
        operation.banco_opcion = 'BANADESA';
        operation.fecha = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Tegucigalpa' }).format(new Date());
        for (const [key] of paymentConcepts) {
            if (order.value[key] == null) continue;
            const centavos = amount => Math.round(Number(amount ?? 0) * 100);
            const abonado = payments.value.reduce((total, pago) =>
                total + (pago.estado === 'activo' ? centavos(pago[key]) : 0), 0);
            operation[key] = (Math.max(0, centavos(order.value[key]) - abonado) / 100).toFixed(2);
        }
    }
    if (props.preview || !['movimientos', 'ip'].includes(action)) return;
    await run(async () => {
        const path = action === 'movimientos'
            ? 'inventario/movimientos?expediente=' + encodeURIComponent(record.value.expediente)
            : 'titulos/' + record.value.id + '/historial-ip';
        const { data } = await api(path);
        supplemental.value = Array.isArray(data) ? data : (data?.envios || []);
    });
}
async function saveAction() {
    if (props.preview) return;
    const action = actionPanel.value;
    let refresh = false;
    await run(async () => {
        if (action === 'municipio') {
            await api('catalogos/municipios', { method: 'POST', body: JSON.stringify({ nombre: newMunicipality.value }) });
            const catalog = await api('municipios');
            rows.value = catalog.data;
            municipios.value = catalog.data;
            newMunicipality.value = '';
            actionPanel.value = '';
            return;
        }
        if (action === 'entrega') {
            await api('inventario/entregas-pagadas', {
                method: 'POST',
                body: JSON.stringify({ ...operation, titulos: [record.value.id] }),
            });
            refresh = true;
            return;
        }
        if (action === 'cartera') {
            const { cartera_empresa_excel: cartera, ...campos } = operation;
            const cambios = (actual, original) => Object.fromEntries(
                Object.entries(actual).filter(([campo, valor]) => String(valor) !== String(original[campo])),
            );
            const datos = cambios(campos, valoresExpedienteEmpresa(record.value));
            const datosCartera = cambios(cartera, valoresCarteraEmpresa(record.value));
            if (Object.keys(datosCartera).length) datos.cartera_empresa_excel = datosCartera;
            if (Object.keys(datos).length) {
                await api('titulos/' + record.value.id, { method: 'PATCH', body: JSON.stringify(datos) });
            }
            refresh = true;
            return;
        }
        const { banco_opcion, otro_banco, ...datos } = operation;
        const path = action === 'abono' ? 'ordenes-ingreso/' + order.value.id + '/abonos' : 'ordenes-ingreso';
        if (action === 'abono') datos.banco = banco_opcion === 'Otro banco' ? otro_banco : banco_opcion;
        if (action === 'orden') datos.titulo_id = record.value.id;
        let boleta;
        if (action === 'abono' && banco_opcion === 'BANADESA') {
            const montos = new URLSearchParams(paymentConcepts.map(([key]) => [key, datos[key] || '0']));
            boleta = await fetchBill(order.value.id, '?' + montos);
        }
        await api(path, { method: 'POST', body: JSON.stringify(datos) });
        refresh = true;
        if (boleta) saveBillFile(boleta, order.value.numero);
    });
    if (refresh) await openRecord(record.value);
}
function fetchBill(orderId, query = '') {
    return api('ordenes-ingreso/' + orderId + '/boleta-pdf' + query, { headers: { Accept: 'application/pdf' }, blob: true });
}
function saveBillFile(blob, orderNumber) {
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = 'Boleta-BANADESA-' + orderNumber + '.pdf';
    anchor.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
const reportesExcel = {
    existencias: 'Existencias', ordenes: 'Órdenes de ingreso', abonos: 'Abonos',
    'deuda-municipio': 'Deuda por municipio', 'deuda-tipo': 'Deuda por tipo', 'mora-antiguedad': 'Mora por antigüedad',
};
const reporteExcel = ref('');

async function descargarInventario(reporte = '') {
    await run(async () => {
        const path = reporte ? 'reportes/' + reporte + '/excel' : 'inventario/excel';
        const blob = await api(path, { blob: true, headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = reporte ? 'reporte-' + reporte + '.xlsx' : 'INA-inventario-regional.xlsx';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
}
async function downloadBill() {
    await run(async () => {
        const { id, numero } = order.value;
        saveBillFile(await fetchBill(id), numero);
    });
}
onMounted(async () => {
    if (props.consultaRegional) { await choose(props.consultaSeccion || 'panel', false); return; }

    window.addEventListener('popstate', restoreLocation);
    window.addEventListener('pageshow', renewOnRestore);
    for (const event of activityEvents) window.addEventListener(event, renewOnActivity, { capture: true, passive: true });
    if (!props.preview) {
        token.value = sessionStorage.getItem(sessionKey) ?? '';
        try {
            if (token.value) {
                const { data: usuario } = await api('auth/me');
                const { data } = await api('auth/renovar', { method: 'POST' });
                session.value = usuario;
                scheduleExpiration(data.expira_en);
            }
        } catch (problem) {
            clearSession();
            error.value = problem.message;
        } finally {
            restoringSession.value = false;
        }
    }
    restoreLocation();
});
onUnmounted(() => {
    clearTimeout(expirationTimer);
    window.removeEventListener('popstate', restoreLocation);
    window.removeEventListener('pageshow', renewOnRestore);
    for (const event of activityEvents) window.removeEventListener(event, renewOnActivity, true);
});
watch(busy, loading => {
    if (!loading && pendingHistory) restoreLocation();
});
</script>

<template>
    <main v-if="restoringSession" role="status">Cargando sesión…</main>
    <main v-else-if="!session" class="sign-in">
        <div class="access-layout">
            <section class="access-intro" aria-labelledby="access-title">
                <p class="access-institution">Instituto Nacional Agrario · Honduras</p>
                <h1 id="access-title">Inventario de títulos agrarios</h1>
                <p>Gestión de expedientes de titulación de tierras y seguimiento de la cartera por oficina regional.</p>
            </section>
            <form class="access-form" @submit.prevent="authenticate">
                <img class="access-emblem" :src="'/img/emblema-ina-acceso-1080.png'" alt="Emblema del INA" width="108" height="108">
                <h2>Acceso del personal</h2>
                <p>Ingresá con tu cuenta institucional.</p>
                <label>Correo electrónico<input v-model="login.email" type="email" autocomplete="username" required></label>
                <div class="access-password">
                    <label for="ina-password">Contraseña</label>
                    <div>
                        <input id="ina-password" v-model="login.password" :type="passwordVisible ? 'text' : 'password'" autocomplete="current-password" required>
                        <button type="button" aria-controls="ina-password" @click="passwordVisible = !passwordVisible">{{ passwordVisible ? 'Ocultar' : 'Mostrar' }}</button>
                    </div>
                </div>
                <button class="primary" :disabled="busy">{{ busy ? 'Ingresando…' : 'Iniciar sesión' }}</button>
                <p v-if="error" role="alert" class="error">{{ error }}</p>
                <a class="access-admin" href="/admin">Acceso administrativo</a>
            </form>
        </div>
    </main>
    <main v-else-if="session.debe_cambiar_password" class="sign-in">
        <form class="access-form" @submit.prevent="cambiarPasswordInicial">
            <h2>Cambiá tu contraseña</h2>
            <p>Elegí una contraseña nueva para entrar al panel.</p>
            <label>Contraseña temporal<input v-model="cambioPassword.password_actual" type="password" autocomplete="current-password" required></label>
            <label>Contraseña nueva<input v-model="cambioPassword.password" type="password" autocomplete="new-password" :minlength="session.rol === 'administrador_general' ? 6 : 4" required></label>
            <label>Confirmá la contraseña nueva<input v-model="cambioPassword.password_confirmation" type="password" autocomplete="new-password" :minlength="session.rol === 'administrador_general' ? 6 : 4" required></label>
            <button class="primary" :disabled="busy">Cambiar contraseña</button>
            <button type="button" class="link" :disabled="busy" @click="signOut">Cerrar sesión</button>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </form>
    </main>
    <div v-else :class="consultaRegional ? 'consulta-ina' : 'shell'">
        <aside v-if="!consultaRegional">
            <div class="sidebar-brand">
                <img class="sidebar-emblem" :src="'/img/emblema-ina-acceso-1080.png'" alt="" width="60" height="60">
                <strong class="brand-name">Gestión Agraria</strong>
                <span class="sidebar-regional">{{ regionalLabel }}</span>
            </div>
            <nav aria-label="Navegación">
                <button v-for="[key, label] in navigation" :key="key" :aria-current="page === key ? 'page' : undefined" @click="choose(key)">{{ label }}</button>
            </nav>
            <div class="sidebar-footer">
                <div class="sidebar-account">
                    <span class="sidebar-initials" aria-hidden="true">{{ initials }}</span>
                    <div class="sidebar-account-data">
                        <strong>{{ session.nombre }}</strong>
                        <span v-if="session.email">{{ session.email }}</span>
                        <span>{{ regionalLabel }}</span>
                    </div>
                </div>
                <div class="sidebar-actions">
                    <small v-if="preview">Vista previa · Datos ficticios</small>
                    <button v-else :disabled="busy" @click="signOut">Cerrar sesión</button>
                </div>
            </div>
        </aside>
        <main class="content">
            <header :class="{ 'encabezado-resumen': page === 'resumen' }">
                <div><small v-if="!consultaRegional">GESTIÓN DE TÍTULOS AGRARIOS</small>
                    <h1 id="inventario-titulo" tabindex="-1">{{ page === 'expediente' && record ? 'Expediente ' + record.expediente : sections[page] }}</h1>
                    <p v-if="page === 'panel' && !consultaRegional">Operación regional de títulos y cartera agraria</p>
                    <p v-else-if="page === 'nuevos'">Ingresos registrados en {{ period }}</p>
                    <p v-else-if="page === 'municipios'">Catálogo de municipios para el registro de títulos.</p>
                    <p v-else-if="page === 'expediente' && record">{{ [record.beneficiario?.nombre, record.municipio?.nombre, status(record.estado)].filter(Boolean).join(' · ') }}</p>
                </div>
                <div v-if="['panel', 'nuevos'].includes(page)" class="expediente-actions">
                    <form v-if="consultaRegional && page === 'panel'" class="consulta-reportes" @submit.prevent="descargarInventario(reporteExcel)">
                <label>Reportes de la regional
                    <select v-model="reporteExcel" :disabled="busy">
                        <option value="">Seleccioná un reporte</option>
                        <option v-for="(label, key) in reportesExcel" :key="key" :value="key">{{ label }}</option>
                    </select>
                </label>
                <button class="primary" :disabled="busy || !reporteExcel">Descargar reporte</button>
            </form>
                    <button v-if="page === 'panel' && !consultaRegional && (canImport || preview)" class="link" :disabled="busy" @click="choose('importar')">Importar Excel</button>
                    <button v-if="page === 'panel' && !preview" type="button" class="primary" :disabled="busy" @click="descargarInventario()">Descargar Excel</button>
                    <button v-if="!consultaRegional" class="primary" :disabled="busy" @click="choose('registrar')">Registrar título</button>
                </div>
                <div v-if="!consultaRegional && !preview && page === 'tegus'" class="ip-actions">
                    <button type="button" class="link ip-secondary" :disabled="busy" @click="abrirTramiteIp('envio')">Enviar expediente existente</button>
                    <button type="button" class="primary" :disabled="busy" @click="registrarTituloEnTegus">Registrar título en Tegucigalpa</button>
                </div>
                <button v-if="!consultaRegional && page === 'empresas'" type="button" class="primary" :disabled="busy" @click="registerCompany">Registrar empresa</button>
                <button v-if="page === 'municipios' && (preview || session.rol === 'administrador_general')" class="primary" :disabled="busy" @click="showAction('municipio')">Nuevo municipio</button>
                <form v-if="page === 'resumen'" class="filtros-resumen" aria-label="Período del resumen" @submit.prevent="run(load)">
                    <label>Mes
                        <select v-model.number="resumenMes" :disabled="busy">
                            <option :value="0">Todos los meses</option>
                            <option v-for="(mes, indice) in mesesResumen" :key="mes" :value="indice + 1">{{ mes.charAt(0).toUpperCase() + mes.slice(1) }}</option>
                        </select>
                    </label>
                    <label>Año<input v-model.number="resumenAnio" type="number" min="1900" max="2100" required :disabled="busy"></label>
                    <button class="primary" type="submit" :disabled="busy">{{ busy ? 'Consultando…' : 'Consultar' }}</button>
                </form>
            </header>
            <p v-if="error" role="alert" class="error">{{ error }}</p>
            <p v-if="busy" role="status">Cargando…</p>
            <div v-if="page === 'panel'" class="metrics">
                <div v-for="[label, value] in [['En existencia', metrics.titulos?.en_existencia], ['En el IP', metrics.titulos?.en_ip], ['Saldo de cartera', money(metrics.saldo_cartera ?? metrics.deuda?.total)]]" :key="label" class="card">
                    <small>{{ label }}</small><strong>{{ value ?? '—' }}</strong>
                </div>
            </div>
            <div v-if="page === 'nuevos'" class="metrics">
                <div v-for="[label, value] in [['Registrados en el período', newMetrics.registrados], ['Entradas confirmadas', newMetrics.confirmadas], ['Entradas pendientes', newMetrics.pendientes]]" :key="label" class="card">
                    <small>{{ label }}</small><strong>{{ value ?? '—' }}</strong>
                </div>
            </div>
            <section v-if="titleView" class="card" :class="page === 'panel' ? 'recent-records' : 'monthly-register'">
                <h2>{{ page === 'panel' ? 'Expedientes recientes' : page === 'nuevos' ? 'Ingresos del mes' : sections[page] }}</h2>
                <form v-if="page === 'panel'" class="filters panel-filters" @submit.prevent="run(load)">
                    <label>Identidad o RTN<input v-model="filters.buscar" placeholder="Escribí el número"></label>
                    <label>Beneficiario<input v-model="filters.beneficiario" placeholder="Escribí el nombre"></label>
                    <label>Municipio<select v-model="filters.municipio_id"><option value="">Todos los municipios</option><option v-for="town in municipios" :key="town.id" :value="town.id">{{ town.nombre }}</option></select></label>
                    <label>Expediente<input v-model="filters.expediente" placeholder="N.º de expediente"></label>
                    <label>Estado
                        <select v-model="filters.estado">
                            <option value="">Todos los estados</option>
                            <option value="pagado_no_entregado">Pagado no entregado</option>
                            <option value="entregado">Entregado</option>
                            <option value="en_existencia">En existencia</option>
                        </select>
                    </label>
                    <button class="primary" :disabled="busy">Buscar</button>
                </form>
                <div class="table-wrap" :class="{ 'recent-records-table': page === 'panel' }" tabindex="0" role="region" :aria-label="page === 'panel' ? 'Expedientes recientes' : 'Ingresos del mes'"><table>
                    <thead><tr><th>Expediente</th><th>Beneficiario</th><th>Municipio</th><th>Estado</th><th v-if="page === 'panel'" class="pending-column">Monto pendiente</th><th v-if="page === 'nuevos'">Fecha de ingreso</th></tr></thead>
                    <tbody><tr v-for="item in matches" :key="item.id"><td><button type="button" class="link" :disabled="busy" @click="openRecord(item)">{{ item.expediente }}</button></td><td>{{ item.beneficiario?.nombre }}</td><td>{{ item.municipio?.nombre }}</td><td><span class="title-status" :data-state="item.estado">{{ status(item.estado) }}</span></td><td v-if="page === 'panel'" class="money-cell pending-column">{{ money(item.saldo_pendiente ?? amountBeforeOrder(item)) }}<small v-if="item.saldo_pendiente == null && amountBeforeOrder(item)" class="pending-order">Sin orden emitida</small></td><td v-if="page === 'nuevos'">{{ item.fecha_ingreso || '—' }}</td></tr>
                    <tr v-if="!matches.length"><td colspan="5">No hay expedientes para mostrar.</td></tr></tbody>
                </table></div>
            </section>
            <Balance v-else-if="page === 'balance'" :rows="rows" :regional="session.regional_nombre" />
            <template v-else-if="page === 'resumen'">
                <ResumenMensual v-if="!busy && !error" :grupos="rows" :referencia-excel="resumenReferenciaExcel" :anio="resumenMostrado" :mes="resumenMesMostrado" :meses="mesesResumen" :regional="session.regional_nombre || 'Todas las regionales'" />
            </template>
            <section v-else-if="page === 'importar'" class="card">
                <h2>Hoja INVENTARIO</h2>
                <p v-if="session.regional_nombre">Regional de destino: {{ session.regional_nombre }}</p>
                <p v-if="preview">La carga está disponible al iniciar sesión con una cuenta autorizada.</p>
                <form class="title-form" @submit.prevent="reviewImport">
                    <label>Archivo Excel (.xls o .xlsx)<input type="file" accept=".xls,.xlsx" :disabled="busy || preview" @change="selectImportFile"></label>
                    <div class="form-actions">
                        <button class="primary" :disabled="busy || !importFile || preview">Revisar archivo</button>
                        <button type="button" class="link" :disabled="busy" @click="choose('panel')">Volver al inventario</button>
                    </div>
                </form>
                <p v-if="importMessage" role="status">{{ importMessage }}</p>
                <template v-if="importReview">
                    <dl>
                        <div v-for="[label, value] in [['Filas leídas', importReview.resumen.filas_leidas], ['Nuevas válidas', importReview.resumen.validas], ['Expedientes para completar', importReview.resumen.para_actualizar ?? 0], ['Ya existentes', importReview.resumen.ya_existentes], ['Con errores', importReview.resumen.con_errores], ['Filas pendientes de corrección', importReview.resumen.filas_pendientes ?? 0]]" :key="label"><dt>{{ label }}</dt><dd>{{ value }}</dd></div>
                    </dl>
                    <ul v-if="importReview.errores.length"><li v-for="item in importReview.errores" :key="item.fila">Fila {{ item.fila }} {{ item.expediente }} — {{ item.errores.join(' · ') }}</li></ul>
                    <p v-if="importReview.errores_ocultos">{{ importReview.errores_ocultos }} filas con errores adicionales.</p>
                    <details v-if="importReview.avisos?.length">
                        <summary>Avisos de importación ({{ importReview.avisos.length }})</summary>
                        <ul><li v-for="item in importReview.avisos" :key="item.fila">Fila {{ item.fila }} {{ item.expediente }} — {{ item.mensajes.join(' · ') }}</li></ul>
                    </details>
                    <button v-if="importReview.puede_confirmar" class="primary" :disabled="busy" @click="confirmImport">Confirmar carga en {{ session.regional_nombre }}</button>
                </template>
            </section>
            <form v-else-if="page === 'registrar'" class="registro-titulo" @submit.prevent="saveTitle">
                <fieldset class="card registro-seccion">
                    <legend>Beneficiario</legend>
                    <div class="registro-modos" aria-label="Tipo de registro">
                        <label><input v-model="beneficiaryMode" type="radio" value="nuevo" :disabled="busy"> Nuevo beneficiario</label>
                        <label><input v-model="beneficiaryMode" type="radio" value="existente" :disabled="busy"> Beneficiario existente</label>
                    </div>
                    <div v-if="beneficiaryMode === 'nuevo'" class="title-form">
                        <label class="registro-campo-ancho"><span>Nombre completo o razón social <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="newBeneficiary.nombre" maxlength="200" required></label>
                        <label>Tipo de beneficiario<select v-model="newBeneficiary.tipo"><option value="persona">Persona</option><option value="empresa_campesina">Empresa campesina</option></select></label>
                        <label>
                            <span>Identidad <span class="registro-requerido" aria-hidden="true">*</span></span>
                            <input v-model.trim="newBeneficiary.identidad" maxlength="30" required pattern=".*\S.*">
                        </label>
                        <label>
                            <span>RTN (opcional)</span>
                            <input v-model.trim="newBeneficiary.rtn" maxlength="20" pattern="[0-9\-]+">
                        </label>
                        <label>Teléfono<input v-model.trim="newBeneficiary.telefono" type="tel" maxlength="30"></label>
                        <label class="registro-campo-completo">Dirección<input v-model.trim="newBeneficiary.direccion" maxlength="255"></label>
                    </div>
                    <div v-else class="title-form">
                        <div class="registro-busqueda registro-campo-ancho">
                            <label>Nombre, identidad o RTN<input v-model="beneficiarySearch" @input="titleForm.beneficiario_id = ''; beneficiaryOptions = []; beneficiarySearched = false" @keydown.enter.prevent="searchBeneficiaries"></label>
                            <button type="button" class="primary" :disabled="busy || !beneficiarySearch.trim()" @click="searchBeneficiaries">Buscar</button>
                        </div>
                        <label>Beneficiario<select v-model="titleForm.beneficiario_id" required><option value="">Seleccioná un beneficiario</option><option v-for="person in beneficiaryOptions" :key="person.id" :value="person.id">{{ person.nombre }}</option></select></label>
                        <p v-if="beneficiarySearched && !beneficiaryOptions.length" class="registro-campo-completo" role="status">No se encontraron beneficiarios con ese nombre, identidad o RTN en tu regional.</p>
                    </div>
                </fieldset>
                <fieldset class="card registro-seccion">
                    <legend>Datos del título</legend>
                    <div class="title-form">
                        <label><span>Expediente <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.expediente" maxlength="50" required></label>
                    <label><span>Municipio <span class="registro-requerido" aria-hidden="true">*</span></span><select v-model="titleForm.municipio_id" required><option value="">Seleccioná un municipio</option><option v-for="town in municipios" :key="town.id" :value="town.id">{{ town.nombre }}</option></select></label>
                    <label><span>Tipo de título <span class="registro-requerido" aria-hidden="true">*</span></span><select v-model="titleForm.tipo_titulo_id" required><option value="">Seleccioná un tipo</option><option v-for="type in titleTypes" :key="type.id" :value="type.id">{{ type.nombre }}</option></select></label>
                    <label class="registro-campo-ancho"><span>Aldea <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.aldea" maxlength="150" required></label>
                    <label><span>Área (ha) <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.area_has" type="number" min="0" step="any" required></label>
                    <label><span>Fecha de incoación <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.fecha_incoado" type="date" required></label>
                    <label><span>Fecha de emisión <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.fecha_emision" type="date" required></label>
                    </div>
                </fieldset>
                <fieldset class="card registro-seccion">
                    <legend>Valores del título</legend>
                    <div class="title-form">
                        <label><span>Valor de la tierra (L) <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.valor_tierra" type="number" min="0" max="999999999999.99" step="0.01" required></label>
                        <label><span>Gastos administrativos (L) <span class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.gastos_admon" type="number" min="0" max="999999999999.99" step="0.01" required></label>
                        <label>Total del título<output class="registro-total">{{ totalTitulo }}</output></label>
                    </div>
                    <p class="registro-nota">La mora se consulta en el expediente cuando hay una orden de ingreso.</p>
                </fieldset>
                <fieldset class="card registro-seccion">
                    <legend>Registro de la Propiedad</legend>
                    <div class="title-form">
                        <label><span>Número <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.reg_prop_numero" maxlength="50" :required="!registroTegus"></label>
                        <label><span>Tomo <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.reg_prop_tomo" maxlength="50" :required="!registroTegus"></label>
                        <label><span>Fecha <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.reg_prop_fecha" type="date" :required="!registroTegus"></label>
                    </div>
                </fieldset>
                <fieldset class="card registro-seccion">
                    <legend>Registro INA</legend>
                    <div class="title-form">
                        <label><span>Número <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.ina_numero" maxlength="50" :required="!registroTegus"></label>
                        <label><span>Lista <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model.trim="titleForm.ina_lista" maxlength="50" :required="!registroTegus"></label>
                        <label>Rollo (opcional)<input v-model.trim="titleForm.ina_rollo" maxlength="50"></label>
                        <label><span>Fecha <span v-if="!registroTegus" class="registro-requerido" aria-hidden="true">*</span></span><input v-model="titleForm.ina_fecha" type="date" :required="!registroTegus"></label>
                    </div>
                </fieldset>
                <fieldset v-if="registroEmpresa || newBeneficiary.tipo === 'empresa_campesina'" class="card registro-seccion">
                    <legend>Cartera de la empresa campesina</legend>
                    <div class="title-form">
                        <label v-for="([etiqueta, tipo], campo) in camposEacp" :key="campo">{{ etiqueta }}
                            <input v-model="datosEmpresa[campo]" :type="['monto','entero'].includes(tipo) ? 'number' : tipo"
                                :min="tipo === 'monto' ? 0 : tipo === 'entero' ? 1 : undefined"
                                :step="tipo === 'monto' ? 0.01 : tipo === 'entero' ? 1 : undefined" maxlength="255">
                        </label>
                    </div>
                </fieldset>
                <fieldset v-if="registroTegus" class="card registro-seccion">
                    <legend>Envío a Tegucigalpa</legend>
                    <div class="title-form">
                        <label>Fecha de envío<input v-model="envioNuevo.fecha" type="date" required></label>
                        <label>Referencia<input v-model.trim="envioNuevo.referencia" maxlength="100" required></label>
                        <label>Responsable<input v-model.trim="envioNuevo.responsable" maxlength="150" required></label>
                    </div>
                </fieldset>
                <div class="form-actions"><button class="primary" :disabled="busy || preview">{{ registroTegus ? 'Registrar en Tegucigalpa' : 'Guardar título' }}</button><button type="button" class="link" @click="choose(registroTegus ? 'tegus' : 'panel')">{{ registroTegus ? 'Volver a Títulos en Tegus' : 'Volver al panel' }}</button></div>
            </form>
            <template v-else-if="page === 'expediente'">
                <button v-if="!record && !busy" type="button" class="link" @click="choose('panel')">Volver al panel</button>
                <template v-else-if="record">
                    <div class="metrics">
                        <div v-for="[label, value] in [['Estado del título', status(record.estado)], ['Orden de ingreso', order?.numero], ['Monto pendiente', money(order?.saldo ?? amountBeforeOrder(record))]]" :key="label" class="card">
                            <small>{{ label }}</small><strong>{{ value ?? '—' }}</strong>
                        </div>
                    </div>
                    <div class="expediente-actions">
                        <button v-if="!consultaRegional && !preview && record.estado === 'pagado_no_entregado' && order && Number(order.saldo) === 0" type="button" class="primary" :disabled="record.estado === 'entregado' || busy" @click="showAction('entrega')">Marcar como entregado</button>
                        <button v-if="!consultaRegional && !preview && record.beneficiario?.tipo === 'empresa_campesina'" type="button" class="link" :disabled="['entregado', 'anulado'].includes(record.estado) || busy" @click="showAction('cartera')">Editar expediente de empresa</button>
                        <button class="primary" :disabled="record.estado === 'entregado' || busy" @click="showAction('movimientos')">Ver movimientos</button>
                        <button v-if="!consultaRegional && order && Number(order.saldo) > 0" class="primary" :disabled="record.estado === 'entregado' || busy" @click="showAction('abono')">Registrar abono</button>
                        <button class="primary" :disabled="record.estado === 'entregado' || busy" @click="showAction('ip')">Ver envíos al IP</button>
                        <button v-if="!consultaRegional" class="primary" :disabled="record.estado === 'entregado' || busy || Boolean(order) || record.estado === 'anulado'" @click="showAction('orden')">Crear orden de ingreso</button>
                        <p v-if="!consultaRegional && !order && !['anulado', 'entregado'].includes(record.estado)" class="pending-order">Creá una orden de ingreso para habilitar los abonos.</p>
                        <button v-if="!consultaRegional && order" class="primary" :disabled="record.estado === 'entregado' || busy || preview" @click="downloadBill">Pago con Banadesa</button>
                    </div>
                    <section v-if="record.estado !== 'entregado' && actionPanel && actionPanel !== 'municipio'" class="card">
                        <h2>{{ detailsAction }}</h2>
                        <form v-if="actionPanel === 'entrega'" class="title-form" @submit.prevent="saveAction">
                            <label>Fecha de entrega<input v-model="operation.fecha" type="date" required></label>
                            <label>Entregado a<input v-model.trim="operation.destino" maxlength="150" required></label>
                            <div class="form-actions">
                                <button class="primary" :disabled="busy">Confirmar entrega</button>
                                <button type="button" class="link" :disabled="busy" @click="actionPanel = ''">Cancelar</button>
                            </div>
                        </form>
                        <form v-else-if="actionPanel === 'cartera'" @submit.prevent="saveAction">
                            <fieldset v-for="[grupo, campos] in camposExpedienteEmpresa" :key="grupo" class="card registro-seccion">
                                <legend>{{ grupo }}</legend>
                                <div class="title-form">
                                    <label v-for="[campo, etiqueta, tipo, minimo, paso, largo] in campos" :key="campo">{{ etiqueta }}
                                        <select v-if="tipo === 'municipio' || tipo === 'tipo'" v-model="operation[campo]" :required="tipo === 'municipio' && Boolean(record.municipio)">
                                            <option value="">Sin registrar</option>
                                            <option v-for="opcion in tipo === 'municipio' ? municipios : titleTypes" :key="opcion.id" :value="opcion.id">{{ opcion.nombre }}</option>
                                        </select>
                                        <input v-else v-model="operation[campo]" :type="tipo" :min="minimo" :step="paso" :maxlength="largo" :required="campo === 'expediente'">
                                    </label>
                                </div>
                            </fieldset>
                            <fieldset class="card registro-seccion">
                                <legend>Cartera de la empresa campesina</legend>
                                <div class="title-form">
                                    <label v-for="([etiqueta, tipo], campo) in camposEacp" :key="campo">{{ etiqueta }}
                                        <input v-model="operation.cartera_empresa_excel[campo]" :type="['monto', 'entero'].includes(tipo) ? 'number' : tipo"
                                            :min="tipo === 'monto' ? 0 : tipo === 'entero' ? 1 : undefined"
                                            :step="tipo === 'monto' ? 0.01 : tipo === 'entero' ? 1 : undefined" maxlength="255">
                                    </label>
                                </div>
                            </fieldset>
                            <div class="form-actions">
                                <button class="primary" :disabled="busy">Guardar datos</button>
                                <button type="button" class="link" :disabled="busy" @click="actionPanel = ''">Cancelar</button>
                            </div>
                        </form>
                        <form v-else-if="actionPanel === 'abono'" class="abono-form" @submit.prevent="saveAction">
                            <div class="abono-resumen">
                                <div>
                                    <strong>{{ record.beneficiario?.nombre }}</strong>
                                    <p>Orden {{ order.numero }}</p>
                                </div>
                                <dl>
                                    <div v-if="record.beneficiario?.tipo === 'empresa_campesina'"><dt>RTN</dt><dd>{{ record.beneficiario?.rtn || 'Sin registrar' }}</dd></div>
                                    <div v-else><dt>DNI</dt><dd>{{ record.beneficiario?.identidad || 'Sin registrar' }}</dd></div>
                                    <div><dt>Teléfono</dt><dd>{{ record.beneficiario?.telefono || 'Sin registrar' }}</dd></div>
                                    <div><dt>Saldo pendiente</dt><dd class="abono-saldo">{{ money(order.saldo) }}</dd></div>
                                </dl>
                            </div>
                            <fieldset>
                                <legend>Comprobante de pago</legend>
                                <div class="abono-campos">
                                    <label>Número de recibo<input v-model="operation.numero_recibo" maxlength="30" required></label>
                                    <label>Fecha de pago<input v-model="operation.fecha" type="date" required></label>
                                    <label>Banco<select v-model="operation.banco_opcion"><option>BANADESA</option><option>Otro banco</option></select></label>
                                    <label v-if="operation.banco_opcion === 'Otro banco'">Nombre del banco<input v-model.trim="operation.otro_banco" maxlength="120" required></label>
                                </div>
                            </fieldset>
                            <fieldset>
                                <legend>Desglose del abono</legend>
                                <div class="abono-campos">
                                    <label v-for="[key,label] in paymentConcepts" :key="key">{{ label }} (L)<input v-model="operation[key]" type="number" min="0" step="0.01"></label>
                                </div>
                                <p>Podés ajustar los montos si el pago es parcial.</p>
                            </fieldset>
                            <div class="form-actions">
                                <button type="button" class="link" :disabled="busy" @click="actionPanel = ''">Cerrar</button>
                                <button class="primary" :disabled="busy || preview">{{ operation.banco_opcion === 'BANADESA' ? 'Guardar y descargar boleta' : 'Guardar abono' }}</button>
                            </div>
                        </form>
                        <form v-else-if="actionPanel === 'orden'" class="title-form" @submit.prevent="saveAction">
                            <label>Número de orden<input v-model="operation.numero" maxlength="30" required></label>
                            <label>Fecha<input v-model="operation.fecha" type="date" required></label>
                                <label>Forma de pago<select v-model="operation.forma_pago"><option value="contado">Contado</option><option value="credito">Crédito</option></select></label>
                                <label v-if="credit">Número de cuotas<input v-model="operation.num_cuotas" type="number" min="1" required></label>
                                <label v-if="credit">Tipo de cuota<input v-model="operation.tipo_cuota" required></label>
                            <label v-for="[key,label] in paymentConcepts" :key="key">{{ label }}<input v-model="operation[key]" type="number" min="0" step="0.01"></label>
                            <div class="form-actions">
                                <button class="primary" :disabled="busy || preview">Guardar</button>
                                <button type="button" class="link" @click="actionPanel = ''">Cerrar</button>
                            </div>
                        </form>
                        <template v-else><p v-if="!supplemental.length && !busy">No hay registros para mostrar.</p><p v-for="(row, index) in supplemental" :key="index">{{ [row.fecha || row.fecha_envio, row.tipo || row.referencia, row.responsable, row.observaciones].filter(Boolean).join(' · ') }}</p><button type="button" class="link" @click="actionPanel = ''">Cerrar</button></template>
                    </section>
                    <section v-for="[label, values] in detailFields" :key="label" class="card expediente-section"><h2>{{ label }}</h2><dl><div v-for="[field, value] in values" :key="field"><dt>{{ field }}</dt><dd>{{ value ?? '—' }}</dd></div></dl></section>
                    <section class="card"><h2>Historial de pagos</h2><p v-if="!payments.length">Sin pagos para mostrar.</p><p v-for="payment in payments" :key="payment.id">{{ payment.fecha }} · {{ payment.numero_recibo }} · {{ payment.banco || '—' }} · {{ money(payment.monto) }}</p></section>
                </template>
            </template>
            <section v-else-if="page === 'municipios'" class="card monthly-register">
                <h2>Municipios registrados</h2>
                <form v-if="actionPanel === 'municipio'" class="filters" @submit.prevent="saveAction">
                    <label>Nombre del municipio<input v-model.trim="newMunicipality" maxlength="100" pattern="[^\p{N}]+" title="El nombre del municipio no puede contener números." required></label>
                    <button class="primary" :disabled="busy || preview">Guardar</button>
                    <button type="button" class="link" @click="actionPanel = ''">Cancelar</button>
                </form>
                <table><thead><tr><th>Municipio</th><th>Títulos registrados</th></tr></thead>
                    <tbody><tr v-for="item in rows" :key="item.id"><td><button class="link" @click="filters.municipio_id = item.id; choose('panel')">{{ item.nombre }}</button></td><td>{{ item.titulos_registrados ?? '—' }}</td></tr></tbody>
                </table>
            </section>
            <section v-else class="card">
                <h2>{{ sections[page] }}</h2>
                <form v-if="page === 'diario'" class="filters" @submit.prevent="run(load)">
                    <label>Desde<input v-model="diary.desde" type="date"></label>
                    <label>Hasta<input v-model="diary.hasta" type="date"></label>
                    <label>Buscar recibo o beneficiario<input v-model="diary.buscar"></label>
                    <button class="primary" :disabled="busy">Buscar</button>
                </form>
                <p v-if="page === 'diario' && dayTotals">Recibos activos {{ dayTotals.recibos }} · Anulados {{ dayTotals.anulados }} · Total {{ money(dayTotals.total) }}</p>
                <div v-if="page === 'tegus'" class="ip-views" role="group" aria-label="Datos de títulos en Tegucigalpa">
                    <button v-for="(vista, clave) in vistasIp" :key="clave" type="button"
                        :aria-pressed="vistaIp === clave" @click="vistaIp = clave">{{ vista.label }}</button>
                </div>
                <p v-if="page === 'tegus' && vistaIp === 'envios'" class="ip-note">Las fechas y referencias de envío aparecen cuando existe un envío registrado en el sistema.</p>
                <p v-if="page === 'tegus' && vistaIp === 'valores'" class="ip-note">El corte Excel identifica los datos históricos de mora importados.</p>
                <p v-if="page === 'tegus' && avisoIp" role="status">{{ avisoIp }}</p>
                <section v-if="page === 'tegus' && tramiteIp" class="card">
                    <h2>{{ tramiteIp.tipo === 'envio' ? 'Enviar expediente a Tegucigalpa' : 'Retornar al inventario · ' + tramiteIp.titulo.expediente }}</h2>
                    <form v-if="tramiteIp.tipo === 'envio'" class="filters" @submit.prevent="buscarIp">
                        <label>Buscar expediente<input v-model.trim="formularioIp.expediente" required></label>
                        <button class="primary" :disabled="busy">Buscar</button>
                    </form>
                    <form class="title-form" @submit.prevent="guardarTramiteIp">
                        <template v-if="tramiteIp.tipo === 'envio'">
                            <label>Expediente<select v-model="formularioIp.titulo" required><option value="">Seleccioná un expediente</option><option v-for="titulo in opcionesIp" :key="titulo.id" :value="titulo.id">{{ titulo.expediente }} · {{ titulo.beneficiario?.nombre }}</option></select></label>
                            <label>Referencia<input v-model.trim="formularioIp.referencia" required maxlength="100"></label>
                            <label>Responsable<input v-model.trim="formularioIp.responsable" required maxlength="150"></label>
                        </template>
                        <label v-else>Nueva ubicación en el inventario<input v-model.trim="formularioIp.ubicacion" required maxlength="150"></label>
                        <label>{{ tramiteIp.tipo === 'envio' ? 'Fecha de envío' : 'Fecha de retorno' }}<input v-model="formularioIp.fecha" type="date" required></label>
                        <label>Observaciones<input v-model.trim="formularioIp.observaciones" maxlength="1000"></label>
                        <div class="form-actions"><button class="primary" :disabled="busy">{{ tramiteIp.tipo === 'envio' ? 'Registrar envío' : 'Confirmar retorno' }}</button><button type="button" class="link" :disabled="busy" @click="tramiteIp = null">Cancelar</button></div>
                    </form>
                </section>

                <p v-if="!rows.length">{{ preview ? 'Sin registros de ejemplo para esta vista.' : 'No hay registros para mostrar.' }}</p>
                <div v-else class="table-wrap" :class="{ 'company-ledger': page === 'empresas', 'tegus-ledger': page === 'tegus' }"
                    :tabindex="page === 'tegus' ? 0 : undefined" :aria-label="page === 'tegus' ? vistasIp[vistaIp].label : undefined"><table>
                    <thead>
                        <tr v-if="page === 'empresas'"><th colspan="13" scope="colgroup">Cartera de empresas campesinas</th><th colspan="5" scope="colgroup">Cálculo de la mora</th><th v-if="page === 'tegus' && vistaIp === 'envios' && !consultaRegional && !preview" scope="col">Acciones</th></tr>
                        <tr><th v-if="page === 'empresas'" scope="col">N.º</th><th v-for="[key, label] in columns" :key="key" scope="col">{{ label }}</th><th v-if="page === 'tegus' && vistaIp === 'envios' && !consultaRegional && !preview" scope="col">Acciones</th></tr>
                    </thead>
                    <tbody><tr v-for="(item, index) in rows" :key="item.id ?? index">
                        <td v-if="page === 'empresas'">{{ ((pager?.current_page ?? 1) - 1) * (pager?.per_page ?? 25) + index + 1 }}</td>
                        <td v-for="[key] in columns" :key="key">
                            <button v-if="page === 'diario' && key === 'numero_recibo'" class="link" @click="receipt = item">{{ item[key] }}</button>
                            <template v-else-if="page === 'empresas' && key === 'corte' && item.corte_historico">
                                {{ item.corte }} <small>(corte Excel)</small>
                            </template>
                            <button v-else-if="['tegus', 'empresas'].includes(page) && key === 'expediente'" type="button" class="link" :disabled="busy" @click="page === 'empresas' ? openCompanyRecord(item) : openRecord({ id: item.titulo_id ?? item.id })">{{ item[key] }}</button>
                            <template v-else-if="page === 'aldia' && key === 'pagos_excel'">
                                <details v-if="item.pagos_excel?.length" class="historial-excel">
                                    <summary>{{ item.pagos_excel.length }} registros</summary>
                                    <ul>
                                        <li v-for="(pago, indice) in item.pagos_excel" :key="indice">
                                            {{ [pago.fecha, pago.referencia ? 'Ingreso ' + pago.referencia : null,
                                                pago.tierra != null ? 'Tierra ' + money(pago.tierra) : null,
                                                pago.gastos != null ? 'Gastos ' + money(pago.gastos) : null,
                                                pago.total != null ? 'Saldo ' + money(pago.total) : null].filter(Boolean).join(' · ') }}
                                        </li>
                                    </ul>
                                </details>
                                <span v-else>{{ item.pagos_excel ? 'Sin movimientos' : '—' }}</span>
                            </template>
                            <template v-else-if="page === 'diario' && key === 'estado_cobro'">{{ { activo: 'Activo', pagado: 'Pagado', anulado: 'Anulado', historico: 'Histórico' }[item[key]] }}</template>
                            <template v-else>{{ ['total', 'saldo', 'original', 'tierra', 'gastos', 'pagado', 'cuota', 'mora'].includes(key) ? money(item[key]) : item[key] ?? '—' }}</template>
                        </td>
                        <td v-if="page === 'tegus' && vistaIp === 'envios' && !consultaRegional && !preview"><button type="button" class="link" :disabled="busy" @click="abrirTramiteIp('retorno', item)">Mover al inventario</button></td>
                    </tr></tbody>
                </table></div>
                <section v-if="page === 'diario' && receipt" class="card">
                    <h2>Recibo {{ receipt.numero_recibo }}</h2>
                    <dl><div v-for="[label, value] in [['Beneficiario', receipt.beneficiario], ['Expediente', receipt.expediente], ['Fecha', receipt.fecha], ['Banco', receipt.banco], ['Valor de la tierra', money(receipt.valor_tierra)], ['Gastos administrativos', money(receipt.gastos_admon)], ['Otros ingresos', money(receipt.otros_ingresos)], ['Total', money(receipt.total)]]" :key="label"><dt>{{ label }}</dt><dd>{{ value ?? '—' }}</dd></div></dl>
                    <button class="link" @click="receipt = null">Cerrar recibo</button>
                </section>
            </section>
            <div v-if="pager && page !== 'expediente'" class="pager">
                <button :disabled="busy || pager.current_page <= 1" @click="run(() => load(pager.current_page - 1))">Anterior</button>
                <span>{{ pager.current_page }} de {{ pager.last_page }}</span>
                <button :disabled="busy || pager.current_page >= pager.last_page" @click="run(() => load(pager.current_page + 1))">Siguiente</button>
            </div>
            <div v-if="page === 'panel'" class="card movement-summary">
                <span>Recibidos {{ metrics.movimientos?.entradas ?? '—' }}</span>
                <span>Entregados {{ metrics.titulos?.entregado ?? '—' }}</span>
                <span>Pagados pendientes de entrega {{ metrics.titulos?.pagado_no_entregado ?? '—' }}</span>
            </div>
        </main>
    </div>
</template>

<style scoped>
.abono-form { display: grid; gap: 1.25rem; max-width: 66rem; margin-top: 1rem; }
.abono-resumen {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 1rem 2rem;
    padding: 1rem 1.25rem;
    border-left: 3px solid #b18b43;
    border-radius: .75rem;
    background: #edf5ef;
}
.abono-resumen strong { color: #1b4132; font-size: 1.125rem; }
.abono-resumen p, .abono-form fieldset p { margin: .375rem 0 0; color: #496257; font-size: .875rem; }
.abono-resumen dl { display: flex; flex-wrap: wrap; gap: .75rem 1.75rem; margin: 0; }
.abono-resumen dt { font-size: .8rem; color: #496257; }
.abono-resumen dd { margin: .2rem 0 0; font-weight: 650; }
.consulta-ina { min-width: 0; color: var(--ink); background: transparent; }
.consulta-ina .content h1 { font-size: 1.5rem; letter-spacing: -.025em; }
.consulta-ina .content > header { padding-bottom: .65rem; }
.consulta-ina .card { padding: 1rem; box-shadow: none; border-radius: .5rem; }
.consulta-ina th, .consulta-ina td { padding: .55rem .65rem; }
.consulta-ina .metrics strong { font-size: 1.45rem; }
.consulta-ina .content { padding: 1.25rem 0; min-height: 0; }
.consulta-reportes { display: flex; flex-wrap: wrap; align-items: end; gap: .75rem; }
.pending-order { display: block; color: #50685e; font-size: .875rem; }
.abono-saldo { color: #1b513e; font-variant-numeric: tabular-nums; }
.abono-form fieldset { min-width: 0; margin: 0; padding: 0; border: 0; }
.abono-form legend { margin-bottom: .65rem; font-weight: 750; color: #203f32; }
.abono-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr)); gap: .875rem; }
.abono-campos :is(input, select) { min-height: 2.75rem; border-radius: .65rem; }
.abono-form > .form-actions { justify-content: flex-end; flex-wrap: wrap; padding-top: 1rem; border-top: 1px solid #d6e3da; }

.registro-titulo { display: grid; gap: 1.25rem; max-width: 70rem; }
.registro-titulo .registro-seccion {
    min-inline-size: 0;
    margin: 0;
    padding: clamp(1rem, 2.5vw, 2rem);
    border: 1px solid #d6e3da;
    border-radius: 1.25rem;
    background: linear-gradient(145deg, #f5faf6 0%, #fff 42%);
    box-shadow: 0 8px 24px #183c2910;
}
.registro-seccion legend {
    padding: .35rem .85rem;
    border: 1px solid #d6e3da;
    border-radius: .65rem;
    background: #fff;
    color: #234c3d;
    font-size: 1.125rem;
    font-weight: 750;
    box-shadow: inset 3px 0 #bd9746;
}
.registro-seccion .title-form {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1rem 1.25rem;
    align-items: end;
}
.registro-campo-ancho { grid-column: span 2; }
.registro-campo-completo { grid-column: 1 / -1; }
.registro-requerido { color: #896019; }
.registro-total {
    display: flex;
    align-items: center;
    min-height: 2.875rem;
    padding-inline: .8rem;
    border: 1px solid #d6e3da;
    border-radius: .65rem;
    background: #e6f0e8;
    font-variant-numeric: tabular-nums;
}
.registro-nota { margin: .875rem 0 0; color: #53695b; font-size: .875rem; }
.registro-seccion .title-form label { gap: .425rem; color: #243d32; }
.registro-seccion .title-form :is(input, select) {
    min-height: 2.875rem;
    padding-inline: .8rem;
    border-radius: .65rem;
}
.registro-seccion .title-form :is(input, select):focus-visible {
    outline: 2px solid #448166;
    outline-offset: 2px;
}
@media (max-width: 900px) {
    .registro-seccion .title-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 600px) {
    .registro-seccion .title-form { grid-template-columns: minmax(0, 1fr); }
    .registro-campo-ancho { grid-column: auto; }
}
.registro-modos { display: flex; flex-wrap: wrap; gap: .625rem; margin-bottom: 1.25rem; }
.registro-modos label {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: .75rem 1rem;
    border: 1px solid #d5e2d9;
    border-radius: .75rem;
    background: #fff;
    cursor: pointer;
}
.registro-modos label:has(input:checked) {
    background: #e6f0e8;
    border-color: #749782;
    box-shadow: inset 0 -2px #bd9746;
}
.registro-modos label:has(input:focus-visible) { outline: 2px solid #9d741c; outline-offset: 2px; }
.registro-modos input[type="radio"] { width: 1rem; height: 1rem; min-height: 0; margin: 0; padding: 0; accent-color: #235744; }
.registro-busqueda { display: flex; align-items: end; flex-wrap: wrap; gap: .5rem; }
.registro-busqueda label { flex: 1 1 10rem; }
.registro-titulo > .form-actions {
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: .75rem 1.25rem;
    padding-block: 1rem .25rem;
    border-top: 1px solid #d6e3da;
}
.registro-titulo > .form-actions .primary { order: 1; }

.content > .encabezado-resumen {
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 1rem 2rem;
}

.content .filtros-resumen {
    display: grid;
    grid-template-columns: minmax(0, 11rem) minmax(0, 5.5rem) auto;
    align-items: end;
    justify-content: start;
    gap: .625rem;
    padding: .625rem;
    border: 1px solid #d6e3da;
    border-radius: .875rem;
    background: #e9f1eb;
}

.filtros-resumen label {
    display: grid;
    gap: .375rem;
    color: #304b3e;
    font-size: .875rem;
    font-weight: 650;
}

.content .filtros-resumen :is(select, input, button) {
    box-sizing: border-box;
    height: 2.75rem;
    margin: 0;
    border-radius: .625rem;
    font-size: .9375rem;
}

.filtros-resumen :is(select, input) {
    width: 100%;
    padding-inline: .75rem;
    border: 1px solid #c8d7cc;
    background: #fff;
    color: #1d382c;
}

.content .filtros-resumen :is(select, input, button):focus-visible {
    outline: 2px solid #9d741c;
    outline-offset: 2px;
}

.filtros-resumen button {
    min-width: 8rem;
    padding-inline: 1rem;
}

@media (max-width: 600px) {
    .content .filtros-resumen {
        width: 100%;
        grid-template-columns: minmax(0, 1fr) minmax(0, 6rem);
        gap: .75rem;
    }

    .filtros-resumen button {
        grid-column: 1 / -1;
    }
}
</style>
