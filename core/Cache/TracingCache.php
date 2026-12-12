<?php

declare(strict_types=1);

namespace Shimmie2;

use Psr\SimpleCache\CacheInterface;

class TracingCache implements CacheInterface
{
    public const CK_CACHE_HITS = "__etc_cache_hits";
    public const CK_CACHE_MISSES = "__etc_cache_misses";

    private int $hits = 0;
    private int $misses = 0;

    public function __construct(
        private CacheInterface $engine,
        private \MicroOTLP\Client $tracer
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if ($key === self::CK_CACHE_HITS) {
            return $this->hits;
        }
        if ($key === self::CK_CACHE_MISSES) {
            return $this->misses;
        }

        $sentinel = "__etc_sentinel";
        $span = $this->tracer->startSpan("Cache Get", ["key" => $key]);
        $val = $this->engine->get($key, $sentinel);
        if ($val !== $sentinel) {
            $res = "hit";
            $this->hits++;
        } else {
            $res = "miss";
            $val = $default;
            $this->misses++;
        }
        $span->end(attributes: ["result" => $res]);
        return $val;
    }

    public function set(string $key, mixed $value, null|int|\DateInterval $ttl = null): bool
    {
        $span = $this->tracer->startSpan("Cache Set", ["key" => $key, "ttl" => $ttl]);
        $val = $this->engine->set($key, $value, $ttl);
        $span->end();
        return $val;
    }

    public function delete(string $key): bool
    {
        $span = $this->tracer->startSpan("Cache Delete", ["key" => $key]);
        $val = $this->engine->delete($key);
        $span->end();
        return $val;
    }

    public function clear(): bool
    {
        $span = $this->tracer->startSpan("Cache Clear");
        $val = $this->engine->clear();
        $span->end();
        return $val;
    }

    /**
     * @param iterable<string> $keys
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys = is_array($keys) ? $keys : iterator_to_array($keys, false);
        $span = $this->tracer->startSpan("Cache Get Multiple", ["keys" => $keys]);
        $val = $this->engine->getMultiple($keys, $default);
        $span->end();
        return $val;
    }

    /**
     * @param iterable<mixed, mixed> $values
     */
    public function setMultiple(iterable $values, null|int|\DateInterval $ttl = null): bool
    {
        $values = is_array($values) ? $values : iterator_to_array($values);
        $span = $this->tracer->startSpan("Cache Set Multiple", ["keys" => array_keys($values)]);
        $val = $this->engine->setMultiple($values, $ttl);
        $span->end();
        return $val;
    }

    /**
     * @param iterable<string> $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $keys = is_array($keys) ? $keys : iterator_to_array($keys, false);
        $span = $this->tracer->startSpan("Cache Delete Multiple", ["keys" => $keys]);
        $val = $this->engine->deleteMultiple($keys);
        $span->end();
        return $val;
    }

    public function has(string $key): bool
    {
        $span = $this->tracer->startSpan("Cache Has", ["key" => $key]);
        $val = $this->engine->has($key);
        $span->end(attributes: ["exists" => $val]);
        return $val;
    }
}
