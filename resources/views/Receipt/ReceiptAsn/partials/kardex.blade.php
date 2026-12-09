<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Kardex de recepción de vale - {{ $receipt->shipmentid }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 12mm;
        }

        body {
            margin: 0;
            font-family: Helvetica, Arial, sans-serif;
            font-size: 8.5pt;
            font-weight: 400;
            line-height: 1.25;
            color: #252b32;
        }

        table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            border-spacing: 0;
        }

        th, td {
            padding: 1.8mm 2mm;
            border: 0.2mm solid #c9cfd6;
            vertical-align: middle;
            word-wrap: break-word;
        }

        tr {
            page-break-inside: avoid;
        }

        .document-header th, .document-header td {
            padding: 2mm 0 4mm;
            border: 0;
        }

        .document-header {
            margin-bottom: 5mm;
            border-bottom: 0.5mm solid #39434f;
            page-break-inside: avoid;
        }

        .logo-cell {
            width: 20%;
            text-align: left;
        }

        .logo {
            width: 27mm;
            height: auto;
        }

        .document-title {
            width: 55%;
            text-align: center;
            font-size: 11.5pt;
        }

        .folio-cell {
            width: 25%;
            text-align: right;
            font-size: 8pt;
            color: #59636e;
        }

        .folio-number {
            margin-top: 1mm;
            font-size: 11pt;
            font-weight: bold;
            color: #252b32;
        }

        .receipt-details {
            margin-top: 0;
        }

        .receipt-details th {
            width: 16%;
            text-align: left;
            background-color: #f2f4f6;
        }

        .section-title {
            margin: 5mm 0 2mm;
            padding: 0 0 1.5mm;
            border-bottom: 0.4mm solid #39434f;
            text-align: left;
            font-size: 9.5pt;
            page-break-after: avoid;
        }

        .download-details thead {
            display: table-header-group;
        }

        .download-details th {
            text-align: center;
            padding: 2mm 1.5mm;
            font-size: 7.5pt;
            background-color: #e9edf1;
        }

        .type-column {
            width: 13%;
        }

        .code-column {
            width: 11%;
        }

        .description-column {
            width: 44%;
        }

        .quantity-column {
            width: 16%;
        }

        .download-details td {
            padding: 1.7mm 1.5mm;
            font-size: 7.5pt;
        }

        .download-details tbody tr:nth-child(even) {
            background-color: #f7f8fa;
        }

        .verified-quantity {
            text-align: right;
        }

        .empty-details {
            text-align: center;
        }

        .signatures {
            margin-top: 14mm;
            page-break-inside: avoid;
        }

        .signatures td {
            width: 33.33%;
            padding: 0 3mm;
            border: 0;
            text-align: center;
            vertical-align: top;
            font-size: 8pt;
        }

        .signature-line {
            padding-top: 2mm;
            border-top: 0.2mm solid #59636e;
        }

        .document-notice {
            margin: 6mm 0 0;
            padding-top: 3mm;
            border-top: 0.2mm solid #dce0e5;
            text-align: center;
            font-size: 6.5pt;
            color: #68727d;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <table class="document-header">
        <tbody>
            <tr>
                <td class="logo-cell">
                    <img class="logo" src="{{ public_path('img/taxion-logistic.png') }}" alt="Traxion Logistics">
                </td>
                <th class="document-title">CHECK LIST DE DESCARGA</th>
                <td class="folio-cell">
                    Folio de Unidad:
                    <div class="folio-number">{{ $receipt->folio?->id }}</div>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="receipt-details">
        <tbody>
            <tr>
                <th scope="row">Embarque</th>
                <td>{{ $receipt->shipmentid }}</td>
            </tr>
            <tr>
                <th scope="row">Ruta</th>
                <td>{{ $receipt->provider?->providerid }} - {{ $receipt->provider?->name }}</td>
            </tr>
            <tr>
                <th scope="row">Operador</th>
                <td>{{ $receipt->operator?->barcode }} - {{ $receipt->operator?->name }}</td>
            </tr>
        </tbody>
    </table>

    <h2 class="section-title">Datos de la descarga</h2>
    <table class="download-details">
        <thead>
            <tr>
                <th scope="col" class="type-column">Tipo</th>
                <th scope="col" class="code-column">Clave</th>
                <th scope="col" class="description-column">Descripción</th>
                <th scope="col" class="quantity-column">Cantidad rotativa</th>
                <th scope="col" class="quantity-column">Cantidad definitiva</th>
            </tr>
        </thead>
        <tbody>
            @forelse($verificationLines as $line)
                <tr>
                    <td>{{ $line['Source'] }}</td>
                    <td>{{ $line['PartNumberCode'] }}</td>
                    <td>{{ $line['Description'] }}</td>
                    <td class="verified-quantity">{{ $line['VerifiedRotary'] }}</td>
                    <td class="verified-quantity">{{ $line['VerifiedDefinitive'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty-details" colspan="5">No hay productos para verificar en este vale de recepción.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="signatures">
        <tbody>
            <tr>
                <td>
                    <div class="signature-line">Nombre y Firma<br>VERIFICADOR TRAXION :</div>
                </td>
                <td>
                    <div class="signature-line">Nombre y Firma<br>OPERADOR DE RUTA :</div>
                </td>
                <td>
                    <div class="signature-line">Nombre y Firma<br>VERIFICADOR LALA</div>
                </td>
            </tr>
        </tbody>
    </table>

    <p class="document-notice">
        Este documento es propiedad de Almacenaje y Distribución Avior S.A de C.V., queda prohibida su reproducción total o parcial.
    </p>
</body>
</html>
