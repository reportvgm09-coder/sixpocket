<?php

namespace App\Hub;

use RuntimeException;

/**
 * The website couldn't be reached: no connection, no answer in time, or a
 * server error. Nothing is lost; the PC tries again.
 */
class HubUnreachable extends RuntimeException {}
