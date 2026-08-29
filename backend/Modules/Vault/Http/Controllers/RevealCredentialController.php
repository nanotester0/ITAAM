<?php

declare(strict_types=1);

namespace Modules\Vault\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Vault\Http\Requests\RevealCredentialRequest;
use Modules\Vault\Http\Resources\RevealedCredentialResource;
use Modules\Vault\Services\CredentialRevealService;

/**
 * Thin HTTP adapter for the reveal use case. Holds no business logic and makes no decisions.
 *
 * Its one responsibility beyond delegation is lifecycle: guaranteeing the plaintext is zeroized
 * once the response body has been rendered, even if rendering throws.
 */
final readonly class RevealCredentialController
{
    /**
     * Prevents the browser, the corporate proxy, and the back/forward cache from retaining a
     * response that contains plaintext.
     *
     * @var array<string, string>
     */
    private const NO_STORE_HEADERS = [
        'Cache-Control' => 'no-store, no-cache, max-age=0, must-revalidate, private',
        'Pragma' => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function __construct(private CredentialRevealService $revealService)
    {
    }

    public function __invoke(RevealCredentialRequest $request): JsonResponse
    {
        $revealed = $this->revealService->reveal($request->toCommand());

        try {
            return RevealedCredentialResource::make($revealed)
                ->response()
                ->withHeaders(self::NO_STORE_HEADERS);
        } finally {
            $revealed->secret->wipe();
        }
    }
}
