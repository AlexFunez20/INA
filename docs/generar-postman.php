<?php
// Genera docs/INA.postman_collection.json. Uso: php docs/generar-postman.php
// Cada fila: carpeta, nombre, método, ruta, cuerpo JSON (o 'form'), variable que guarda del resultado, 1 si no pide token.
$peticiones = [
    ['Sesión', 'Ping', 'GET', 'ping', null, null, 1],
    ['Sesión', 'Iniciar sesión', 'POST', 'auth/login', '{"email":"admin@ina.hn","password":"su-contraseña"}', 'token', 1],
    ['Sesión', 'Datos de la sesión', 'GET', 'auth/me', null, null, 0],
    ['Sesión', 'Cerrar sesión', 'POST', 'auth/logout', null, null, 0],
    ['Sesión', 'Cambiar contraseña', 'PUT', 'auth/password', '{"password_actual":"actual","password":"nueva-contraseña","password_confirmation":"nueva-contraseña"}', null, 0],
    ['Panel', 'Panel de resumen', 'GET', 'panel', null, null, 0],
    ['Catálogos', 'Municipios (lista simple)', 'GET', 'municipios', null, null, 0],
    ['Catálogos', 'Tipos de título (lista simple)', 'GET', 'tipos-titulo', null, null, 0],
    ['Catálogos', 'Formas de pago y tipos de cuota', 'GET', 'catalogos/formas-pago', null, null, 0],
    ['Catálogos', 'Listar catálogo', 'GET', 'catalogos/municipios', null, null, 0],
    ['Catálogos', 'Crear en catálogo', 'POST', 'catalogos/aldeas', '{"nombre":"Aldea Nueva","municipio_id":1}', null, 0],
    ['Catálogos', 'Editar en catálogo', 'PUT', 'catalogos/aldeas/1', '{"nombre":"Aldea Nueva 2","municipio_id":1}', null, 0],
    ['Catálogos', 'Eliminar de catálogo', 'DELETE', 'catalogos/aldeas/1', null, null, 0],
    ['Beneficiarios', 'Listar beneficiarios', 'GET', 'beneficiarios', null, null, 0],
    ['Beneficiarios', 'Crear beneficiario', 'POST', 'beneficiarios', '{"nombre":"Ana López","identidad":"0101-1990-00002","rtn":"01011990000021","sexo":"femenino","telefono":"9999-0000","direccion":"Col. Centro","tipo":"persona"}', 'beneficiario_id', 0],
    ['Beneficiarios', 'Ver beneficiario', 'GET', 'beneficiarios/{{beneficiario_id}}', null, null, 0],
    ['Beneficiarios', 'Editar beneficiario', 'PUT', 'beneficiarios/{{beneficiario_id}}', '{"telefono":"8888-1111"}', null, 0],
    ['Beneficiarios', 'Eliminar beneficiario', 'DELETE', 'beneficiarios/{{beneficiario_id}}', null, null, 0],
    ['Beneficiarios', 'Estado de cuenta', 'GET', 'beneficiarios/{{beneficiario_id}}/estado-cuenta', null, null, 0],
    ['Títulos', 'Listar títulos', 'GET', 'titulos', null, null, 0],
    ['Títulos', 'Existencias', 'GET', 'titulos/existencias', null, null, 0],
    ['Títulos', 'Crear título', 'POST', 'titulos', '{"expediente":"EXP-001","beneficiario_id":1,"municipio_id":1,"tipo_titulo_id":1,"aldea":"Aldea Nueva","area_has":2.5,"fecha_incoado":"2020-03-10","fecha_emision":"2021-05-20","valor_tierra":1000,"gastos_admon":200,"ubicacion_fisica":"Archivo A","observaciones":null,"reg_prop_numero":"123","reg_prop_tomo":"5","reg_prop_fecha":"2021-06-01","ina_numero":"88","ina_lista":"3","ina_rollo":"2","ina_fecha":"2021-05-25"}', 'titulo_id', 0],
    ['Títulos', 'Ver título', 'GET', 'titulos/{{titulo_id}}', null, null, 0],
    ['Títulos', 'Editar título', 'PUT', 'titulos/{{titulo_id}}', '{"ubicacion_fisica":"Archivo B"}', null, 0],
    ['Títulos', 'Anular título', 'PATCH', 'titulos/{{titulo_id}}/anular', '{"motivo":"Registrado por error"}', null, 0],
    ['Instituto de la Propiedad', 'Enviar títulos al IP', 'POST', 'ip/envios', '{"fecha":"2026-12-01","referencia":"OF-2026-014","responsable":"Laura Berganza","observaciones":null,"titulos":[1,2]}', 'envio_id', 0],
    ['Instituto de la Propiedad', 'Listar envíos', 'GET', 'ip/envios', null, null, 0],
    ['Instituto de la Propiedad', 'Ver envío', 'GET', 'ip/envios/{{envio_id}}', null, null, 0],
    ['Instituto de la Propiedad', 'Títulos que están en el IP', 'GET', 'ip/titulos', null, null, 0],
    ['Instituto de la Propiedad', 'Registrar retorno', 'POST', 'ip/retornos', '{"fecha":"2026-12-05","observaciones":null,"titulos":[1]}', null, 0],
    ['Instituto de la Propiedad', 'Historial de IP de un título', 'GET', 'titulos/{{titulo_id}}/historial-ip', null, null, 0],
    ['Cobros', 'Cuentas bancarias', 'GET', 'cuentas-bancarias', null, null, 0],
    ['Cobros', 'Editar cuenta bancaria', 'PUT', 'cuentas-bancarias/1', '{"nombre":"Fondo de Tierras","numero_cuenta":"11-222-33","banco":"BANADESA"}', null, 0],
    ['Cobros', 'Listar órdenes de ingreso', 'GET', 'ordenes-ingreso', null, null, 0],
    ['Cobros', 'Crear orden de ingreso', 'POST', 'ordenes-ingreso', '{"numero":"OI-001","fecha":"2026-12-01","titulo_id":1,"valor_tierra":1000,"gastos_admon":200,"otros_ingresos":0,"forma_pago":"contado","num_cuotas":null,"tipo_cuota":null,"observaciones":null}', 'orden_id', 0],
    ['Cobros', 'Ver orden de ingreso', 'GET', 'ordenes-ingreso/{{orden_id}}', null, null, 0],
    ['Cobros', 'Anular orden', 'PATCH', 'ordenes-ingreso/{{orden_id}}/anular', '{"motivo":"Error de digitación"}', null, 0],
    ['Cobros', 'Boleta (datos)', 'GET', 'ordenes-ingreso/{{orden_id}}/boleta', null, null, 0],
    ['Cobros', 'Boleta (PDF)', 'GET', 'ordenes-ingreso/{{orden_id}}/boleta-pdf', null, null, 0],
    ['Cobros', 'Tarjeta de control de pago (PDF)', 'GET', 'ordenes-ingreso/{{orden_id}}/tarjeta-pdf', null, null, 0],
    ['Cobros', 'Listar abonos de una orden', 'GET', 'ordenes-ingreso/{{orden_id}}/abonos', null, null, 0],
    ['Cobros', 'Registrar abono', 'POST', 'ordenes-ingreso/{{orden_id}}/abonos', '{"numero_recibo":"R-1","fecha":"2026-12-02","valor_tierra":400,"gastos_admon":0,"otros_ingresos":0,"forma_pago":"efectivo","descripcion":"Primer abono"}', 'abono_id', 0],
    ['Cobros', 'Anular abono', 'PATCH', 'abonos/{{abono_id}}/anular', '{"motivo":"Recibo mal digitado"}', null, 0],
    ['Deuda y mora', 'Deuda total', 'GET', 'deuda/total', null, null, 0],
    ['Deuda y mora', 'Deuda por municipio', 'GET', 'deuda/por-municipio', null, null, 0],
    ['Deuda y mora', 'Deuda por tipo de título', 'GET', 'deuda/por-tipo', null, null, 0],
    ['Deuda y mora', 'Libro diario', 'GET', 'libro-diario', null, null, 0],
    ['Deuda y mora', 'Mora por orden', 'GET', 'mora', null, null, 0],
    ['Deuda y mora', 'Mora por antigüedad', 'GET', 'mora/antiguedad', null, null, 0],
    ['Deuda y mora', 'Saldos a fecha de corte', 'GET', 'saldos-corte', null, null, 0],
    ['Reportes', 'Reporte existencias (JSON)', 'GET', 'reportes/existencias', null, null, 0],
    ['Reportes', 'Reporte existencias (PDF)', 'GET', 'reportes/existencias/pdf', null, null, 0],
    ['Reportes', 'Reporte existencias (Excel)', 'GET', 'reportes/existencias/excel', null, null, 0],
    ['Reportes', 'Reporte ordenes (JSON)', 'GET', 'reportes/ordenes', null, null, 0],
    ['Reportes', 'Reporte ordenes (PDF)', 'GET', 'reportes/ordenes/pdf', null, null, 0],
    ['Reportes', 'Reporte ordenes (Excel)', 'GET', 'reportes/ordenes/excel', null, null, 0],
    ['Reportes', 'Reporte abonos (JSON)', 'GET', 'reportes/abonos', null, null, 0],
    ['Reportes', 'Reporte abonos (PDF)', 'GET', 'reportes/abonos/pdf', null, null, 0],
    ['Reportes', 'Reporte abonos (Excel)', 'GET', 'reportes/abonos/excel', null, null, 0],
    ['Reportes', 'Reporte deuda-municipio (JSON)', 'GET', 'reportes/deuda-municipio', null, null, 0],
    ['Reportes', 'Reporte deuda-municipio (PDF)', 'GET', 'reportes/deuda-municipio/pdf', null, null, 0],
    ['Reportes', 'Reporte deuda-municipio (Excel)', 'GET', 'reportes/deuda-municipio/excel', null, null, 0],
    ['Reportes', 'Reporte deuda-tipo (JSON)', 'GET', 'reportes/deuda-tipo', null, null, 0],
    ['Reportes', 'Reporte deuda-tipo (PDF)', 'GET', 'reportes/deuda-tipo/pdf', null, null, 0],
    ['Reportes', 'Reporte deuda-tipo (Excel)', 'GET', 'reportes/deuda-tipo/excel', null, null, 0],
    ['Reportes', 'Reporte mora-antiguedad (JSON)', 'GET', 'reportes/mora-antiguedad', null, null, 0],
    ['Reportes', 'Reporte mora-antiguedad (PDF)', 'GET', 'reportes/mora-antiguedad/pdf', null, null, 0],
    ['Reportes', 'Reporte mora-antiguedad (Excel)', 'GET', 'reportes/mora-antiguedad/excel', null, null, 0],
    ['Importación', 'Previsualizar Excel', 'POST', 'importaciones/inventario/previsualizar', 'form', 'token_importacion', 0],
    ['Importación', 'Confirmar importación', 'POST', 'importaciones/inventario/confirmar', '{"token":"{{token_importacion}}"}', null, 0],
    ['Historial de cambios', 'Historial general', 'GET', 'historial', null, null, 0],
    ['Historial de cambios', 'Historial de un registro', 'GET', 'historial/titulo/{{titulo_id}}', null, null, 0],
    ['Respaldos', 'Listar copias', 'GET', 'respaldos', null, null, 0],
    ['Respaldos', 'Crear copia ahora', 'POST', 'respaldos', null, 'respaldo_archivo', 0],
    ['Respaldos', 'Descargar copia', 'GET', 'respaldos/{{respaldo_archivo}}', null, null, 0],
];

