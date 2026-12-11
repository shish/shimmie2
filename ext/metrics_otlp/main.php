<?php

declare(strict_types=1);

namespace Shimmie2;

use MicroOTLP\Units;

final class MetricsOTLP extends Extension
{
    public const KEY = "metrics_otlp";

    private string $type = "other";

    #[EventListener]
    public function onInitExt(InitExtEvent $event): void
    {
        $event->add_shutdown_handler(function () {
            Ctx::$tracer->logCounter(
                "shimmie.global.requests",
                1,
                unit: "{request}",
                attributes: ["type" => $this->type],
            );
            Ctx::$tracer->logCounter(
                "shimmie.global.queries",
                Ctx::$database->query_count,
                unit: "{query}",
                attributes: ["type" => $this->type],
            );
            Ctx::$tracer->logCounter(
                "shimmie.global.events",
                Ctx::$event_bus->event_count,
                unit: "{event}",
                attributes: ["type" => $this->type],
            );
            Ctx::$tracer->logCounter(
                "shimmie.global.cache_hits",
                Ctx::$cache->get("__etc_cache_hits", -1),
                unit: "{hit}",
                attributes: ["type" => $this->type],
            );
            Ctx::$tracer->logCounter(
                "shimmie.global.cache_misses",
                Ctx::$cache->get("__etc_cache_misses", -1),
                unit: "{miss}",
                attributes: ["type" => $this->type],
            );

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
                memory_get_peak_usage(false), // true=round up to 2MB allocation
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
                Ctx::$cache->get("__etc_cache_hits", 0),
                unit: "{lookup}",
                attributes: ["type" => $this->type, "result" => "hit"],
            );
            Ctx::$tracer->logExponentialHistogramValue(
                "shimmie.request.cache_lookups",
                Ctx::$cache->get("__etc_cache_misses", 0),
                unit: "{lookup}",
                attributes: ["type" => $this->type, "result" => "miss"],
            );

            Ctx::$tracer->flushMetrics(Ctx::$config->get(OTLPCommonConfig::HOST));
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
