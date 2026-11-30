<style>
    @page { margin: {{ $margen ?? '28px' }}; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $fuente ?? '10px' }}; color: #1a1a1a; }
    table { width: 100%; border-collapse: collapse; }
    .encabezado { border-bottom: 2px solid #1B5276; margin-bottom: 8px; }
    .enc-img { width: 62px; text-align: center; vertical-align: middle; }
    .enc-img img { height: 52px; }
    .enc-texto { text-align: center; vertical-align: middle; }
    .enc-gobierno { font-size: 8px; text-transform: uppercase; color: #555; }
    .enc-nombre { font-size: 13px; font-weight: bold; color: #1B5276; text-transform: uppercase; }
    .enc-lema { font-size: 8px; font-style: italic; color: #555; }
    .titulo-doc { text-align: center; font-size: 12px; font-weight: bold; margin: 6px 0; text-transform: uppercase; }
    .etiqueta { font-weight: bold; text-transform: uppercase; font-size: 8px; color: #333; }
    .campo { border-bottom: 1px solid #777; padding: 2px 4px; }
    .datos td { padding: 3px 4px; vertical-align: bottom; }
    .tabla th { background: #e9ecef; border: 1px solid #999; padding: 3px; font-size: 8px; text-transform: uppercase; }
    .tabla td { border: 1px solid #999; padding: 3px; }
    .der { text-align: right; }
    .centro { text-align: center; }
    .anulado { color: #999; text-decoration: line-through; }
    .aviso { color: #E74C3C; font-weight: bold; text-align: center; margin: 4px 0; }
</style>