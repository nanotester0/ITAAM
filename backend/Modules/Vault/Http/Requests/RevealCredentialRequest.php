<?php

declare(strict_types=1);

namespace Modules\Vault\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Vault\DataTransferObjects\RevealCredentialCommand;

/**
 * Validates the reveal request and converts it into a domain command.
 *
 * `authorize()` returns true on purpose: authorization for this route is resource-level and lives
 * in CredentialPolicy, invoked by the service so that a denial produces an audit entry. Denying
 * here would return 403 without a record of who tried.
 */
final class RevealCredentialRequest extends FormRequest
{
    /**
     * Requiring an explicit confirmation flag makes a reveal impossible to trigger by an
     * accidental prefetch, a link preview, or a browser speculative GET.
     */
    private const CONFIRMATION_HEADER = 'X-Confirm-Reveal';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'asset' => ['required', 'uuid'],
            'credential' => ['required', 'uuid'],
        ];
    }

    /**
     * Route parameters are validated too — an invalid UUID must be a 422, not a database error.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return array_merge($this->all(), [
            'asset' => $this->route('asset'),
            'credential' => $this->route('credential'),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function messages(): array
    {
        return [
            'asset.uuid' => 'The asset identifier is not a valid UUID.',
            'credential.uuid' => 'The credential identifier is not a valid UUID.',
        ];
    }

    public function hasExplicitConfirmation(): bool
    {
        return $this->hasHeader(self::CONFIRMATION_HEADER);
    }

    public function toCommand(): RevealCredentialCommand
    {
        $actor = $this->user();

        return new RevealCredentialCommand(
            assetId: (string) $this->route('asset'),
            credentialId: (string) $this->route('credential'),
            actorId: (string) $actor->getAuthIdentifier(),
            actorUsername: (string) $actor->getAttribute('username'),
            ipAddress: $this->ip(),
            userAgent: $this->userAgent(),
        );
    }
}
