<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Enum;

/**
 * Span lifecycle status.
 */
enum SpanStatus: string
{
    case Running = 'running';
    case Successful = 'successful';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
