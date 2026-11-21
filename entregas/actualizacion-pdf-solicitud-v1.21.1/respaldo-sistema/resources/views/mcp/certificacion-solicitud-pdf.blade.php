<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 10mm 10mm 15mm
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9pt
        }

        table {
            border-collapse: collapse;
            width: 190mm
        }

        td {
            vertical-align: top
        }

        thead {
            display: table-header-group
        }

        tr {
            page-break-inside: avoid
        }

        .cliente td {
            border: 0.3mm solid #000;
            padding: 2mm
        }

        .campos {
            width: 186mm;
            margin-left: 4mm;
            margin-bottom: 10mm
        }

        .campos td {
            padding-bottom: 2mm
        }

        .label {
            width: 54mm;
            font-weight: bold
        }

        .sep {
            width: 4mm
        }

        .valor {
            width: 128mm;
            overflow-wrap: break-word
        }

        h1 {
            font-size: 11pt;
            text-align: center;
            text-decoration: underline;
            margin: 10mm 0 6mm
        }

        h2 {
            font-size: 10.5pt
        }

        h3 {
            font-size: 11pt;
            border-bottom: 0.2mm solid #aaa;
            margin-left: 4mm;
            page-break-after: avoid
        }
    </style>
</head>

<body>
    <table>
        <tr>
            <!-- <td>@if(is_file(public_path(config('certificacion_pdf.logo'))))<img
            src="{{ public_path(config('certificacion_pdf.logo')) }}" style="width:60mm;height:20mm">@endif</td> -->
            <td>
                @if(!empty($logoBase64))
                    <img src="{{ $logoBase64 }}" style="width:60mm;height:20mm;" alt="Logo Balinsa">
                @endif
            </td>
            <td style="text-align:right;line-height:5mm">
                {{ config('certificacion_pdf.direccion') }}<br>{{ config('certificacion_pdf.telefono') }}<br>{{ config('certificacion_pdf.correo') }}<br>{{ config('certificacion_pdf.ruc') }}
            </td>
        </tr>
    </table>
    <h1>{{ config('certificacion_pdf.titulo') }}</h1>
    <h2>Fecha de Emisión del Solicitante: {{ $fecha }}</h2>
    <table class="cliente">
        <tr>
            <td><b>DATOS DEL CLIENTE</b></td>
        </tr>
        <tr>
            <td>
                <p><b>SOLICITANTE: {{ $general['razonSocial'] }}</b></p>
                <p><b>RUC: {{ $general['numeroDocumento'] }}</b></p>
                <p><b>DIRECCIÓN: {{ $general['direccionCertificado'] }}</b></p>
                <p><b>CANTIDAD DE INSTRUMENTOS: {{ $cantidad }}</b></p>
            </td>
        </tr>
    </table>
    <h2>INFORMACIÓN DE INSTRUMENTOS</h2>@foreach($instrumentos as $n => $i)
        <h3>Instrumento {{ $n + 1 }}: {{ $i['tipo'] }}</h3>
        <table class="campos">@foreach($i['campos'] as $label => $value)
            <tr>
                <td class="label">{{ $label }}</td>
                <td class="sep">:</td>
                <td class="valor">{{ $value }}</td>
        </tr>@endforeach
    </table>@endforeach
</body>

</html>