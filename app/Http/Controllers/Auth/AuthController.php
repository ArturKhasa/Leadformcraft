<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([...$data, ...$this->utmTags($request)]);

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => new UserResource($user->load('workspace'))], 201);
    }

    /**
     * Advertising tags the person arrived with. They are optional tracking data, so a missing,
     * malformed or over-long value is dropped or cut instead of failing the registration.
     *
     * @return array{utm_source: string|null, utm_medium: string|null, utm_campaign: string|null}
     */
    private function utmTags(Request $request): array
    {
        $tags = [];

        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $key) {
            $value = $request->input($key);
            $value = is_string($value) ? Str::limit(trim($value), 255, '') : '';

            $tags[$key] = $value === '' ? null : $value;
        }

        return $tags;
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        return response()->json(['user' => new UserResource(Auth::user()->load('workspace'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(status: 204);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user()->load('workspace'))]);
    }
}
