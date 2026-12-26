<?php

namespace App\WhatsApp;

use RuntimeException;

/**
 * A message that didn't go. The reason is shown to the owner.
 */
final class SendFailed extends RuntimeException
{
    /** It didn't go, and may go later. */
    public const RETRY = 'retry';

    /** It didn't go, and won't. */
    public const NEVER = 'never';

    /** WhatsApp got it but didn't answer: it may have arrived. */
    public const UNKNOWN = 'unknown';

    public const NO_ANSWER = 'No answer from WhatsApp. It may have arrived.';

    /**
     * @param  bool  $everyone  false when it is about this one number
     */
    public function __construct(
        public readonly string $reason,
        public readonly string $kind,
        public readonly bool $everyone = true,
    ) {
        parent::__construct($reason);
    }
}
