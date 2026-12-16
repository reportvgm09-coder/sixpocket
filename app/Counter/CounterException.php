<?php

namespace App\Counter;

use RuntimeException;

/**
 * A counter action that was refused. The message is shown to staff as is.
 */
class CounterException extends RuntimeException {}
