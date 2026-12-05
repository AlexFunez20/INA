# API del Sistema de Títulos del INA

Documentación de la API REST (Laravel 12, Sanctum). Instituto Nacional Agrario, regional Litoral Atlántico.

## Convenciones

- **URL base:** `http://localhost:8000/api/v1` (con `php artisan serve`). Todas las rutas empiezan con `/api/v1`.
- **Formato:** se manda y se recibe JSON. Mandar siempre `Accept: application/json` y, en POST, PUT y PATCH, `Content-Type: application/json` (la importación usa `multipart/form-data`).
- **Autenticación:** todas las rutas, menos `GET ping` y `POST auth/login`, exigen `Authorization: Bearer {token}`. Sin token responde `401`.
- **Una sola administradora:** no hay registro de usuarios ni roles.
- **Dinero:** lempiras (HNL), siempre como texto con 2 decimales (`"1200.00"`). Hectáreas con 6 decimales.
- **Fechas:** `YYYY-MM-DD`. La hora del sistema es la de Honduras (`America/Tegucigalpa`).
- **Borrado suave:** eliminar un registro no lo borra de la base; anular exige siempre un `motivo`.

### Forma de las respuestas

Éxito:
```json
{ "ok": true, "message": "OK", "data": { } }
```
Listas paginadas (añaden `meta`):
```json
{ "ok": true, "message": "OK", "data": [ ],
  "meta": { "current_page": 1, "per_page": 15, "last_page": 3, "total": 42 } }
```
Error:
```json
{ "ok": false, "message": "Texto del error en español.", "errors": { "campo": ["detalle"] } }
```

| Código | Cuándo |
|---|---|
| 200 | Todo bien |
| 201 | Creado |
| 401 | Falta el token, es inválido, o usuario/contraseña incorrectos |
| 403 | No tiene permiso para la acción |
| 404 | El registro o la ruta no existe |
| 405 | El método HTTP no está permitido en esa ruta |
| 409 | Conflicto: no se puede eliminar porque está en uso |
| 413 | El archivo subido es demasiado grande |
| 422 | Datos inválidos o regla de negocio incumplida (el mensaje explica cuál) |
| 429 | Demasiados intentos de inicio de sesión (máximo 5 por minuto) |
| 500 | Error del servidor |

### Estados

- **Título:** `en_existencia`, `en_ip`, `pagado_no_entregado`, `entregado`, `anulado`. El estado nunca se manda: cambia solo al registrar un envío al IP, un retorno, un pago o una anulación.
- **Orden de ingreso:** `pendiente`, `con_abonos`, `pagada`, `anulada`. Se calcula sola a partir de los abonos.
- **Abono:** `activo`, `anulado`.

### Cómo probar con Postman

1. Genera la colección con `php docs/generar-postman.php` e impórtala desde `docs/INA.postman_collection.json`.
2. En la colección, la variable `base_url` ya trae `http://localhost:8000/api/v1`.
3. Ejecuta **Sesión > Iniciar sesión** con el correo y la contraseña de la administradora. El token se guarda solo en la variable `token` y todas las demás peticiones lo usan.
4. Las peticiones que crean registros (beneficiario, título, envío, orden, abono, respaldo) guardan su id en `beneficiario_id`, `titulo_id`, `envio_id`, `orden_id`, `abono_id` y `respaldo_archivo`, para que las siguientes funcionen en orden.

---

## Sesión

### Ping

`GET /api/v1/ping` (no pide token)

Comprueba que la API responde.

```json
{ "ok": true, "message": "API INA funcionando" }
```

### Iniciar sesión

`POST /api/v1/auth/login` (no pide token)

Devuelve el token que se manda en el encabezado Authorization: Bearer. Máximo 5 intentos por minuto. No existe registro de usuarios: la administradora la crea el seeder.

Cuerpo:
```json
{ "email": "admin@ina.hn", "password": "su-contraseña" }
```
Respuesta:
```json
{
  "ok": true,
  "message": "Sesión iniciada.",
  "data": {
    "token": "1|abc...",
    "tipo": "Bearer",
    "usuario": { "id": 1, "nombre": "Administradora INA", "email": "admin@ina.hn" }
  }
}
```

