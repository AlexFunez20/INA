<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({ modulo: String, csrf: String });
const regionales = ref([]);
const usuarios = ref([]);
const error = ref('');
const message = ref('');
const busy = ref(false);
const editing = ref(null);
const resetting = ref(false);
const dialog = ref(null);
const formOpen = ref(false);
const bajaDialog = ref(null);
const bajaAbierta = ref(false);
const cuentaBaja = ref(null);
const adminPassword = ref('');
const editingProfile = ref(false);
const correoEditado = ref(false);
const sufijoCorreo = ref(0);
const form = reactive({ nombre: '', name: '', email: '', telefono: '', regional_id: '', rol: 'operador_regional', activo: true, password: '', password_confirmation: '' });
const regionalMode = computed(() => props.modulo === 'regionales');
const faltaReemplazo = computed(() => cuentaBaja.value?.rol === 'administrador_general'
    && !usuarios.value.some(usuario => usuario.id !== cuentaBaja.value.id && usuario.rol === 'administrador_general' && usuario.activo));

async function api(path, method = 'GET', data = null) {
    const response = await fetch('/api/v1/administracion/' + path, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
        body: data === null ? null : JSON.stringify(data),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat().join(' ') || payload.message || 'No se pudo completar la solicitud.');
    return payload.data;
}

async function refresh() {
    regionales.value = await api('regionales');
    if (!regionalMode.value) usuarios.value = await api('usuarios');
}

async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    message.value = '';
    try { await action(); } catch (e) { error.value = e.message; } finally { busy.value = false; }
}

function populate(item = null, password = false) {
    editing.value = item?.id ?? null;
    resetting.value = password;
    editingProfile.value = Boolean(item?.editar_perfil);
    Object.assign(form, { nombre: '', name: '', email: '', telefono: '', regional_id: '', rol: 'operador_regional', activo: true }, item || {}, { regional_id: item?.regional_id ?? '', rol: editingProfile.value ? item.rol : (item?.rol === 'administrador_regional' ? item.rol : 'operador_regional'), password: '', password_confirmation: '' });
}

function openForm(item = null, password = false) {
    error.value = '';
    message.value = '';
    populate(item, password);
    correoEditado.value = false;
    sufijoCorreo.value = Math.floor(Math.random() * 20) + 1;
    dialog.value.showModal();
    formOpen.value = true;
}

watch(() => form.name, nombre => {
    if (regionalMode.value || editing.value || resetting.value || correoEditado.value) return;

    const partes = nombre.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().match(/[a-z]+/g) ?? [];
    if (!partes.length) {
        form.email = '';
        return;
    }

    const [primero, segundo, tercero, cuarto] = partes;
    const alias = cuarto
        ? `${primero.slice(0, 3)}${segundo[0]}_${tercero}${cuarto[0]}`
        : [primero.slice(0, 3), segundo && segundo + (tercero?.[0] ?? '')].filter(Boolean).join('_');
    const ocupados = new Set(usuarios.value.map(usuario => usuario.email.toLowerCase()));
    let sufijo = sufijoCorreo.value;
    do {
        form.email = `${alias.slice(0, 55)}${sufijo++}@ina.hn`;
    } while (ocupados.has(form.email));
});

function cancelForm() {
    if (!busy.value) dialog.value.close();
}

function resetForm() {
    populate();
    formOpen.value = false;
}

async function submit() {
    await run(async () => {
        if (regionalMode.value) {
            await api(editing.value ? 'regionales/' + editing.value : 'regionales', editing.value ? 'PUT' : 'POST', { nombre: form.nombre });
        } else if (resetting.value) {
            await api('usuarios/' + editing.value + '/password', 'PUT', { password: form.password, password_confirmation: form.password_confirmation });
        } else {
            const { name, email, telefono, regional_id, rol, activo, password, password_confirmation } = form;
            const data = { name, email, telefono, regional_id: regional_id === '' ? null : regional_id, rol, activo };
            if (!editing.value) Object.assign(data, { password, password_confirmation });
            await api(editing.value ? 'usuarios/' + editing.value : 'usuarios', editing.value ? 'PUT' : 'POST', data);
        }
        dialog.value.close();
        message.value = 'Cambios guardados.';
        await refresh();
    });
}

function abrirBaja(cuenta = null) {
    error.value = '';
    message.value = '';
    cuentaBaja.value = cuenta;
    bajaAbierta.value = true;
    bajaDialog.value.showModal();
}

async function darDeBaja() {
    await run(async () => {
        try {
            const cuenta = cuentaBaja.value;
            const ruta = cuenta ? 'usuarios/' + cuenta.id + '/baja' : 'usuarios/baja-masiva';
            const { cantidad, sesion_finalizada } = await api(ruta, 'POST', { password: adminPassword.value });
            bajaDialog.value.close();
            if (sesion_finalizada) {
                window.location.assign('/admin/login');
                return;
            }
            message.value = cuenta ? cuenta.name + ': cuenta dada de baja.' : 'Cuentas regionales dadas de baja: ' + cantidad + '.';
            await refresh();
        } finally {
            adminPassword.value = '';
        }
    });
}


