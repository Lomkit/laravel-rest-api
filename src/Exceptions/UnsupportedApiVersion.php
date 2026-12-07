<?php

namespace Lomkit\Rest\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Lomkit\Rest\Support\Translation;

final class UnsupportedApiVersion extends HttpResponseException
{
    /** @param list<string> $versions */
    public function __construct(public readonly string $version, public readonly array $versions)
    {
        $message = Translation::line('rest::errors.unsupported_api_version', ['version' => $version]);

        parent::__construct(new JsonResponse(['message' => $message, 'versions' => $versions], JsonResponse::HTTP_BAD_REQUEST));

        $this->message = $message;
    }
}
