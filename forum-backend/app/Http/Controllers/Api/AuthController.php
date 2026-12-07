<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\CitizenEmailOtpMail;
use App\Models\CitizenEmailOtp;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    private const OTP_TTL_MINUTES = 10;

    private const OTP_RESEND_COOLDOWN_SECONDS = 60;

    private const OTP_MAX_ATTEMPTS = 5;

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->forceFill(['role' => 'citizen'])->save();

        $this->sendOtp($user);

        return response()->json([
            'message' => 'A verification code has been sent to your email address.',
        ], 202);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);

        $result = DB::transaction(function () use ($data): array {
            $user = User::query()
                ->where('email', $data['email'])
                ->where('role', 'citizen')
                ->lockForUpdate()
                ->first();

            if ($user === null || $user->email_verified_at !== null) {
                return ['error' => 'The verification code is invalid or expired.'];
            }

            $challenge = CitizenEmailOtp::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->expires_at->isPast()) {
                return ['error' => 'The verification code is invalid or expired.'];
            }

            if ($challenge->attempts >= self::OTP_MAX_ATTEMPTS) {
                return ['error' => 'Too many verification attempts. Request a new code.'];
            }

            if (! Hash::check($data['code'], $challenge->code_hash)) {
                $challenge->increment('attempts');

                return ['error' => 'The verification code is invalid or expired.'];
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            $challenge->delete();

            return ['user' => $user];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages([
                'code' => [$result['error']],
            ]);
        }

        /** @var User $user */
        $user = $result['user'];

        return response()->json([
            'data' => $this->userPayload($user),
            'token' => $user->createToken('forum-api')->plainTextToken,
        ]);
    }

    public function resendEmailVerification(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()
            ->where('email', $data['email'])
            ->where('role', 'citizen')
            ->whereNull('email_verified_at')
            ->first();

        if ($user !== null) {
            $challenge = CitizenEmailOtp::query()->where('user_id', $user->id)->first();
            if (
                $challenge !== null
                && $challenge->last_sent_at->addSeconds(self::OTP_RESEND_COOLDOWN_SECONDS)->isFuture()
            ) {
                abort(429, 'Please wait before requesting another verification code.');
            }

            $this->sendOtp($user, $challenge);
        }

        return response()->json([
            'message' => 'If the account is awaiting verification, a new code has been sent.',
        ], 202);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::validate($credentials)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are invalid.'],
            ]);
        }

        $user = User::query()->where('email', $credentials['email'])->firstOrFail();
        if ($user->role === 'citizen' && $user->email_verified_at === null) {
            throw ValidationException::withMessages([
                'email' => ['Verify your email address before signing in.'],
            ]);
        }

        return response()->json([
            'data' => $this->userPayload($user),
            'token' => $user->createToken('forum-api')->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 401, 'A bearer token is required to log out.');
        $token->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }

    private function sendOtp(User $user, ?CitizenEmailOtp $challenge = null): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge ??= new CitizenEmailOtp(['user_id' => $user->id]);
        $challenge->forceFill([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
            'last_sent_at' => now(),
        ])->save();

        Mail::to($user->email)->send(new CitizenEmailOtpMail($code, self::OTP_TTL_MINUTES));
    }
}
