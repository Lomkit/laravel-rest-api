<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Stubs;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Laravel\Scout\Attributes\SearchUsingFullText;
use Lomkit\Rest\Tests\Fixtures\Ledger\OpenLedgerPolicy;
use Lomkit\Rest\Tests\Fixtures\Ledger\Voucher;

#[Table('vouchers')]
#[Unguarded]
#[UsePolicy(OpenLedgerPolicy::class)]
class FullTextVoucher extends Voucher
{
    /** @return array<string, mixed> */
    #[\Override]
    #[SearchUsingFullText(['title'])]
    public function toSearchableArray(): array
    {
        return parent::toSearchableArray();
    }
}
