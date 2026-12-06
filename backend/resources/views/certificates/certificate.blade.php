<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Certificate of Completion - {{ $recipientName }}</title>
    <style>
        /* Official ATI-RTC XIII "Certificate of Completion" template, A4 landscape (297 × 210 mm). */
        @font-face { font-family: 'Roboto'; font-weight: normal; src: url('{{ resource_path('fonts/Roboto-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Roboto'; font-weight: 500; src: url('{{ resource_path('fonts/Roboto-Medium.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Roboto'; font-weight: bold; src: url('{{ resource_path('fonts/Roboto-Bold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Roboto'; font-weight: 900; src: url('{{ resource_path('fonts/Roboto-Black.ttf') }}') format('truetype'); }

        @page { margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: 'Roboto', 'DejaVu Sans', sans-serif; color: #222; width: 297mm; height: 210mm; position: relative; }

        .abs { position: absolute; }

        .logos { left: 13mm; top: 5.5mm; width: 88mm; }
        .agency { left: 108mm; top: 14mm; font-size: 12.5pt; line-height: 1.12; color: #2b2b2b; }
        .agency b { font-weight: bold; color: #1f1f1f; }

        .awards { left: 16mm; top: 51mm; font-size: 13pt; font-weight: 500; }
        .headline { left: 15mm; top: 56.5mm; font-size: 34pt; font-weight: 900; color: #3d8b40; letter-spacing: 0.2pt; white-space: nowrap; }
        .to { left: 16mm; top: 72.5mm; font-size: 13pt; font-weight: 500; }

        .name { left: 16mm; top: 84mm; width: 215mm; font-size: {{ $nameFontSize }}pt; font-weight: bold; color: #262626; line-height: 1.1; }

        /* Body, date and signatory flow as one block so a long training title pushes them down instead of overlapping. */
        .content { left: 16mm; top: {{ $bodyTop }}mm; width: 210mm; }
        .body-text { font-size: {{ $bodyFontSize }}pt; line-height: 1.16; color: #333; margin: 0; }
        .body-text b { font-weight: 500; color: #262626; }
        .given { font-size: 15pt; color: #333; margin: {{ $compact ? '2.5mm' : '4.5mm' }} 0 0 0; }
        .given sup { font-size: 9pt; }
        .sign-block { position: relative; margin-top: {{ $signatureDataUri ? '1mm' : ($compact ? '4mm' : '7mm') }}; }
        .signature { height: 15mm; margin: 0 0 -6mm 12mm; display: block; }
        .signatory { font-size: 15pt; font-weight: bold; color: #1f1f1f; }
        .signatory-title { font-size: 10.5pt; color: #444; margin-top: 0.5mm; }

        .catalyst { left: 16mm; top: 167mm; width: 33mm; }

        .verify { right: 18mm; top: 118mm; width: 46mm; text-align: center; }
        .verify img { width: 40mm; height: 40mm; }
        .verify .label { font-size: 8.5pt; font-weight: bold; color: #3d8b40; letter-spacing: 0.6pt; text-transform: uppercase; margin-top: 0.5mm; }
        .verify .number { font-size: 8pt; color: #444; margin-top: 0.6mm; }
        .verify .url { font-size: 6.5pt; color: #777; margin-top: 0.4mm; }

        /* TMIS code block, bottom-right as on ATI's own certificates. */
        .tmis { right: 18mm; top: 173mm; width: 80mm; text-align: right; font-size: 7.5pt; color: #333; line-height: 1.35; }
        .band { left: 2.5mm; top: 184.5mm; width: 276mm; }
    </style>
</head>
<body>
    <img class="abs logos" src="{{ public_path('images/certificate/logos.png') }}" alt="">
    <div class="abs agency">
        Republic of the Philippines<br>
        Department of Agriculture<br>
        <b>AGRICULTURAL TRAINING INSTITUTE</b><br>
        <b>REGIONAL TRAINING CENTER XIII</b><br>
        Los Angeles, Butuan City
    </div>

    <div class="abs awards">Awards this</div>
    <div class="abs headline">CERTIFICATE OF COMPLETION</div>
    <div class="abs to">to</div>

    <div class="abs name">{{ $recipientName }}</div>

    <div class="abs content">
        <p class="body-text">
            for satisfactorily completing the <b>{{ $trainingProgram->name }}</b>{{ $scheduleText }} at {{ $venueText }}.
        </p>
        <p class="given">Given this {{ $givenDay }}<sup>{{ $givenSuffix }}</sup> day of {{ $givenMonthYear }}.</p>
        <div class="sign-block">
            @if ($signatureDataUri)
                <img class="signature" src="{{ $signatureDataUri }}" alt="">
            @endif
            <div class="signatory">{{ $signatoryName }}</div>
            <div class="signatory-title">{{ $signatoryTitle }}</div>
        </div>
    </div>

    <img class="abs catalyst" src="{{ public_path('images/certificate/catalyst.png') }}" alt="">

    <div class="abs verify">
        <img src="{{ $qrDataUri }}" alt="">
        <div class="label">Scan to verify</div>
        <div class="number">No. {{ $certificate->certificate_number }}</div>
        <div class="url">{{ $verifyHost }}/verify</div>
    </div>

    @if ($tmisCode)
        <div class="abs tmis">TMIS Code: {{ $tmisCode }}<br>Date of Issuance: {{ $issuanceDate }}</div>
    @endif

    <img class="abs band" src="{{ public_path('images/certificate/band.png') }}" alt="">
</body>
</html>
