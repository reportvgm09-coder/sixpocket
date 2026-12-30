<?php

namespace App\Counter;

/** The amount can't go on the customer's account; they can still pay now. */
final class CreditRefused extends CounterException {}
