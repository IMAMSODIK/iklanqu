<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/register
     * Body JSON: name, email, password, password_confirmation, no_wa?
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'no_wa' => 'nullable|string|max:30',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'no_wa' => $data['no_wa'] ?? null,
            'role' => 'user',
            'status' => 1,
        ]);

        $expiresAt = now()->addDays(30);
        $token = $user->createToken('api', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil',
            'data' => [
                'user' => $this->userShape($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601String(),
                'expires_in_days' => 30,
            ],
        ], 201);
    }

    /**
     * POST /api/v1/auth/login
     * Body JSON: email, password
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        if (! $user->status) {
            return response()->json([
                'success' => false,
                'message' => 'Akun dinonaktifkan. Hubungi admin.',
            ], 403);
        }

        $expiresAt = now()->addDays(30);
        $token = $user->createToken('api', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'user' => $this->userShape($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601String(),
                'expires_in_days' => 30,
            ],
        ]);
    }

    /** GET /api/v1/auth/me (Bearer token) */
    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->userShape($request->user()),
        ]);
    }

    /** POST /api/v1/auth/logout (Bearer token) */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil',
        ]);
    }

    private function userShape(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'no_wa' => $user->no_wa,
            'foto' => $user->foto,
        ];
    }
}
