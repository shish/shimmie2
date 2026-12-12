<?php

declare(strict_types=1);

namespace Shimmie2;

use PHPUnit\Framework\TestCase;

final class CacheKeyTest extends TestCase
{
    public function testValidArgs(): void
    {
        self::assertSame("user-42.config", cache_key("user-%d.config", 42));
        self::assertSame("post-7-" . hash('sha3-256', "hello"), cache_key("post-%d-%s", 7, "hello"));
        self::assertSame("no_placeholders", cache_key("no_placeholders"));
    }

    public function testStringIsHashed(): void
    {
        $key = cache_key("search-%s.count", "tag1 tag2 / %_ spaces");
        self::assertSame("search-" . hash('sha3-256', "tag1 tag2 / %_ spaces") . ".count", $key);
    }

    public function testWrongArgCount(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        cache_key("post-%d-%s", 7);
    }

    public function testTooManyArgs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        cache_key("post-%d", 7, 8);
    }

    public function testIntForStringPlaceholder(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        cache_key("search-%s", 5);
    }

    public function testNumericStringForIdPlaceholder(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        cache_key("post-%d", "12");
    }
}