### Datos de la sesión

`GET /api/v1/auth/me`

Devuelve la usuaria autenticada.

### Cerrar sesión

`POST /api/v1/auth/logout`

Borra solo el token con el que se hizo la petición.

### Cambiar contraseña

`PUT /api/v1/auth/password`

Exige la contraseña actual (mínimo 8 caracteres la nueva, distinta de la actual) y cierra las demás sesiones.

```json
{ "password_actual": "actual", "password": "nueva-contraseña", "password_confirmation": "nueva-contraseña" }
```

## Panel

### Panel de resumen

`GET /api/v1/panel`

Títulos por estado, títulos pasados de plazo en el IP y deuda total.

```json
{
  "ok": true,
  "message": "OK",
  "data": {
    "fecha": "2026-12-01",
    "titulos": { "en_existencia": 10, "en_ip": 2, "pagado_no_entregado": 1, "entregado": 3, "anulado": 0, "total": 16 },
    "instituto_propiedad": { "en_ip": 2, "pasados_de_plazo": 1, "plazo_dias": 30 },
    "deuda": { "total": "12500.00", "total_sin_otros_ingresos": "12000.00", "ordenes_vigentes": 4 }
  }
}
```

## Catálogos

### Municipios (lista simple)

`GET /api/v1/municipios`

Lista de municipios para llenar selectores.

### Tipos de título (lista simple)

`GET /api/v1/tipos-titulo`

Lista de tipos de título para llenar selectores.

### Formas de pago y tipos de cuota

`GET /api/v1/catalogos/formas-pago`

Valores válidos para forma_pago y tipo_cuota.

```json
{
  "ok": true,
  "message": "OK",
  "data": {
    "formas_pago": [
      { "clave": "contado", "nombre": "De contado" },
      { "clave": "credito", "nombre": "A crédito" }
    ],
    "tipos_cuota": [ { "clave": "anual", "nombre": "Anual" } ]
  }
}
```

### Listar catálogo

`GET /api/v1/catalogos/municipios`

Catálogos disponibles: municipios, tipos-titulo, aldeas, ubicaciones-fisicas. Cada fila trae cuántos títulos la usan.

Parámetros de consulta (opcionales): `buscar` (ejemplo `ceiba`), `municipio_id` (solo aldeas).

### Crear en catálogo

`POST /api/v1/catalogos/aldeas`

Crea un registro. El nombre no se repite (en aldeas, no se repite dentro del mismo municipio). Las aldeas piden municipio_id.

```json
{ "nombre": "Aldea Nueva", "municipio_id": 1 }
```

### Editar en catálogo

`PUT /api/v1/catalogos/aldeas/1`

Cambia el nombre. Al renombrar, actualiza los títulos que usan ese valor.

```json
{ "nombre": "Aldea Nueva 2", "municipio_id": 1 }
```

### Eliminar de catálogo

`DELETE /api/v1/catalogos/aldeas/1`

Se rechaza con 409 si lo usan títulos (o, en municipios, si tiene aldeas).

## Beneficiarios

### Listar beneficiarios

`GET /api/v1/beneficiarios`

Lista paginada por nombre. Parámetros (opcionales): `buscar`, `tipo`, `per_page`.

### Crear beneficiario

`POST /api/v1/beneficiarios`

Solo el nombre es obligatorio. sexo: masculino o femenino. tipo: persona o empresa_campesina (por defecto persona). rtn: solo números y guiones, máximo 20.

```json
{
  "nombre": "Ana López",
  "identidad": "0101-1990-00002",
  "rtn": "01011990000021",
  "sexo": "femenino",
  "telefono": "9999-0000",
  "direccion": "Col. Centro",
  "tipo": "persona"
}
```

### Ver beneficiario

`GET /api/v1/beneficiarios/{id}`

Un beneficiario.

### Editar beneficiario

`PUT /api/v1/beneficiarios/{id}`

Solo se validan los campos que se envían.

```json
{ "telefono": "8888-1111" }
```

### Eliminar beneficiario