$guardar = fn (string $var, string $campo) => [[
    'listen' => 'test',
    'script' => ['type' => 'text/javascript', 'exec' => [
        'const j = pm.response.json();',
        "if (j.data && j.data.$campo) { pm.collectionVariables.set('$var', j.data.$campo); }",
    ]],
]];

$carpetas = [];
foreach ($peticiones as [$carpeta, $nombre, $metodo, $ruta, $cuerpo, $var, $publica]) {
    $cabeceras = [['key' => 'Accept', 'value' => 'application/json']];
    $req = [
        'method' => $metodo,
        'header' => &$cabeceras,
        'url' => ['raw' => '{{base_url}}/'.$ruta, 'host' => ['{{base_url}}'], 'path' => explode('/', $ruta)],
    ];
    if ($publica) {
        $req['auth'] = ['type' => 'noauth'];
    }
    if ($cuerpo === 'form') {
        $req['body'] = ['mode' => 'formdata', 'formdata' => [
            ['key' => 'archivo', 'type' => 'file', 'src' => []],
            ['key' => 'hoja', 'type' => 'text', 'value' => '', 'disabled' => true],
        ]];
    } elseif ($cuerpo !== null) {
        $cabeceras[] = ['key' => 'Content-Type', 'value' => 'application/json'];
        $req['body'] = ['mode' => 'raw', 'raw' => json_encode(json_decode($cuerpo), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'options' => ['raw' => ['language' => 'json']]];
    }
    $item = ['name' => $nombre, 'request' => $req];
    if ($var) {
        $item['event'] = $guardar($var, $var === 'token' ? 'token' : ($var === 'respaldo_archivo' ? 'archivo' : ($var === 'token_importacion' ? 'token' : 'id')));
    }
    $carpetas[$carpeta][] = $item;
    unset($cabeceras);
}

$variables = ['base_url' => 'http://localhost:8000/api/v1', 'token' => '', 'beneficiario_id' => '1', 'titulo_id' => '1',
    'envio_id' => '1', 'orden_id' => '1', 'abono_id' => '1', 'respaldo_archivo' => 'respaldo_20260101_020000.sql.gz', 'token_importacion' => ''];

$coleccion = [
    'info' => [
        'name' => 'API INA - Sistema de Títulos',
        'description' => 'Colección de la API del INA. Ejecuta primero Sesión > Iniciar sesión.',
        'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    ],
    'auth' => ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]],
    'variable' => array_map(fn ($k, $v) => ['key' => $k, 'value' => $v], array_keys($variables), $variables),
    'item' => array_map(fn ($n, $items) => ['name' => $n, 'item' => $items], array_keys($carpetas), $carpetas),
];

file_put_contents(__DIR__.'/INA.postman_collection.json', json_encode($coleccion, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo count($peticiones)." peticiones en ".count($carpetas)." carpetas.\n";