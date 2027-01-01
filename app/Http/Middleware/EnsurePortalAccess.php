<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\PortalAccess;
use App\Support\Portal\PortalSubject;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal's door.
 *
 * Checks, in this order: the token belongs to a guardian or a learner rather than to staff; it was
 * minted for the portal and not for anything else; and the academy still allows the portal and
 * still has this link. The last one matters most — a token lasts a day, and in that day the
 * academy may have removed the guardian, switched guardians off, or closed the portal. Every
 * request re-asks, so access ends when the link does rather than when the token expires.
 */
final class EnsurePortalAccess
{
    public function __construct(private readonly PortalAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $subject = Auth::guard('portal')->user();

        abort_unless($subject instanceof PortalSubject, 403, 'This is not a portal sign-in.');
        abort_unless($subject->tokenCan(PortalAccess::ABILITY), 403, 'This token does not open the portal.');
        abort_unless($this->access->isOpenTo($subject), 403, 'This portal is closed.');

        return $next($request);
    }
}
