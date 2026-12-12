<?php

declare(strict_types=1);

namespace Shimmie2;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

final class TracingCacheTest extends TestCase
{
    public function testBits(): void
    {
        $t = new \MicroOTLP\Client();
        $b = new Psr16Cache(new ArrayAdapter());
        $c = new TracingCache($b, $t);

        $c->set('key', 'value');
        self::assertSame('value', $c->get('key'));
        self::assertTrue($c->has('key'));
        $c->clear();
        self::assertFalse($c->has('key'));
    }

    public function testMultipleBits(): void
    {
        $t = new \MicroOTLP\Client();
        $b = new Psr16Cache(new ArrayAdapter());
        $c = new TracingCache($b, $t);

        $c->setMultiple(['key1' => 'value1', 'key2' => 'value2']);
        foreach ($c->getMultiple(['key1', 'key2']) as $key => $value) {
            // @phpstan-ignore psr16.cacheKey (keys come from the getMultiple() result, which is string-keyed)
            self::assertSame($value, $c->get($key));
        }
        $c->deleteMultiple(['key1', 'key2']);
        self::assertFalse($c->has('key1'));
        self::assertFalse($c->has('key2'));
    }
}