`DELETE /api/v1/beneficiarios/{id}`

Borrado suave. Responde 409 si tiene títulos.

### Estado de cuenta

`GET /api/v1/beneficiarios/{id}/estado-cuenta`

Órdenes con abonos y saldo, títulos sin orden y resumen de deuda del beneficiario.

## Títulos

### Listar títulos

`GET /api/v1/titulos`

Lista paginada, del más nuevo al más viejo.

Parámetros (opcionales): `buscar` (expediente o nombre), `municipio_id`, `tipo_titulo_id`, `anio`, `desde`, `hasta`, `estado`, `per_page` (máximo 100).

### Existencias

`GET /api/v1/titulos/existencias`

Solo títulos en_existencia, con totales de cantidad, hectáreas, valor de tierra y gastos de todo el filtro.

Parámetros (opcionales): `buscar`, `municipio_id`, `tipo_titulo_id`, `anio`, `desde`, `hasta`, `per_page`.

### Crear título

`POST /api/v1/titulos`

Obligatorios: expediente (único entre no borrados), beneficiario_id, municipio_id. Nace en_existencia. El estado no se puede mandar. fecha_emision no puede ser anterior a fecha_incoado. También acepta los datos de registro agrupados: registro_propiedad {numero, tomo, fecha} y registro_ina {numero, lista, rollo, fecha}.

```json
{
  "expediente": "EXP-001",
  "beneficiario_id": 1,
  "municipio_id": 1,
  "tipo_titulo_id": 1,
  "aldea": "Aldea Nueva",
  "area_has": 2.5,
  "fecha_incoado": "2020-03-10",
  "fecha_emision": "2021-05-20",
  "valor_tierra": 1000,
  "gastos_admon": 200,
  "ubicacion_fisica": "Archivo A",
  "observaciones": null,
  "reg_prop_numero": "123",
  "reg_prop_tomo": "5",
  "reg_prop_fecha": "2021-06-01",
  "ina_numero": "88",
  "ina_lista": "3",
  "ina_rollo": "2",
  "ina_fecha": "2021-05-25"
}
```

### Ver título

`GET /api/v1/titulos/{id}`

Un título con beneficiario, municipio y tipo.

### Editar título

`PUT /api/v1/titulos/{id}`

Solo se validan los campos enviados. No cambia el estado.

```json
{ "ubicacion_fisica": "Archivo B" }
```

### Anular título

`PATCH /api/v1/titulos/{id}/anular`

Exige motivo (máximo 500). Si ya estaba anulado responde 422.

```json
{ "motivo": "Registrado por error" }
```

## Instituto de la Propiedad

### Enviar títulos al IP

`POST /api/v1/ip/envios`

Envía de 1 a 200 títulos. Solo salen títulos en_existencia o pagado_no_entregado. Pasan a en_ip. Todo o nada.

```json
{
  "fecha": "2026-12-01",
  "referencia": "OF-2026-014",
  "responsable": "Laura Berganza",
  "observaciones": null,
  "titulos": [1, 2]
}
```

### Listar envíos

`GET /api/v1/ip/envios`

Envíos paginados. Parámetros (opcionales): `buscar` (referencia o responsable), `desde`, `hasta`, `per_page`.

### Ver envío

`GET /api/v1/ip/envios/{id}`

Un envío con sus títulos.

### Títulos que están en el IP

`GET /api/v1/ip/titulos`

Títulos pendientes de retorno, con días transcurridos. Parámetros (opcionales): `buscar`, `municipio_id`, `solo_pasados` (true o false), `plazo_dias`, `fecha_corte`, `per_page`.

### Registrar retorno

`POST /api/v1/ip/retornos`

Devuelve de 1 a 200 títulos. Cada uno vuelve a en_existencia, o a pagado_no_entregado si su orden ya está pagada.

```json
{ "fecha": "2026-12-05", "observaciones": null, "titulos": [1] }
```

### Historial de IP de un título

`GET /api/v1/titulos/{id}/historial-ip`

Envíos y retornos de un título.

## Cobros

### Cuentas bancarias

`GET /api/v1/cuentas-bancarias`

