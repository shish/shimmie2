<?php

declare(strict_types=1);

namespace Shimmie2;

use MicroOTLP\Units;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class MetricsOTLP extends Extension
{
    public const KEY = "metrics_otlp";

    private string $type = "other";

    #[EventListener]
    public function onInitExt(InitExtEvent $event): void
    {
        $event->add_shutdown_handler(function () {
            // CLI runs (cron jobs etc) aren't web requests, so they would skew the request stats
            if (PHP_SAPI !== 'cli') {
                $this->logRequestMetrics();
            }

            Ctx::$tracer->flushMetrics(Ctx::$config->get(OTLPCommonConfig::HOST));
        });
    }

    private function logRequestMetrics(): void
    {
        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.duration",
            microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"],
            unit: Units::SECONDS,
            attributes: ["type" => $this->type],
        );
        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.db_duration",
            Ctx::$database->dbtime,
            unit: Units::SECONDS,
            attributes: ["type" => $this->type],
        );

        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.memory",
            memory_get_peak_usage(false),  // true = round up to 2MB block
            unit: Units::BYTES,
            attributes: ["type" => $this->type],
        );

        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.queries",
            Ctx::$database->query_count,
            unit: "{query}",
            attributes: ["type" => $this->type],
        );
        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.events",
            Ctx::$event_bus->event_count,
            unit: "{event}",
            attributes: ["type" => $this->type],
        );
        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.cache_lookups",
            Ctx::$cache->get(TracingCache::CK_CACHE_HITS, 0),
            unit: "{lookup}",
            attributes: ["type" => $this->type, "result" => "hit"],
        );
        Ctx::$tracer->logExponentialHistogramValue(
            "shimmie.request.cache_lookups",
            Ctx::$cache->get(TracingCache::CK_CACHE_MISSES, 0),
            unit: "{lookup}",
            attributes: ["type" => $this->type, "result" => "miss"],
        );
    }

    #[EventListener]
    public function onCliGen(CliGenEvent $event): void
    {
        $event->app->register('metrics:log-site')
            ->setDescription("Log site-wide stats as metrics (intended to be run from cron)")
            ->setCode(function (InputInterface $input, OutputInterface $output): int {
                // stats queries can be slow on big sites, so don't let them hit timeouts
                Ctx::$event_bus->set_timeout(null);
                Ctx::$database->set_timeout(null);
                // gauges are flushed by the shutdown handler in onInitExt
                send_event(new LogSiteMetricsEvent());
                return Command::SUCCESS;
            });
    }

    #[EventListener]
    public function onPageRequest(PageRequestEvent $event): void
    {
        if ($event->page_starts_with("post/view")) {  # 40%
            $this->type = "post-view";
        } elseif ($event->page_starts_with("post/list")) {  # 30%
            $this->type = "post-list";
        } elseif ($event->page_starts_with("user")) {
            $this->type = "user";
        } elseif ($event->page_starts_with("upload")) {
            $this->type = "upload";
        } elseif ($event->page_starts_with("rss")) {
            $this->type = "rss";
        } elseif ($event->page_starts_with("api")) {
            $this->type = "api";
        }
    }
}
