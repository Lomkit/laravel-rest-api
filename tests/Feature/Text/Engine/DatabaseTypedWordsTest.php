<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine;

use Illuminate\Support\Facades\DB;
use Lomkit\Rest\Tests\Fixtures\Ledger\Voucher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('scout')]
class DatabaseTypedWordsTest extends EngineQueryTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['scout.driver' => 'database']);

        foreach ([[20, 'P-1', '50% off'], [21, 'P-2', '150 kg'], [22, 'P-3', 'foo_bar'], [23, 'P-4', 'foo-bar'], [24, 'P-5', 'C:\temp'], [25, 'P-6', 'C:temp']] as [$id, $code, $title]) {
            Voucher::query()->create(['id' => $id, 'code' => $code, 'number' => $id, 'team' => 'red', 'title' => $title, 'price' => 1, 'active' => true]);
        }
    }

    /** @param array<string, list<string>> $keys */
    #[Test]
    #[DataProvider('typedWords')]
    public function it_matches_the_wildcards_of_the_typed_words_literally_where_the_connection_escapes_them(string $text, array $keys): void
    {
        $driver = DB::connection()->getDriverName();
        $page = $this->search($this->engine()->keepsTypedWords(), $text)->page(10, 1);

        $found = $page->keys;
        sort($found);

        $this->assertSame($keys[$driver] ?? $keys['escaped'], $found);
    }

    /** @return array<string, array{string, array<string, list<string>>}> */
    public static function typedWords(): array
    {
        return [
            'a percent sign' => ['50%', ['escaped' => ['P-1'], 'sqlite' => ['P-1', 'P-2']]],
            'an underscore' => ['foo_bar', ['escaped' => ['P-3'], 'sqlite' => ['P-3', 'P-4']]],
            'a backslash' => ['C:\temp', ['escaped' => ['P-5'], 'sqlite' => ['P-5']]],
        ];
    }

    #[Test]
    public function it_sends_the_terms_without_wildcards_by_default(): void
    {
        $page = $this->search($this->engine(), '50%')->page(10, 1);

        $found = $page->keys;
        sort($found);

        $this->assertSame(['P-1', 'P-2'], $found);
    }
}