onMounted(async () => {
    await run(refresh);
    const url = new URL(window.location.href);
    if (!error.value && url.searchParams.get('crear') === '1') {
        openForm();
        url.searchParams.delete('crear');
        window.history.replaceState(window.history.state, '', url);
    }
});
</script>

<template>
    <div class="ina-admin">
        <div class="ina-toolbar"><button class="ina-primary" type="button" :disabled="busy" @click="openForm()">{{ regionalMode ? 'Nueva regional' : 'Nuevo usuario' }}</button>
            <button v-if="!regionalMode" class="ina-danger" type="button" :disabled="busy || !usuarios.some(usuario => usuario.rol !== 'administrador_general')" @click="abrirBaja()">Dar de baja cuentas regionales</button>
        </div>
        <p v-if="error && !formOpen && !bajaAbierta" role="alert" class="ina-error">{{ error }}</p>
        <p v-if="message" role="status">{{ message }}</p>
        <dialog ref="bajaDialog" class="ina-modal" aria-labelledby="ina-baja-titulo" @cancel.prevent="!busy && bajaDialog.close()" @close="adminPassword = ''; bajaAbierta = false; cuentaBaja = null; error = ''">
            <form class="ina-modal-form" @submit.prevent="darDeBaja">
                <h2 id="ina-baja-titulo">{{ cuentaBaja ? 'Dar de baja esta cuenta' : 'Dar de baja todas las cuentas regionales' }}</h2>
                <p v-if="cuentaBaja"><strong>{{ cuentaBaja.name }}</strong> · {{ cuentaBaja.email }}. Esta cuenta perderá el acceso. Sus expedientes e historial seguirán disponibles.</p>
                <p v-else>Las cuentas regionales perderán el acceso. Sus expedientes y su historial seguirán disponibles. Las cuentas de administración general conservarán su acceso.</p>
                <p v-if="error" class="ina-error" role="alert">{{ error }}</p>
                <p v-if="faltaReemplazo" class="ina-error" role="alert">Antes de dar de baja esta cuenta, creá y habilitá otra cuenta de administrador general desde Nuevo usuario.</p>
                <label v-else>Contraseña de administrador
                    <input v-model="adminPassword" type="password" autocomplete="current-password" required>
                </label>
                <div class="ina-actions">
                    <button class="ina-danger" type="submit" :disabled="busy || faltaReemplazo">{{ cuentaBaja ? 'Confirmar baja' : 'Confirmar baja masiva' }}</button>
                    <button type="button" :disabled="busy" @click="bajaDialog.close()">Cancelar</button>
                </div>
            </form>
        </dialog>

        <dialog ref="dialog" class="ina-modal" aria-labelledby="ina-form-title" @cancel.prevent="cancelForm" @close="resetForm">
        <form class="ina-modal-form" @submit.prevent="submit">
            <div class="ina-modal-header">
                <h2 id="ina-form-title">{{ resetting ? 'Restablecer contraseña' : editing ? (regionalMode ? 'Editar regional' : 'Editar usuario') : (regionalMode ? 'Nueva regional' : 'Nuevo usuario') }}</h2>
                <button type="button" aria-label="Cerrar" :disabled="busy" @click="cancelForm">×</button>
            </div>
            <p v-if="error" role="alert" class="ina-error">{{ error }}</p>
            <div class="ina-fields">
                <label v-if="regionalMode">Nombre de la regional<input v-model.trim="form.nombre" maxlength="150" required></label>
                <template v-else>
                    <template v-if="!resetting">
                        <label>Nombre<input v-model.trim="form.name" required></label>
                        <label>Correo<input v-model.trim="form.email" type="email" @input="correoEditado = true" required></label>
                        <label>Teléfono<input v-model.trim="form.telefono" type="tel" maxlength="30"></label>
                        <label v-if="form.rol !== 'administrador_general' || editingProfile">Regional<select v-model="form.regional_id" :required="!editingProfile"><option value="">{{ editingProfile ? 'Sin regional asignada' : 'Seleccioná una regional' }}</option><option v-for="item in regionales" :key="item.id" :value="item.id">{{ item.nombre }}</option></select></label>
                        <template v-if="!editingProfile">
                            <label>Rol<select v-model="form.rol"><option value="operador_regional">Operador regional</option><option value="administrador_regional">Administrador regional</option><option v-if="!editing" value="administrador_general">Administrador general</option></select></label>
                            <label>Estado<select v-model="form.activo"><option :value="true">Habilitado</option><option :value="false">Deshabilitado</option></select></label>
                        </template>
                    </template>
                    <template v-if="resetting || !editing">
                        <label>Contraseña<input v-model="form.password" type="password" autocomplete="new-password" :minlength="form.rol === 'administrador_general' ? 6 : 4" required></label>
                        <label>Confirmar contraseña<input v-model="form.password_confirmation" type="password" autocomplete="new-password" :minlength="form.rol === 'administrador_general' ? 6 : 4" required></label>
                    </template>
                </template>
            </div>
            <div class="ina-actions"><button class="ina-primary" type="submit" :disabled="busy">{{ busy ? 'Guardando…' : 'Guardar' }}</button><button type="button" :disabled="busy" @click="cancelForm">Cancelar</button></div>
        </form>
        </dialog>
        <div class="ina-box ina-scroll">
            <p v-if="busy" role="status">Cargando…</p>
            <table v-if="regionalMode"><thead><tr><th>Regional</th><th>Acciones</th></tr></thead>
                <tbody><tr v-for="item in regionales" :key="item.id"><td>{{ item.nombre }}</td><td><div class="ina-actions"><button type="button" :disabled="busy" @click="openForm(item)">Editar</button><a :href="'/admin/operaciones-regionales?seccion=relevo&regional=' + item.id">Relevo de operadores</a></div></td></tr></tbody>
            </table>
            <table v-else><thead><tr><th>Usuario</th><th>Teléfono</th><th>Regional</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody><tr v-for="item in usuarios" :key="item.id">
                    <td>{{ item.name }}<br><small>{{ item.email }}</small></td><td>{{ item.telefono || '—' }}</td>
                    <td>{{ regionales.find(regional => regional.id === item.regional_id)?.nombre || 'Sin regional asignada' }}</td>
                    <td>{{ item.activo ? 'Habilitado' : 'Deshabilitado' }}</td>
                    <td><div class="ina-actions">
                        <button v-if="item.editable" type="button" :disabled="busy" @click="openForm(item)">Editar</button>
                        <button v-if="item.rol !== 'administrador_general'" type="button" :disabled="busy" @click="openForm(item, true)">Restablecer contraseña</button>
                        <button type="button" class="ina-danger-outline" :disabled="busy" @click="abrirBaja(item)">Dar de baja</button>
                        <span v-if="item.rol === 'administrador_general'">Administrador general</span>
                    </div></td>
                </tr></tbody>
            </table>
        </div>
    </div>
