<?php

declare(strict_types=1);

namespace Modules\Vault\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vault\DataTransferObjects\RevealedCredential;

/**
 * The ONLY representation in the application that contains credential plaintext.
 *
 * List and detail endpoints use CredentialSummaryResource, which has no secret field at all.
 * Keeping the two apart means a developer cannot accidentally widen a list response into a leak —
 * they would have to change the resource class, which review will catch.
 *
 * @property-read RevealedCredential $resource
 */
final class RevealedCredentialResource extends JsonResource
{
    /**
     * @return array{
     *     credential_id: string,
     *     asset_id: string,
     *     asset_name: string,
     *     label: string,
     *     credential_type: string,
     *     username_hint: string|null,
     *     secret: string,
     *     revealed_at: string,
     *     auto_hide_seconds: int
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'credential_id' => $this->resource->credentialId,
            'asset_id' => $this->resource->assetId,
            'asset_name' => $this->resource->assetName,
            'label' => $this->resource->label,
            'credential_type' => $this->resource->type->value,
            'username_hint' => $this->resource->usernameHint,

            // The single sanctioned `expose()` call in the HTTP layer.
            'secret' => $this->resource->secret->expose(),

            'revealed_at' => $this->resource->revealedAt->toIso8601ZuluString(),
            'auto_hide_seconds' => $this->resource->autoHideSeconds,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function with(Request $request): array
    {
        return ['meta' => ['request_id' => (string) $request->attributes->get('request_id')]];
    }
}
