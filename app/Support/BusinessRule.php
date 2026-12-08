<?php
namespace App\Support;

/** A rule of the loan engine refused the request (inactive loan, amount above what is owed, lock period...). The message is the service's own sentence and is safe to show; the mobile API answers it as business_rule 422. */
class BusinessRule extends \RuntimeException
{
}
