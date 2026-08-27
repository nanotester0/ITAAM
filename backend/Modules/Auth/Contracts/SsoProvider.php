<?php

declare(strict_types=1);

namespace Modules\Auth\Contracts;

use Modules\Auth\DataTransferObjects\ExternalIdentity;

/**
 * Phase 2 interface for SAML 2.0 / OIDC single sign-on.
 *
 * Designed now, implemented later — per the specification's explicit non-goal. Defining the seam
 * costs nothing and means adding an adapter is a new class plus a container binding, with no
 * change to AuthenticationService, the session lifecycle, or the audit events.
 *
 * Deliberately NOT included: an adapter implementation, configuration keys, or routes. Shipping
 * a stub would be speculative code with no caller (YAGNI).
 *
 * Two constraints an implementer must honour:
 *   1. an externally authenticated principal is still subject to the local MFA policy — SSO
 *      replaces the password factor, not the second factor;
 *   2. role assignment stays local. Trusting a role claim from an external IdP would let a
 *      compromised IdP grant itself administrator rights in the vault.
 */
interface SsoProvider
{
    /**
     * Provider key used to select this adapter, e.g. `saml`, `oidc`.
     */
    public function identifier(): string;

    /**
     * URL the browser is redirected to in order to begin authentication.
     *
     * @param  string  $relayState  opaque CSRF-bound value echoed back by the IdP
     */
    public function buildAuthorizationUrl(string $relayState): string;

    /**
     * Validates the IdP's assertion and returns the external principal.
     *
     * Implementations MUST verify the signature, the audience, the recipient, and the assertion's
     * validity window before returning, and MUST reject replayed assertion identifiers.
     *
     * @param  array<string, string>  $callbackPayload  raw callback parameters
     *
     * @throws \Modules\Auth\Exceptions\SsoAssertionException when the assertion fails validation
     */
    public function verifyCallback(array $callbackPayload): ExternalIdentity;
}
