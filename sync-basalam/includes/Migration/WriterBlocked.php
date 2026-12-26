<?php

namespace SyncBasalam\Migration;

use SyncBasalam\Jobs\Exceptions\RetryableException;

defined('ABSPATH') || exit;

final class WriterBlocked extends RetryableException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('WooSalam synchronization is temporarily paused. Retry later.', 503, $previous);
    }

    public function response(): array
    {
        return [
            'success' => false,
            'message' => $this->getMessage(),
            'error' => 'sync_basalam_writer_blocked',
            'retryable' => true,
            'status' => 503,
        ];
    }
}
