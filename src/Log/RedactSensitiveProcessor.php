<?php

namespace Bretterer\VarlockLaravel\Log;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Bretterer\VarlockLaravel\VarlockManager;

class RedactSensitiveProcessor implements ProcessorInterface
{
    public function __construct(
        protected VarlockManager $varlock,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        return new LogRecord(
            datetime: $record->datetime,
            channel: $record->channel,
            level: $record->level,
            message: $this->varlock->redact($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
            formatted: $record->formatted,
        );
    }

    protected function redactArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $result[$key] = $this->varlock->redact($value);
            } elseif (is_array($value)) {
                $result[$key] = $this->redactArray($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
