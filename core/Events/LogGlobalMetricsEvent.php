<?php

declare(strict_types=1);

namespace Shimmie2;

/**
 * Sent by the metrics:log-globals CLI command, so that extensions
 * can log their site-wide stats (eg total counts) as metrics.
 */
final class LogGlobalMetricsEvent extends Event
{
}
