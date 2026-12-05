<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>INA-Gestión Agraria</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=ina-emblema">
    @vite(['resources/js/app.js'])
</head>
<body>
    <div id="inventario" data-preview="{{ $preview ? 'true' : 'false' }}"></div>
</body>
</html>