</template>

<style scoped>
.ina-admin button.ina-danger-outline { color: #96262e; border-color: #a12d34; }
:global(.dark) .ina-admin button.ina-danger-outline { color: #ffadb2; }
.ina-admin button.ina-danger { background: #a12d34; border-color: #a12d34; color: white; }
.ina-admin{display:grid;gap:1rem}.ina-box{border:1px solid color-mix(in srgb,currentColor 20%,transparent);border-radius:.75rem;padding:1rem}.ina-box h2{font-weight:700;margin-bottom:.75rem}.ina-fields{display:grid;gap:.75rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr))}.ina-fields label{display:grid;gap:.25rem}.ina-fields input,.ina-fields select,.ina-admin button{border:1px solid color-mix(in srgb,currentColor 30%,transparent);border-radius:.4rem;padding:.45rem .65rem;background-color:Canvas;color:CanvasText}.ina-actions{display:flex;flex-wrap:wrap;gap:.5rem}.ina-fields+.ina-actions{margin-top:.75rem}.ina-actions button[type=submit]{background:#285b43;color:#fff}.ina-admin button:disabled{opacity:.6}.ina-scroll{overflow:auto}.ina-admin table{width:100%;text-align:start}.ina-admin td,.ina-admin th{padding:.5rem;text-align:start;border-bottom:1px solid color-mix(in srgb,currentColor 15%,transparent)}.ina-error{color:#e54949}
</style>

<style scoped>
.ina-admin button.ina-danger-outline { color: #96262e; border-color: #a12d34; }
:global(.dark) .ina-admin button.ina-danger-outline { color: #ffadb2; }
.ina-toolbar{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.65rem}
.ina-admin .ina-primary{background:#28634f;color:#fff;border-color:transparent;font-weight:650;padding:.55rem .9rem}
.ina-modal{margin:auto;width:min(36rem,calc(100% - 2rem));max-height:calc(100dvh - 2rem);border:1px solid #71837a50;border-radius:1rem;background:Canvas;color:CanvasText;box-shadow:0 18px 65px #1118;overflow:auto}
.ina-modal::backdrop{background:#091411a8}
.ina-modal-form{display:grid;gap:1rem;padding:1.4rem}
.ina-modal-header{display:flex;align-items:center;justify-content:space-between;gap:1rem}
.ina-modal-header h2{font-size:1.2rem;font-weight:750}
.ina-modal .ina-actions{justify-content:flex-end}
</style>
