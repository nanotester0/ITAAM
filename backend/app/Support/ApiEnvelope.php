<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The single JSON envelope every endpoint returns. Documented in api/openapi.yaml.
 *
 * Success: {"data": …, "meta": {…}}
 * Failure: {"errors": [{"code","title","detail","source"}], "meta": {…}}
 *
 * Chosen over JSON:API because this API has no client that needs sparse fieldsets, compound
 * documents, or relationship traversal — that ceremony would be complexity without benefit.
 */
final readonly class ApiEnvelope
{
    /**
     * @param  array<string, mixed>  $meta
     * @return array{data: mixed, meta: array<string, mixed>}
     */
    public static function success(mixed $data, array $meta = []): array
    {
        return ['data' => $data, 'meta' => $meta];
    }

    /**
     * @param  array<string, string>|null  $source  e.g. {"pointer": "/data/attributes/username"}
     * @param  array<string, mixed>  $meta
     * @return array{errors: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public static function error(
        string $code,
        string $title,
        ?string $detail = null,
        ?array $source = null,
        array $meta = [],
    ): array {
        return [
            'errors' => [array_filter([
                'code' => $code,
                'title' => $title,
                'detail' => $detail,
                'source' => $source,
            ], static fn (mixed $value): bool => $value !== null)],
            'meta' => $meta,
        ];
    }

    /**
     * @param  array<string, list<string>>  $failures  Laravel validator output
     * @return array{errors: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public static function validationFailure(array $failures, array $meta = []): array
    {
        $errors = array_merge(...array_map(
            static fn (string $field, array $messages): array => array_map(
                static fn (string $message): array => [
                    'code' => 'validation.failed',
                    'title' => 'Validation failed',
                    'detail' => $message,
                    'source' => ['pointer' => '/'.str_replace('.', '/', $field)],
                ],
                $messages,
            ),
            array_keys($failures),
            $failures,
        ));

        return ['errors' => $errors, 'meta' => $meta];
    }
}