Las 3 cuentas de la boleta (valor_tierra, gastos_admon, otros_ingresos).

### Editar cuenta bancaria

`PUT /api/v1/cuentas-bancarias/{id}`

Cambia nombre, número de cuenta (números y guiones) o banco. El concepto no se cambia.

```json
{ "nombre": "Fondo de Tierras", "numero_cuenta": "11-222-33", "banco": "BANADESA" }
```

### Listar órdenes de ingreso

`GET /api/v1/ordenes-ingreso`

Lista paginada con lo abonado de cada una. Parámetros (opcionales): `buscar`, `estado` (pendiente, con_abonos, pagada, anulada), `titulo_id`, `beneficiario_id`, `desde`, `hasta`, `per_page`.

### Crear orden de ingreso

`POST /api/v1/ordenes-ingreso`

Todos los montos son obligatorios (máximo 2 decimales). forma_pago: contado o credito; a crédito exige num_cuotas (1 a 600) y tipo_cuota (anual, semestral, trimestral, mensual). Un título solo tiene una orden vigente. El total lo calcula el sistema.

```json
{
  "numero": "OI-001",
  "fecha": "2026-12-01",
  "titulo_id": 1,
  "valor_tierra": 1000,
  "gastos_admon": 200,
  "otros_ingresos": 0,
  "forma_pago": "contado",
  "num_cuotas": null,
  "tipo_cuota": null,
  "observaciones": null
}
```

### Ver orden de ingreso

`GET /api/v1/ordenes-ingreso/{id}`

Detalle con abonos y saldo después de cada abono.

### Anular orden

`PATCH /api/v1/ordenes-ingreso/{id}/anular`

Exige motivo. Solo si no tiene abonos vigentes.

```json
{ "motivo": "Error de digitación" }
```

### Boleta (datos)

`GET /api/v1/ordenes-ingreso/{id}/boleta`

Datos de la boleta BANADESA. Por defecto cobra lo que falta; con valor_tierra, gastos_admon u otros_ingresos cobra solo eso (sin pasar del saldo). No sirve en órdenes anuladas o pagadas. Parámetros (opcionales): `concepto`, `valor_tierra`, `gastos_admon`, `otros_ingresos`.

### Boleta (PDF)

`GET /api/v1/ordenes-ingreso/{id}/boleta-pdf`

Descarga la boleta en PDF con encabezado institucional.

### Tarjeta de control de pago (PDF)

`GET /api/v1/ordenes-ingreso/{id}/tarjeta-pdf`

Descarga la tarjeta en PDF. Parámetro opcional `formato`: vertical (por defecto) u horizontal.

### Listar abonos de una orden

`GET /api/v1/ordenes-ingreso/{id}/abonos`

Abonos con saldo después de cada uno y resumen (total, abonado, saldo).

### Registrar abono

`POST /api/v1/ordenes-ingreso/{id}/abonos`

numero_recibo único (un recibo anulado conserva su número). Los tres montos son obligatorios y no pueden pasar de lo que falta en cada concepto. No se abona en órdenes anuladas ni pagadas.

```json
{
  "numero_recibo": "R-1",
  "fecha": "2026-12-02",
  "valor_tierra": 400,
  "gastos_admon": 0,
  "otros_ingresos": 0,
  "forma_pago": "efectivo",
  "descripcion": "Primer abono"
}
```

### Anular abono

`PATCH /api/v1/abonos/{id}/anular`

Exige motivo. Se recalcula el estado de la orden y del título.

```json
{ "motivo": "Recibo mal digitado" }
```

## Deuda y mora

### Deuda total

`GET /api/v1/deuda/total`

Facturado, abonado y deuda por concepto, con y sin otros ingresos.

### Deuda por municipio

`GET /api/v1/deuda/por-municipio`

Lo mismo por municipio, con total general.

### Deuda por tipo de título

`GET /api/v1/deuda/por-tipo`

Lo mismo por tipo, con fila "Sin tipo".

### Libro diario

`GET /api/v1/libro-diario`

