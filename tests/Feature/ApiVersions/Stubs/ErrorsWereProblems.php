<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;

final class ErrorsWereProblems extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'Validation errors are listed under errors instead of problems';
    }

    #[\Override]
    public function response(array $body, ApiVersionContext $context): array
    {
        ChangeLog::$calls[] = 'response '.self::class;

        if ($context->status !== 422 || ! array_key_exists('errors', $body)) {
            return $body;
        }

        $body['problems'] = $body['errors'];
        unset($body['errors']);

        return $body;
    }
}
