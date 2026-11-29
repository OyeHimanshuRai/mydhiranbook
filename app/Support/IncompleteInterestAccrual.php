<?php
namespace App\Support;

class IncompleteInterestAccrual extends \RuntimeException
{
    public function __construct(public readonly int $failed, public readonly int $processed)
    {
        parent::__construct("Interest accrual incomplete: {$failed} failed, {$processed} processed.");
    }
}
