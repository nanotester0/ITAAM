<?php

declare(strict_types=1);

namespace Modules\Vault\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Vault\Models\Credential;

/**
 * Non-secret projection used by every list and detail endpoint.
 *
 * There is no code path from this class to plaintext: the model it wraps does not hold one.
 *
 * @property-read Credential $resource
 */
final class CredentialSummaryResource extends JsonResource
{
    /**
     * @return array{
     *     credential_id: string,
     *     asset_id: string,
     *     label: string,
     *     credential_type: string,
     *     username_hint: string|null,
     *     is_single_line: bool,
     *     rotated_at: string|null,
     *     expires_at: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'credential_id' => $this->resource->id,
            'asset_id' => $this->resource->asset_id,
            'label' => $this->resource->label,
            'credential_type' => $this->resource->credential_type->value,
            'username_hint' => $this->resource->username_hint,
            'is_single_line' => $this->resource->credential_type->isSingleLine(),
            'rotated_at' => $this->resource->rotated_at?->toIso8601ZuluString(),
            'expires_at' => $this->resource->expires_at?->toIso8601ZuluString(),
        ];
    }
}
