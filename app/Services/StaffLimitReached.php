<?php
namespace App\Services;

/** Thrown by StaffAdmin::create when the plan's staff limit was reached by a parallel request; the message is the one shown to the user. */
class StaffLimitReached extends \RuntimeException {}
