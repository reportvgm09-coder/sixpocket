<?php

namespace App\Lights;

use RuntimeException;

/**
 * A board didn't do what it was asked. The message is shown to the owner, so
 * it never carries the request (the password is part of its address).
 */
final class BoardUnreachable extends RuntimeException {}
