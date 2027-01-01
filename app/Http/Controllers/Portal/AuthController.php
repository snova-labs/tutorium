<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Services\PortalAccess;
use App\Support\Portal\PortalSubject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Signing in to a portal: an address, then a code sent to it.
 *
 * No password is ever set, so none can be weak, reused or forgotten, and an academy adding a
 * guardian does not have to think about credentials at all. The address they already typed in
 * to send reports to is the account.
 */
final class AuthController
{
    public function __construct(private readonly PortalAccess $access) {}

    /**
     * Ask for a code.
     *
     * Answers the same way whether or not the address is known. Anyone may type an address here,
     * and the reply must not tell a stranger whether a family is enrolled.
     */
    public function requestCode(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $this->access->sendCode($validated['email']);

        return response()->json(['data' => [
            'message' => 'If that address is on file at your academy, a sign-in code is on its way to it.',
        ]], 202);
    }

    /**
     * Exchange the code for a session in each academy that address can open.
     *
     * Usually one. A parent with children at two academies on this platform gets two, listed so
     * they can pick; each token reaches only its own academy.
     */
    public function token(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'max:16'],
        ]);

        $subjects = $this->access->verifyCode($validated['email'], $validated['code']);

        if ($subjects->isEmpty()) {
            return response()->json([
                'message' => 'That code is wrong or has expired. Ask for another.',
                'errors' => ['code' => ['That code is wrong or has expired. Ask for another.']],
            ], 422);
        }

        return response()->json(['data' => [
            'sessions' => $subjects->map(fn (PortalSubject $s) => $this->session($s))->all(),
        ]]);
    }

    public function logout(Request $request): JsonResponse
    {
        // Only this token. A guardian who signed in on a borrowed phone should be able to sign
        // out of it without signing out of their own.
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['data' => ['message' => 'Signed out.']]);
    }

    /** @return array{academy: string, name: string, kind: string, token: string, expires_in_hours: int} */
    private function session(PortalSubject $subject): array
    {
        return [
            'academy' => (string) $subject->portalTenant()?->name,
            'name' => $subject->portalName(),
            'kind' => $subject->portalKind()->value,
            'token' => $subject->createToken(
                'portal-'.$subject->portalKind()->value,
                [PortalAccess::ABILITY],
                now()->addHours(PortalAccess::TOKEN_HOURS),
            )->plainTextToken,
            'expires_in_hours' => PortalAccess::TOKEN_HOURS,
        ];
    }
}