Un renglón por recibo, con totales de todo el filtro. Los anulados salen marcados y no suman. Parámetros (opcionales): `anio`, `desde`, `hasta`, `estado` (activo o anulado), `buscar`, `per_page`.

### Mora por orden

`GET /api/v1/mora`

Una fila por orden con saldo, ordenada de mayor a menor mora. Parámetros (opcionales): `fecha_corte`, `tipo` (persona o empresa_campesina), `rango` (menos_5, 5_10, 10_15, 15_20, vencidos, sin_fecha), `municipio_id`, `solo_en_mora`, `per_page`.

### Mora por antigüedad

`GET /api/v1/mora/antiguedad`

Tabla del Excel: individuales, empresas campesinas y total. Parámetro opcional: `fecha_corte`.

### Saldos a fecha de corte

`GET /api/v1/saldos-corte`

Foto de títulos, deuda y mora a una fecha. `fecha_corte` es obligatoria.

## Reportes

Seis reportes: `existencias`, `ordenes`, `abonos`, `deuda-municipio`, `deuda-tipo`, `mora-antiguedad`. Cada uno se ve en JSON, se descarga en PDF horizontal o en Excel, con los mismos filtros y las mismas cifras.

- `GET /api/v1/reportes/{reporte}` para ver en pantalla.
- `GET /api/v1/reportes/{reporte}/pdf` para descargar en PDF.
- `GET /api/v1/reportes/{reporte}/excel` para descargar en Excel.

Filtros opcionales por reporte:

| Reporte | Filtros |
|---|---|
| existencias | buscar, municipio_id, tipo_titulo_id, anio, desde, hasta |
| ordenes | buscar, estado (pendiente, con_abonos, pagada, anulada), desde, hasta |
| abonos | buscar, estado (activo, anulado), anio, desde, hasta |
| deuda-municipio | ninguno |
| deuda-tipo | ninguno |
| mora-antiguedad | fecha_corte |

## Importación

### Previsualizar Excel

`POST /api/v1/importaciones/inventario/previsualizar`

Sube el Excel (.xlsx o .xls, máximo 20 MB) como multipart/form-data con el campo `archivo`; `hoja` es opcional. No guarda nada: revisa fila por fila. Si no hay errores devuelve un token válido 30 minutos.

### Confirmar importación

`POST /api/v1/importaciones/inventario/confirmar`

Carga los títulos de la vista previa. `token` es el de la respuesta anterior (uuid).

```json
{ "token": "el-token-de-la-vista-previa" }
```

## Historial de cambios

### Historial general

`GET /api/v1/historial`

Quién cambió qué y cuándo, con valores anteriores. Solo lectura. Parámetros (opcionales): `modelo` (titulo, beneficiario, orden_ingreso, abono, envio_ip, envio_ip_titulo), `accion` (creado, modificado, anulado, eliminado, restaurado), `desde`, `hasta`, `per_page`.

### Historial de un registro

`GET /api/v1/historial/{modelo}/{id}`

Cambios de un registro. `modelo` es uno de los seis valores de arriba.

## Respaldos

### Listar copias

`GET /api/v1/respaldos`

Copias existentes, retención y hora automática.

```json
{
  "ok": true,
  "message": "OK",
  "data": {
    "retencion_dias": 14,
    "hora_automatica": "02:00",
    "copias": [
      { "archivo": "respaldo_20261201_020000.sql.gz", "fecha": "2026-12-01 02:00:00", "tamano_bytes": 20480, "tamano": "20.0 KB" }
    ]
  }
}
```

### Crear copia ahora

`POST /api/v1/respaldos`

Crea una copia de la base de datos y borra las que pasaron la retención. Responde 201.

```json
{
  "ok": true,
  "message": "Copia de seguridad creada.",
  "data": {
    "archivo": "respaldo_20261201_143000.sql.gz",
    "fecha": "2026-12-01 14:30:00",
    "tamano": "20.0 KB",
    "tamano_bytes": 20480,
    "tablas": 18,
    "filas": 540
  }
}
```

### Descargar copia

`GET /api/v1/respaldos/{archivo}`

Descarga el .sql.gz. Si no existe responde 404.