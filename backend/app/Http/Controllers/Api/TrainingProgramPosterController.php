<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\TrainingProgram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A training's poster: uploaded by an officer, shown to trainees on the
 * Upcoming Trainings cards and the QR sign-up page. Re-encoded on upload to
 * at most 1600 px as a JPEG — trainees mostly browse on mobile data, and it
 * also strips whatever metadata the original file carried.
 */
class TrainingProgramPosterController extends Controller
{
    private const DISK = 'local';

    private const MAX_EDGE = 1600;

    public function store(Request $request, TrainingProgram $trainingProgram)
    {
        $request->validate([
            'poster' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'poster.max' => 'The poster must be 10 MB or smaller.',
            'poster.mimes' => 'Upload a JPG, PNG or WebP image.',
        ]);

        $jpeg = $this->normalize($request->file('poster')->getRealPath());
        abort_unless($jpeg, 422, 'That image could not be read. Try saving it as a JPG or PNG.');

        $path = "posters/{$trainingProgram->id}-".Str::random(12).'.jpg';
        Storage::disk(self::DISK)->put($path, $jpeg);

        $old = $trainingProgram->poster_path;
        $trainingProgram->forceFill(['poster_path' => $path])->save();
        if ($old && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        ActivityLog::record($request->user()->id, 'training_program.poster_uploaded', 'TrainingProgram', $trainingProgram->id,
            "Uploaded a poster for \"{$trainingProgram->name}\".");

        return response()->json(['poster_url' => $trainingProgram->fresh()->poster_url]);
    }

    public function destroy(Request $request, TrainingProgram $trainingProgram)
    {
        if ($trainingProgram->poster_path) {
            Storage::disk(self::DISK)->delete($trainingProgram->poster_path);
            $trainingProgram->forceFill(['poster_path' => null])->save();

            ActivityLog::record($request->user()->id, 'training_program.poster_removed', 'TrainingProgram', $trainingProgram->id,
                "Removed the poster of \"{$trainingProgram->name}\".");
        }

        return response()->json(['poster_url' => null]);
    }

    /** Public: the poster image itself (it's promotional material, shown on the public sign-up page too). */
    public function show(TrainingProgram $trainingProgram)
    {
        $path = $trainingProgram->poster_path;
        abort_unless($path && Storage::disk(self::DISK)->exists($path), 404);

        return response()->file(Storage::disk(self::DISK)->path($path), [
            'Content-Type' => 'image/jpeg',
            // The URL carries a version stamp, so a replaced poster gets a new URL.
            'Cache-Control' => 'public, max-age=604800, immutable',
        ]);
    }

    /** Decode any JPG/PNG/WebP, fix phone-camera rotation, cap the size, flatten transparency onto white, re-encode as JPEG. */
    private function normalize(string $file): ?string
    {
        $data = @file_get_contents($file);
        $src = $data ? @imagecreatefromstring($data) : false;
        if (! $src) {
            return null;
        }

        if (function_exists('exif_read_data') && ($exif = @exif_read_data($file)) && ! empty($exif['Orientation'])) {
            $src = match ((int) $exif['Orientation']) {
                3 => imagerotate($src, 180, 0),
                6 => imagerotate($src, -90, 0),
                8 => imagerotate($src, 90, 0),
                default => $src,
            };
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_EDGE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($dst, null, 84);
        $out = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $out ?: null;
    }
}
