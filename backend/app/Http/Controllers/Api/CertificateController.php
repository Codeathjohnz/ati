<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\TraineeProfile;
use App\Models\TrainingProgram;
use App\Services\CertificateService;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    private function resolveOwnTrainee(Request $request): TraineeProfile
    {
        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee, 404, 'No trainee profile linked to this account.');

        return $trainee;
    }

    /** Trainee: their own certificate for this program, issuing it now if they just became eligible. */
    public function mine(Request $request, TrainingProgram $trainingProgram, CertificateService $service)
    {
        $this->requireTmisCode($trainingProgram);

        return $this->respondWith($service->ensureIssued($this->resolveOwnTrainee($request), $trainingProgram));
    }

    /** Officer/Admin: a specific trainee's certificate for this program. */
    public function forTrainee(TraineeProfile $trainee, TrainingProgram $trainingProgram, CertificateService $service)
    {
        $this->requireTmisCode($trainingProgram);

        return $this->respondWith($service->ensureIssued($trainee, $trainingProgram));
    }

    public function downloadMine(Request $request, TrainingProgram $trainingProgram, CertificateService $service)
    {
        return $this->downloadFor($this->resolveOwnTrainee($request), $trainingProgram, $service);
    }

    public function download(TraineeProfile $trainee, TrainingProgram $trainingProgram, CertificateService $service)
    {
        return $this->downloadFor($trainee, $trainingProgram, $service);
    }

    /** Public — no auth. What a QR scan (or anyone with the certificate number) lands on. */
    public function verify(string $certificateNumber)
    {
        $certificate = Certificate::with(['trainee', 'trainingProgram'])->where('certificate_number', $certificateNumber)->first();

        if (! $certificate) {
            return response()->json(['valid' => false], 404);
        }

        return response()->json([
            'valid' => true,
            'certificate_number' => $certificate->certificate_number,
            'trainee_name' => $certificate->trainee->full_name,
            'training_program_name' => $certificate->trainingProgram?->name,
            'training_start_date' => $certificate->trainingProgram?->start_date?->toDateString(),
            'training_end_date' => $certificate->trainingProgram?->end_date?->toDateString(),
            'venue' => $certificate->trainingProgram?->venue ?: config('certificates.default_venue'),
            'issued_by' => 'Agricultural Training Institute – Regional Training Center XIII',
            // The Date of Issuance printed on the certificate (the training's last day), so the two always agree.
            'issued_at' => ($certificate->trainingProgram?->end_date ?? $certificate->trainingProgram?->start_date ?? $certificate->issued_at)->toDateString(),
            'tmis_code' => $certificate->trainingProgram?->tmis_code,
            'chain_levels' => $certificate->chain_levels,
        ]);
    }

    /**
     * A certificate is only valid with the training's TMIS code (from ATI's
     * TMIS) printed on it, so nothing is issued or downloaded until the
     * Project Officer has entered it.
     */
    private function requireTmisCode(TrainingProgram $program): void
    {
        abort_unless(
            filled($program->tmis_code),
            422,
            "This training's TMIS code hasn't been entered by the Project Officer yet — your certificate will be available once it is."
        );
    }

    private function respondWith(?Certificate $certificate)
    {
        if (! $certificate) {
            return response()->json(['message' => 'Not every step of this training is complete yet.'], 404);
        }

        return response()->json($certificate);
    }

    /**
     * The wording and layout values for the official ATI-RTC XIII template:
     * the name styled as on the template ("Dether John J. Olaguir"), the
     * training's dates and venue, the "Given this 15th day of June 2026"
     * line, and vertical positions that make room for long names/titles.
     */
    private function certificateText(TraineeProfile $trainee, TrainingProgram $program, Certificate $certificate): array
    {
        $middleInitial = $trainee->middle_name ? mb_strtoupper(mb_substr(trim($trainee->middle_name), 0, 1)).'.' : null;
        $recipientName = trim(implode(' ', array_filter([$trainee->first_name, $middleInitial, $trainee->last_name])));
        if ($trainee->suffix) {
            $recipientName .= ' '.trim($trainee->suffix);
        }

        $start = $program->start_date;
        $end = $program->end_date ?? $start;
        $scheduleText = '';
        if ($start) {
            $scheduleText = match (true) {
                $start->isSameDay($end) => ' held on '.$start->format('F j, Y'),
                $start->isSameMonth($end) => ' held on '.$start->format('F j').'–'.$end->format('j, Y'),
                $start->isSameYear($end) => ' held on '.$start->format('F j').' – '.$end->format('F j, Y'),
                default => ' held on '.$start->format('F j, Y').' – '.$end->format('F j, Y'),
            };
        }

        $given = $end ?? $certificate->issued_at;
        $day = (int) $given->format('j');
        $suffix = in_array($day, [11, 12, 13], true) ? 'th' : match ($day % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

        $signaturePath = config('certificates.signature_path');
        $signatureDataUri = $signaturePath && is_file($signaturePath)
            ? 'data:image/png;base64,'.base64_encode(file_get_contents($signaturePath))
            : null;

        // Layout: ~34 characters of name fit one line at 30pt; body ≈ 80 characters per line at 15pt.
        $nameFontSize = mb_strlen($recipientName) > 34 ? 25 : 30;
        $nameLines = mb_strlen($recipientName) > 44 ? 2 : 1;
        // "at the Agricultural Training Institute – …" vs "at Prosperidad, Agusan del Sur".
        $venueText = $program->venue ?: 'the '.config('certificates.default_venue');
        $bodyChars = mb_strlen('for satisfactorily completing the '.$program->name.$scheduleText.' at '.$venueText.'.');
        // Very long titles step the body down a size so the signatory still clears the CATALYST mark.
        $bodyFontSize = $bodyChars > 300 ? 12.5 : ($bodyChars > 220 ? 13.5 : 15);
        $bodyTop = 103 + ($nameLines - 1) * 10;

        return [
            'recipientName' => $recipientName,
            'scheduleText' => $scheduleText,
            'venueText' => $venueText,
            'givenDay' => $day,
            'givenSuffix' => $suffix,
            'givenMonthYear' => $given->format('F Y'),
            'signatoryName' => config('certificates.signatory_name'),
            'signatoryTitle' => config('certificates.signatory_title'),
            'signatureDataUri' => $signatureDataUri,
            'nameFontSize' => $nameFontSize,
            'bodyTop' => $bodyTop,
            'bodyFontSize' => $bodyFontSize,
            'compact' => $bodyChars > 220,
            'tmisCode' => $program->tmis_code,
            // Same date as the "Given this … day of …" line.
            'issuanceDate' => $given->format('F j, Y'),
        ];
    }

    private function downloadFor(TraineeProfile $trainee, TrainingProgram $trainingProgram, CertificateService $service)
    {
        $this->requireTmisCode($trainingProgram);
        $certificate = $service->ensureIssued($trainee, $trainingProgram);
        abort_unless($certificate, 404, 'Not every step of this training is complete yet.');

        $verifyUrl = rtrim(config('app.frontend_url'), '/')."/verify/{$certificate->certificate_number}";

        $qr = (new Builder(
            writer: new PngWriter(),
            data: $verifyUrl,
            size: 220,
            margin: 8,
        ))->build();

        $pdf = Pdf::loadView('certificates.certificate', [
            'trainee' => $trainee,
            'trainingProgram' => $trainingProgram,
            'certificate' => $certificate,
            'qrDataUri' => $qr->getDataUri(),
            'verifyUrl' => $verifyUrl,
            'verifyHost' => preg_replace('#^https?://#', '', rtrim(config('app.frontend_url'), '/')),
            ...$this->certificateText($trainee, $trainingProgram, $certificate),
        ])->setPaper('a4', 'landscape');

        return $pdf->download("certificate-{$certificate->certificate_number}.pdf");
    }
}
