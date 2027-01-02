<?php

namespace App\Members;

use RuntimeException;

/** Why they weren't signed in, in words for the person asking. */
final class LoginRefused extends RuntimeException {}
