<?php

namespace Lomkit\Rest\Text\Engine\Profiles;

use Lomkit\Rest\Text\Engine\ScoutModel;

/** @internal */
interface EscapesTypedWords extends EngineProfile
{
    public function typedWords(string $words, ScoutModel $model): string;
}
