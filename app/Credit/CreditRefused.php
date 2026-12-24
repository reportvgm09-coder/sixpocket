<?php

namespace App\Credit;

use App\Counter\CounterException;

/** A bill the owner could still allow on credit: not approved, or over the limit. */
class CreditRefused extends CounterException {}
