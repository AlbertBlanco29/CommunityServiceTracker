<?php

namespace App\Logging;

use App\Support\SensitiveData;
use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Logging "tap" (see config/logging.php) that redacts credentials and
 * tokens from every log record before it reaches a handler.
 */
class RedactSensitiveData
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(
            static fn (LogRecord $record): LogRecord => $record->with(
                message: SensitiveData::scrubString($record->message),
                context: SensitiveData::scrub($record->context),
                extra: SensitiveData::scrub($record->extra),
            )
        );
    }
}
