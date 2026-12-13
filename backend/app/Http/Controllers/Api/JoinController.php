<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\Location;
use App\Models\TraineeProfile;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * "Registration QR": a Project Officer shares one QR code / link for a
 * training program; whoever scans it can create their own trainee account
 * (or sign in to an existing one) and is registered for that program in the
 * same step. Same self-contained encrypted-token approach as the attendance
 * QR, but tagged with its own purpose so neither code works as the other —
 * a widely shared sign-up link must never double as an attendance check-in.
 */
class JoinController extends Controller
{
    public const PURPOSE = 'training_join';

    /** Officer/Admin: the shareable sign-up QR code for a training program. */
    public function generateQr(Request $request, TrainingProgram $trainingProgram)
    {
        $days = max(1, min((int) $request->input('days', 30), 90));
        $expiresAt = now()->addDays($days);

        $token = Crypt::encryptString(json_encode([
            'purpose' => self::PURPOSE,
            'training_program_id' => $trainingProgram->id,
            'expires_at' => $expiresAt->timestamp,
        ]));

        $joinUrl = rtrim(config('app.frontend_url'), '/').'/join?token='.urlencode($token);
        $qr = (new Builder(writer: new PngWriter(), data: $joinUrl, size: 360, margin: 12))->build();

        return response()->json([
            'qr_data_uri' => $qr->getDataUri(),
            'join_url' => $joinUrl,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    /** Public: what the scanned link shows before anyone signs up. */
    public function show(Request $request)
    {
        $request->validate(['token' => ['required', 'string']]);

        return response()->json([
            'training_program' => $this->summary($this->resolve($request->input('token'))),
            'educational_levels' => TraineeProfile::EDUCATIONAL_LEVELS,
        ]);
    }

    /** Public: official barangays of one city/municipality, for the sign-up dropdown. */
    public function barangays(Request $request)
    {
        $request->validate(['location_id' => ['required', 'integer']]);

        return response()->json(
            Barangay::where('location_id', $request->integer('location_id'))->orderBy('name')->pluck('name')
        );
    }

    /** Public: create a trainee account from a scanned link and register it for the program. */
    public function register(Request $request)
    {
        $program = $this->resolve((string) $request->input('token'));

        // The barangay must be one of the chosen city's official barangays.
        $locationId = Location::where('province', $request->input('province'))
            ->where('city_municipality', $request->input('city_municipality'))
            ->value('id');

        $data = $request->validate([
            'token' => ['required', 'string'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:20'],
            'sex' => ['required', Rule::in(['Male', 'Female'])],
            'birthdate' => ['nullable', 'date', 'before:today'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            // Required: it's where the password-reset link is sent.
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'barangay' => ['required', 'string', 'max:100',
                Rule::exists('barangays', 'name')->where('location_id', $locationId ?? 0)],
            'city_municipality' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'lgu_income_class' => ['nullable', Rule::in(Location::INCOME_CLASSES)],
            'educational_level' => ['nullable', Rule::in(TraineeProfile::EDUCATIONAL_LEVELS)],
            'organization_affiliation' => ['nullable', 'string', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:150'],
            'username' => ['required', 'string', 'min:4', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Your email is needed so you can reset your password if you forget it.',
            'email.unique' => 'This email already has an account. Sign in instead.',
            'barangay.exists' => 'Choose your barangay from the list for your city / municipality.',
            'username.unique' => 'This username is taken. Please choose another.',
            'username.regex' => 'Use only letters, numbers, dots, dashes or underscores — no spaces.',
        ]);

        [$user, $trainee] = DB::transaction(function () use ($data, $program) {
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'username' => $data['username'],
                'email' => $data['email'],
                'role' => User::ROLE_TRAINEE,
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);

            $trainee = TraineeProfile::create([
                ...collect($data)->except(['token', 'username', 'password', 'password_confirmation'])->all(),
                'user_id' => $user->id,
                'created_by' => $program->created_by,
            ]);

            TrainingRegistration::firstOrCreate(
                ['trainee_id' => $trainee->id, 'training_program_id' => $program->id],
                ['registered_at' => now(), 'status' => $program->newRegistrationStatus()]
            );

            return [$user, $trainee];
        });

        ActivityLog::record($user->id, 'trainee.self_registered', 'TraineeProfile', $trainee->id,
            "{$trainee->full_name} created an account via the registration QR for \"{$program->name}\".");

        return response()->json([
            'token' => $user->createToken('ati-caraga-session')->plainTextToken,
            'user' => $user->load('traineeProfile'),
            'training_program' => $this->summary($program),
        ], 201);
    }

    /** Trainee (signed in): register an existing account through a scanned link. */
    public function joinExisting(Request $request)
    {
        $request->validate(['token' => ['required', 'string']]);
        $program = $this->resolve($request->input('token'));

        $trainee = $request->user()->traineeProfile;
        abort_unless($trainee, 404, 'No trainee profile linked to this account.');

        $registration = TrainingRegistration::firstOrCreate(
            ['trainee_id' => $trainee->id, 'training_program_id' => $program->id],
            ['registered_at' => now(), 'status' => $program->newRegistrationStatus()]
        );

        if ($registration->wasRecentlyCreated) {
            ActivityLog::record($request->user()->id, 'training_registration.created', 'TrainingProgram', $program->id,
                "{$trainee->full_name} registered for \"{$program->name}\" via the registration QR.");
        }

        return response()->json([
            'training_program' => $this->summary($program),
            'already_registered' => ! $registration->wasRecentlyCreated,
        ]);
    }

    private function resolve(string $token): TrainingProgram
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true);
        } catch (\Exception) {
            abort(422, 'This registration link is invalid. Please scan the QR code again.');
        }

        if (! is_array($payload) || ($payload['purpose'] ?? null) !== self::PURPOSE) {
            abort(422, 'This registration link is invalid. Please scan the QR code again.');
        }

        if (($payload['expires_at'] ?? 0) < now()->timestamp) {
            abort(422, 'This registration link has expired. Ask your Project Officer for a new QR code.');
        }

        $program = TrainingProgram::find($payload['training_program_id'] ?? null);
        abort_unless($program, 404, 'That training program no longer exists.');
        abort_if($program->status === 'cancelled', 422, 'This training has been cancelled.');

        return $program;
    }

    private function summary(TrainingProgram $program): array
    {
        return [
            'id' => $program->id,
            'name' => $program->name,
            'venue' => $program->venue,
            'poster_url' => $program->poster_url,
            'start_date' => $program->start_date?->toDateString(),
            'end_date' => $program->end_date?->toDateString(),
            'status' => $program->status,
            'chain_levels' => $program->chain_levels,
        ];
    }
}
