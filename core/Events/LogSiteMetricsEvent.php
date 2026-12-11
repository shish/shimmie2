<?php

declare(strict_types=1);

namespace Shimmie2;

/**
 * Sent by the metrics:log-site CLI command, so that extensions
 * can log their site-wide stats (eg total counts) as metrics.
 */
final class LogSiteMetricsEvent extends Event
{
}
