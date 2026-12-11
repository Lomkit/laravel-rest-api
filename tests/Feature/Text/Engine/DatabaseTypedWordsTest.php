<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine;

use Illuminate\Support\Facades\DB;
use Laravel\Scout\Engines\DatabaseEngine;
use Lomkit\Rest\Exceptions\InvalidTextSearchException;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\FullTextVoucherResource;
use Lomkit\Rest\Tests\Fixtures\Ledger\Voucher;
use Lomkit\Rest\Text\Engine\Profiles\DatabaseProfile;
use Lomkit\Rest\Text\Engine\ScoutModel;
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

    /** @param array<string, mixed> $connection */
    #[Test]
    #[DataProvider('connections')]
    public function it_escapes_the_wildcards_only_where_the_like_of_the_connection_reads_a_backslash(array $connection, string $words): void
    {
        config(['database.connections.typed_words' => [...$connection, 'host' => '127.0.0.1', 'database' => 'rest', 'prefix' => '']]);
        $model = ScoutModel::tryFrom((new Voucher)->setConnection('typed_words'));

        $this->assertNotNull($model);
        $this->assertSame($words, (new DatabaseProfile(new DatabaseEngine))->typedWords('50% foo_bar C:\\temp', $model));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function connections(): array
    {
        $escaped = '50\\% foo\\_bar C:\\\\temp';
        $raw = '50% foo_bar C:\\temp';

        return [
            'mysql' => [['driver' => 'mysql', 'modes' => ['STRICT_TRANS_TABLES']], $escaped],
            'mariadb' => [['driver' => 'mariadb'], $escaped],
            'pgsql' => [['driver' => 'pgsql'], $escaped],
            'mysql without backslash escapes' => [['driver' => 'mysql', 'modes' => ['STRICT_TRANS_TABLES', 'no_backslash_escapes']], $raw],
            'sqlite' => [['driver' => 'sqlite'], $raw],
            'sqlsrv' => [['driver' => 'sqlsrv'], $raw],
        ];
    }

    #[Test]
    public function it_refuses_the_typed_words_on_a_model_that_searches_full_text_columns(): void
    {
        $target = $this->target(FullTextVoucherResource::class);

        $this->engine()->capabilities($target);

        $this->expectException(InvalidTextSearchException::class);
        $this->expectExceptionMessage('keeps the typed words with ->keepsTypedWords(), but its model ['.FullTextVoucherResource::$model.'] searches full-text columns');

        $this->engine()->keepsTypedWords()->capabilities($target);
    }
}
