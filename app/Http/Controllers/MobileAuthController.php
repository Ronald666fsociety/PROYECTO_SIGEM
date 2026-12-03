<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMobileLoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MobileAuthController extends Controller
{
    public function login(StoreMobileLoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->validated('email'))->first();
        if (! $user || ! Hash::check($request->validated('password'), $user->password) || $user->estado !== 'activo') {
            return response()->json(['message' => 'Credenciales incorrectas o cuenta inactiva.'], 401);
        }

        $token = Str::random(80);
        $expires = now()->addMinutes(max(1, (int) config('auth.mobile_token_minutes')));
        $user->forceFill(['mobile_token_hash' => hash('sha256', $token), 'mobile_token_expires_at' => $expires])->save();

        return response()->json([
            'token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expires->toIso8601String(),
            'user' => $this->userData($user),
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userData($request->user())]);
    }

    public function logout(Request $request): Response
    {
        $request->user()->forceFill(['mobile_token_hash' => null, 'mobile_token_expires_at' => null])->save();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function userData(User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'rol' => $user->rol, 'rol_display' => $user->rol_display,
            'iglesia_id' => $user->iglesia_id, 'circuito_id' => $user->circuito_id,
            'puede_registrar' => $user->hasAccesoDistrito() || $user->isLocal(),
            'acceso_distrital' => $user->hasAccesoDistrito(),
        ];
    }
}
