<?php

namespace App\Hub;

use RuntimeException;

/**
 * A pairing or sync step that was refused. The message is shown as is.
 */
class HubException extends RuntimeException {}
