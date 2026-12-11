<?php

namespace Lomkit\Rest\Text\Engine\Profiles;

use Lomkit\Rest\Text\Engine\ScoutModel;
use Lomkit\Rest\Text\TextTarget;

/** @internal */
interface ReadsTypedWords extends EngineProfile
{
    /** Throws when the engine of the target cannot receive the words as typed. */
    public function ensureTypedWordsUsableBy(TextTarget $target): void;

    public function typedWords(string $words, ScoutModel $model): string;
}
